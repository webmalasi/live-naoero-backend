<?php

namespace Tests\Feature\Admin;

use App\Mail\TemplatedEmail;
use App\Models\Career;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Email\Emails;
use App\Services\Logging\ServerLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admin > Email: every form's staff alert and customer email follows what is
 * set there (on/off, recipients, sender, wording), lands in the sent log,
 * and never lets a visitor's text add markup to an email.
 */
class EmailCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['status' => 'active', 'email' => 'boss@naoero.test']);
        $this->admin->assignRole('Super Admin');
        Mail::fake();
        app(Emails::class)->saveSettings(['alert_to' => ['ops@naoero.test'], 'from_address' => 'registrations@naoero.test']);
    }

    /** @return list<TemplatedEmail> */
    private function sent(string $key): array
    {
        return collect(Mail::sent(TemplatedEmail::class))->filter(fn (TemplatedEmail $m) => $m->templateKey() === $key)->values()->all();
    }

    private function contact(array $extra = []): void
    {
        $this->postJson('/api/contact', [
            'firstName' => 'Jane', 'lastName' => 'Citizen', 'email' => 'jane@example.com', 'phone' => '+674 555 0101',
            'subject' => 'Baggage', 'message' => 'Hello <script>alert(1)</script> **not bold** [x](https://evil.test)', ...$extra,
        ])->assertCreated();
    }

    public function test_a_website_form_alerts_staff_with_everything_the_person_filled_in(): void
    {
        $this->contact();

        $alerts = $this->sent('inquiry.contact.staff');
        $this->assertCount(1, $alerts);
        $log = $alerts[0]->log;
        $this->assertSame(['ops@naoero.test'], $log->to);
        $this->assertSame('jane@example.com', $log->reply_to);
        $this->assertSame('registrations@naoero.test', $log->from_address);
        $this->assertSame('New contact message: Baggage', $log->subject);
        $this->assertSame('sent', $log->fresh()->status);
        $this->assertStringContainsString('Jane Citizen', $log->html);
        $this->assertStringContainsString('+674 555 0101', $log->html);
        $this->assertStringContainsString(route('admin.inquiries.show', DB::table('inquiries')->value('id')), $log->html);
        // What the visitor typed is shown as text: no script, no bold, no link.
        $this->assertStringNotContainsString('<script>', $log->html);
        $this->assertStringContainsString('&lt;script&gt;', $log->html);
        $this->assertStringNotContainsString('href="https://evil.test"', $log->html);
        $this->assertStringContainsString('**not bold**', $log->html);

        // The confirmation to the customer starts switched off.
        $this->assertCount(0, $this->sent('inquiry.contact.customer'));
    }

    public function test_customer_emails_go_to_the_person_plus_any_extra_recipients_once_switched_on(): void
    {
        Emails::ensureTemplates();
        EmailTemplate::where('key', 'inquiry.contact.customer')->update(['is_active' => true, 'bcc' => json_encode(['archive@naoero.test'])]);
        $this->contact();

        $email = $this->sent('inquiry.contact.customer');
        $this->assertCount(1, $email);
        $this->assertSame(['jane@example.com'], $email[0]->log->to);
        $this->assertSame(['archive@naoero.test'], $email[0]->log->bcc);
        $this->assertStringContainsString('Thank you, Jane Citizen', $email[0]->log->html);
    }

    public function test_an_alert_with_its_own_recipients_and_sender_uses_them(): void
    {
        Emails::ensureTemplates();
        EmailTemplate::where('key', 'careers.application.staff')->update([
            'to' => json_encode(['hr@naoero.test']), 'cc' => json_encode(['ceo@naoero.test']),
            'from_name' => 'Naoero HR', 'from_address' => 'careers@naoero.test',
        ]);
        $career = Career::create([
            'title' => 'Cabin Crew', 'slug' => 'cabin-crew', 'department' => 'Inflight', 'location' => 'Naoero',
            'employment_type' => 'Full-time', 'short_description' => 'Join the crew.', 'is_active' => true, 'sort_order' => 1,
        ])->id;

        $this->postJson("/api/careers/{$career}/apply", ['full_name' => 'Sam Citizen', 'email' => 'sam@example.com'])->assertCreated();

        $log = $this->sent('careers.application.staff')[0]->log;
        $this->assertSame(['hr@naoero.test'], $log->to);
        $this->assertSame(['ceo@naoero.test'], $log->cc);
        $this->assertSame('Naoero HR', $log->from_name);
        $this->assertSame('careers@naoero.test', $log->from_address);
        $this->assertSame('New application: Cabin Crew from Sam Citizen', $log->subject);
    }

    public function test_switches_and_test_mode(): void
    {
        Emails::ensureTemplates();
        EmailTemplate::where('key', 'inquiry.contact.staff')->update(['is_active' => false]);
        $this->contact();
        $this->assertCount(0, $this->sent('inquiry.contact.staff'));

        EmailTemplate::where('key', 'inquiry.contact.staff')->update(['is_active' => true]);
        app(Emails::class)->saveSettings(['enabled' => false]);
        $this->contact();
        $this->assertCount(0, $this->sent('inquiry.contact.staff'));

        // Test mode: everything goes to one address, the real recipients are kept.
        app(Emails::class)->saveSettings(['enabled' => true, 'redirect_to' => 'tester@naoero.test']);
        $this->contact();
        $log = $this->sent('inquiry.contact.staff')[0]->log;
        $this->assertSame(['tester@naoero.test'], $log->to);
        $this->assertStringStartsWith('[Test mode] ', $log->subject);
        $this->assertSame(['ops@naoero.test'], $log->context['intended']['to']);
    }

    public function test_a_mail_server_failure_is_logged_and_never_breaks_the_form(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('Connection refused'));

        $this->postJson('/api/feedback', ['name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'Great flight'])->assertCreated();

        $log = EmailLog::where('template_key', 'inquiry.feedback.staff')->sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame('Connection refused', $log->error);
    }

    public function test_staff_edit_preview_test_and_reset_an_email(): void
    {
        $this->actingAs($this->admin)->get(route('admin.emails.index'))->assertOk()
            ->assertSee('New contact message (staff alert)')->assertSee('Website forms')->assertSee('ops@naoero.test');
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['tab' => 'log']))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['tab' => 'settings']))->assertOk()->assertSee('Default alert recipients');
        $this->actingAs($this->admin)->get(route('admin.emails.templates.show', 'inquiry.contact.staff'))->assertOk()->assertSee('Live preview');

        $form = [
            'is_active' => '1', 'to' => ['Sales@Naoero.test', 'sales@naoero.test'], 'cc' => ['cc@naoero.test'], 'bcc' => [],
            'reply_to' => '{{email}}', 'subject' => 'Contact from {{name}}', 'heading' => 'Hi team',
            'body' => "**{{name}}** wrote:\n\n{{message}}\n\n- one\n- two", 'button_label' => 'Open', 'button_url' => '{{admin_link}}',
        ];
        $preview = $this->actingAs($this->admin)->postJson(route('admin.emails.templates.preview', 'inquiry.contact.staff'), [...$form, 'subject' => 'Hi {{nmae}}'])->assertOk();
        $this->assertSame(['nmae'], $preview->json('unknown'));
        $this->assertStringContainsString('<strong>Jane Citizen</strong> wrote:', $preview->json('html'));
        $this->assertStringContainsString('<ul', $preview->json('html'));

        $this->actingAs($this->admin)->put(route('admin.emails.templates.update', 'inquiry.contact.staff'), $form)
            ->assertRedirect(route('admin.emails.templates.show', 'inquiry.contact.staff'));
        $template = EmailTemplate::where('key', 'inquiry.contact.staff')->sole();
        $this->assertSame(['sales@naoero.test'], $template->to);
        $this->assertSame('Contact from {{name}}', $template->subject);

        $this->actingAs($this->admin)->postJson(route('admin.emails.templates.test', 'inquiry.contact.staff'), ['test_to' => 'me@naoero.test'])
            ->assertOk()->assertJson(['ok' => true]);
        $test = $this->sent('inquiry.contact.staff')[0]->log;
        $this->assertSame(['me@naoero.test'], $test->to);
        $this->assertTrue($test->is_test);
        $this->assertSame('[Test] Contact from Jane Citizen', $test->subject);

        // Bad addresses and links are refused.
        $this->actingAs($this->admin)->put(route('admin.emails.templates.update', 'inquiry.contact.staff'), [...$form, 'to' => ['not-an-email'], 'button_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors(['to.0', 'button_url']);

        $this->actingAs($this->admin)->post(route('admin.emails.templates.reset', 'inquiry.contact.staff'))->assertRedirect();
        $template->refresh();
        $this->assertNull($template->to);
        $this->assertSame('New contact message: {{subject}}', $template->subject);

        $this->actingAs($this->admin)->patch(route('admin.emails.templates.toggle', 'inquiry.contact.staff'))->assertRedirect();
        $this->assertFalse($template->fresh()->is_active);
    }

    public function test_settings_and_the_mail_server_password_is_kept_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->admin)->put(route('admin.emails.settings'), [
            'enabled' => '1', 'from_name' => 'Naoero Airlines', 'from_address' => 'registrations@napacificbridge.com',
            'alert_to' => ['a@naoero.test', 'b@naoero.test'], 'alert_cc' => [], 'alert_bcc' => ['c@naoero.test'], 'footer' => 'Small print',
        ])->assertRedirect(route('admin.emails.index', ['tab' => 'settings']));
        $settings = (new Emails(app(ServerLog::class)))->settings();
        $this->assertSame(['a@naoero.test', 'b@naoero.test'], $settings['alert_to']);
        $this->assertSame('registrations@napacificbridge.com', $settings['from_address']);

        $this->actingAs($this->admin)->put(route('admin.emails.settings'), ['from_name' => 'X', 'from_address' => 'nope'])->assertSessionHasErrors('from_address');

        $this->actingAs($this->admin)->put(route('admin.emails.server'), [
            'mailer' => 'smtp', 'host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'ssl', 'username' => 'u@example.com', 'password' => 'S3cret-pass',
        ])->assertRedirect();
        $stored = json_decode(DB::table('email_settings')->where('key', 'server')->value('value'), true);
        $this->assertNotSame('S3cret-pass', $stored['password']);
        $this->assertStringNotContainsString('S3cret-pass', $this->actingAs($this->admin)->get(route('admin.emails.index', ['tab' => 'settings']))->assertOk()->assertSee('smtp.example.com')->getContent());

        // Saved again without a password: the old one stays.
        $this->actingAs($this->admin)->put(route('admin.emails.server'), ['mailer' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'u@example.com'])->assertRedirect();
        $this->assertSame($stored['password'], json_decode(DB::table('email_settings')->where('key', 'server')->value('value'), true)['password']);
    }

    public function test_the_sent_log_shows_an_email_and_sends_it_again(): void
    {
        $this->contact();
        $log = EmailLog::where('template_key', 'inquiry.contact.staff')->sole();

        $this->actingAs($this->admin)->getJson(route('admin.emails.log.show', $log))->assertOk()
            ->assertJsonPath('subject', 'New contact message: Baggage')->assertJsonPath('to', ['ops@naoero.test']);
        $this->actingAs($this->admin)->post(route('admin.emails.log.resend', $log))->assertRedirect();
        $this->assertSame(2, EmailLog::where('template_key', 'inquiry.contact.staff')->where('status', 'sent')->count());
        $this->assertCount(2, $this->sent('inquiry.contact.staff'));
    }

    public function test_viewing_and_changing_need_the_email_permissions(): void
    {
        $nobody = User::factory()->create(['status' => 'active']);
        $this->actingAs($nobody)->get(route('admin.emails.index'))->assertForbidden();

        $viewer = User::factory()->create(['status' => 'active']);
        $viewer->givePermissionTo('emails.view');
        $this->actingAs($viewer)->get(route('admin.emails.index'))->assertOk();
        $this->actingAs($viewer)->get(route('admin.emails.templates.show', 'inquiry.contact.staff'))->assertOk();
        $this->actingAs($viewer)->patch(route('admin.emails.templates.toggle', 'inquiry.contact.staff'))->assertForbidden();
        $this->actingAs($viewer)->put(route('admin.emails.settings'), ['from_name' => 'X', 'from_address' => 'x@naoero.test'])->assertForbidden();

        // The mail server also needs the integrations permission.
        $manager = User::factory()->create(['status' => 'active']);
        $manager->givePermissionTo(['emails.view', 'emails.manage']);
        $this->actingAs($manager)->put(route('admin.emails.server'), ['mailer' => 'log'])->assertForbidden();
    }

    public function test_server_alerts_and_the_low_stock_list_are_emailed(): void
    {
        $this->artisan('naoero:ops-alert', ['level' => 'error', 'message' => 'Website down'])->assertSuccessful();
        $log = $this->sent('system.ops_alert')[0]->log;
        $this->assertSame(['ops@naoero.test'], $log->to);
        $this->assertSame('Alert: Naoero - Website down', $log->subject);

        // Nobody set anywhere: the old .env list is still used.
        app(Emails::class)->saveSettings(['alert_to' => []]);
        config(['naoero.ops_alert_emails' => ['legacy@naoero.test']]);
        $this->artisan('naoero:ops-alert', ['level' => 'info', 'message' => 'Website back'])->assertSuccessful();
        $this->assertSame(['legacy@naoero.test'], $this->sent('system.ops_alert')[1]->log->to);
    }
}
