<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\JobApplication;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function career(): Career
    {
        return Career::create([
            'title' => 'Cabin Crew', 'slug' => 'cabin-crew', 'department' => 'Inflight',
            'location' => 'Naoero', 'employment_type' => 'Full-time',
            'short_description' => 'Join the crew.', 'is_active' => true, 'sort_order' => 1,
        ]);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_cv_is_kept_private_and_only_staff_with_careers_access_can_open_it(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $this->post('/api/careers/'.$this->career()->id.'/apply', [
            'first_name' => 'Ana', 'last_name' => 'Deiye', 'email' => 'ana@example.com',
            'resume' => UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $application = JobApplication::firstOrFail();
        Storage::disk('local')->assertExists($application->resume_path);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'No CV may be saved where the public can open it.');
        $this->assertSame(route('admin.job-applications.resume', $application), $application->resume_url);

        $this->get($application->resume_url)->assertRedirect(route('login'));
        $this->actingAs($this->staff('Flight Operations Manager'))->get($application->resume_url)->assertForbidden();
        $this->actingAs($this->staff('Data Analyst'))->get($application->resume_url)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('ana-deiye-cv.pdf');
    }

    public function test_public_forms_are_rate_limited_with_a_friendly_json_answer(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/contact', [])->assertStatus(422);
        }

        $this->postJson('/api/contact', [])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson([
                'success' => false,
                'status' => 429,
                'code' => 'too_many_requests',
                'message' => 'Too many requests. Please wait a moment and try again.',
            ]);
    }

    public function test_admin_sign_in_pauses_after_five_wrong_passwords(): void
    {
        $user = $this->staff('Admin');

        foreach (range(1, 5) as $i) {
            $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'The provided credentials do not match our flight operations records.']);
        }

        // Even the right password waits until the pause is over.
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));

        RateLimiter::clear('admin-login:'.strtolower($user->email).'|127.0.0.1');
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_staff_api_sign_in_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(401);
        }
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    }

    public function test_api_errors_never_reveal_class_names_routes_or_stack_traces(): void
    {
        $this->postJson('/api/careers/999999/apply', [])
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'status' => 404, 'code' => 'not_found', 'message' => 'Not found.']);

        $this->deleteJson('/api/faqs')
            ->assertStatus(405)
            ->assertJsonPath('code', 'method_not_allowed')
            ->assertJsonPath('message', 'This method is not allowed here.');

        // Our own wording is kept.
        $this->getJson('/api/destinations/no-such-place')->assertNotFound()->assertJsonPath('success', false);

        Route::get('/api/test-crash', fn () => throw new \RuntimeException('SQLSTATE secret detail /var/www/html/app'));
        $crash = $this->getJson('/api/test-crash')->assertStatus(500)
            ->assertJsonPath('code', 'internal_error')
            ->assertJsonPath('message', 'Something went wrong. Please try again.');
        $this->assertNotNull($crash->json('requestId'));
        $this->assertStringNotContainsString('SQLSTATE', $crash->getContent());
        $this->assertStringNotContainsString('/var/www', $crash->getContent());
    }

    public function test_app_api_errors_keep_the_documented_error_shape(): void
    {
        $this->getJson('/api/v1/no-such-thing')
            ->assertNotFound()
            ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'Not found.']]);

        Route::get('/api/v1/test-crash', fn () => throw new \LogicException('boom at /var/www/html'));
        $crash = $this->getJson('/api/v1/test-crash')->assertStatus(500);
        $this->assertSame('internal_error', $crash->json('error.code'));
        $this->assertStringNotContainsString('/var/www', $crash->getContent());
    }

    public function test_admin_pages_show_the_branded_error_page_without_details(): void
    {
        $admin = $this->staff('Super Admin');

        $this->actingAs($admin)->get('/admin/no-such-page')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Admin home')
            ->assertDontSee('NotFoundHttpException');

        $this->actingAs($this->staff('Flight Operations Manager'))->get(route('admin.job-applications.index'))
            ->assertForbidden()
            ->assertSee('ERROR 403')
            ->assertSee('Ask an administrator to grant it in Roles &amp; Tiers.', false);

        Route::middleware('web')->get('/web-test-crash', fn () => throw new \RuntimeException('SQLSTATE secret'));
        $this->get('/web-test-crash')
            ->assertStatus(500)
            ->assertSee('Something went wrong')
            ->assertSee('Try again')
            ->assertDontSee('SQLSTATE');
    }

    public function test_an_svg_with_script_is_refused_anywhere_in_the_admin_panel(): void
    {
        Storage::fake('public');
        $admin = $this->staff('Super Admin');
        $evil = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.cookie)"><circle r="4"/></svg>');

        $this->actingAs($admin)->from(route('admin.settings.index'))
            ->post(route('admin.settings.update'), ['site_logo_file' => $evil])
            ->assertSessionHasErrors(['site_logo_file' => 'This SVG contains scripts or embedded content and cannot be uploaded. Please export it again as a plain SVG, or upload a PNG or WebP.']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_ops_alert_command_records_the_alert_in_the_server_log(): void
    {
        $this->artisan('naoero:ops-alert', ['level' => 'error', 'message' => 'Backend health check failed (HTTP 502)'])
            ->assertSuccessful();

        $this->assertDatabaseHas('server_logs', ['source' => 'ops', 'level' => 'error', 'message' => 'Backend health check failed (HTTP 502)']);
    }
}
