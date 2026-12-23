<?php

namespace Tests\Feature\Admin;

use App\Models\Notice;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'email' => 'admin@naoero-airlines.com',
            'status' => 'active',
        ]);
        $this->admin->assignRole('Super Admin');
    }

    public function test_admin_can_view_notices_dashboard()
    {
        Notice::create([
            'title' => 'Update and News',
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
            'type' => 'warning',
            'is_active' => true,
            'duration_hours' => 24,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.notices.index'));
        $response->assertStatus(200);
        $response->assertSee('Flight 201 to Nauru has been rescheduled');
        $response->assertSee('Notice Bar');
        $response->assertSee('Flight Announcements');
    }

    public function test_admin_can_create_notice_with_duration_hours()
    {
        $response = $this->actingAs($this->admin)->post(route('admin.notices.store'), [
            'title' => 'Update and News',
            'badge_text' => 'Weather Alert',
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
            'link' => '/flight-schedule',
            'type' => 'warning',
            'is_active' => 1,
            'duration_hours' => 48,
            'priority' => 10,
        ]);

        $response->assertRedirect(route('admin.notices.index'));
        $this->assertDatabaseHas('notices', [
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
            'duration_hours' => 48,
            'type' => 'warning',
            'is_active' => true,
        ]);

        $notice = Notice::where('message', 'like', '%Flight 201%')->first();
        $this->assertNotNull($notice->expires_at);
        $this->assertTrue($notice->isActiveNow());
    }

    public function test_admin_can_toggle_individual_notice_status()
    {
        $notice = Notice::create([
            'title' => 'Test Notice',
            'message' => 'Flight 201 to Nauru update',
            'type' => 'info',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->patch(route('admin.notices.toggle-active', $notice));
        $this->assertFalse($notice->fresh()->is_active);

        $this->actingAs($this->admin)->patch(route('admin.notices.toggle-active', $notice));
        $this->assertTrue($notice->fresh()->is_active);
    }

    public function test_admin_can_extend_notice_duration()
    {
        $notice = Notice::create([
            'title' => 'Weather Notice',
            'message' => 'Flight 201 delayed',
            'type' => 'warning',
            'is_active' => true,
            'duration_hours' => 12,
            'starts_at' => now(),
            'expires_at' => now()->addHours(12),
        ]);

        $response = $this->actingAs($this->admin)->patch(route('admin.notices.extend-time', $notice), [
            'hours' => 24,
        ]);

        $response->assertSessionHas('success');
        $this->assertGreaterThan(12, $notice->fresh()->duration_hours);
    }

    public function test_admin_can_toggle_global_master_switch()
    {
        SiteSetting::updateOrCreate(
            ['key' => 'notice_bar_enabled'],
            ['value' => '1', 'group' => 'general', 'type' => 'boolean']
        );

        $this->actingAs($this->admin)->post(route('admin.notices.toggle-master'));
        $this->assertEquals('0', SiteSetting::where('key', 'notice_bar_enabled')->value('value'));

        $this->actingAs($this->admin)->post(route('admin.notices.toggle-master'));
        $this->assertEquals('1', SiteSetting::where('key', 'notice_bar_enabled')->value('value'));
    }

    public function test_public_api_returns_active_unexpired_notices()
    {
        // Active notice
        Notice::create([
            'title' => 'Update and News',
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
            'type' => 'warning',
            'is_active' => true,
            'duration_hours' => 24,
            'starts_at' => now()->subHour(),
            'expires_at' => now()->addHours(23),
        ]);

        // Expired notice
        Notice::create([
            'title' => 'Old Notice',
            'message' => 'Old expired announcement',
            'type' => 'info',
            'is_active' => true,
            'duration_hours' => 5,
            'starts_at' => now()->subDays(2),
            'expires_at' => now()->subDay(),
        ]);

        $response = $this->getJson(route('api.notice-bar.index'));
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'master_enabled' => true,
        ]);
        $response->assertJsonFragment([
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
        ]);
        $response->assertJsonMissing([
            'message' => 'Old expired announcement',
        ]);
    }

    public function test_notices_api_endpoints()
    {
        $notice = Notice::create([
            'title' => 'Update and News',
            'badge_text' => 'Weather Alert',
            'message' => 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions',
            'type' => 'warning',
            'is_active' => true,
            'duration_hours' => 24,
            'starts_at' => now(),
            'expires_at' => now()->addHours(24),
            'priority' => 10,
        ]);

        // GET /api/notices
        $listResponse = $this->getJson(route('api.notices.index'));
        $listResponse->assertStatus(200);
        $listResponse->assertJsonStructure([
            'success',
            'master_enabled',
            'count',
            'data',
        ]);

        // GET /api/notices/latest
        $latestResponse = $this->getJson(route('api.notices.latest'));
        $latestResponse->assertStatus(200);
        $latestResponse->assertJsonPath('data.id', $notice->id);
        $latestResponse->assertJsonPath('data.badge_text', 'Weather Alert');

        // GET /api/notices/{id}
        $singleResponse = $this->getJson(route('api.notices.show', $notice->id));
        $singleResponse->assertStatus(200);
        $singleResponse->assertJsonPath('data.message', 'Flight 201 to Nauru has been rescheduled due to adverse weather conditions');
    }

    public function test_admin_chooses_the_pages_a_ticker_runs_on(): void
    {
        $this->actingAs($this->admin)->post(route('admin.notices.store'), [
            'title' => 'Season\'s Greetings',
            'message' => 'Merry Christmas and a very Happy New Year! 🎉',
            'type' => 'festive',
            'is_active' => 1,
            'pages_shown' => 1,
            'pages' => ['home', 'flight-schedule'],
        ])->assertRedirect(route('admin.notices.index'));

        $notice = Notice::where('type', 'festive')->firstOrFail();
        $this->assertSame(['home', 'flight-schedule'], $notice->pageKeys());
        $this->assertSame('Merry Christmas and a very Happy New Year! 🎉', $notice->message);

        // "Every page" wins over single pages.
        $this->actingAs($this->admin)->put(route('admin.notices.update', $notice), [
            'title' => $notice->title,
            'message' => $notice->message,
            'type' => 'festive',
            'is_active' => 1,
            'pages_shown' => 1,
            'pages' => ['home', 'all'],
        ]);
        $this->assertSame(['all'], $notice->fresh()->pageKeys());
    }

    public function test_the_quick_editor_without_a_page_choice_keeps_the_pages(): void
    {
        $notice = Notice::create(['title' => 'Xmas', 'message' => 'Hello', 'type' => 'festive', 'is_active' => true, 'pages' => ['home']]);

        $this->actingAs($this->admin)->put(route('admin.notices.update', $notice), [
            'title' => 'Xmas', 'message' => 'Hello again', 'type' => 'festive', 'is_active' => 1,
        ]);

        $this->assertSame(['home'], $notice->fresh()->pageKeys());
        $this->assertSame('Hello again', $notice->fresh()->message);
    }

    public function test_an_unknown_page_is_refused(): void
    {
        $this->actingAs($this->admin)->post(route('admin.notices.store'), [
            'title' => 'Bad', 'message' => 'Bad', 'type' => 'info', 'pages_shown' => 1, 'pages' => ['nowhere'],
        ])->assertSessionHasErrors('pages.0');
    }

    public function test_the_notice_bar_lists_the_tickers_for_the_page_asked(): void
    {
        Notice::create(['title' => 'Everywhere', 'message' => 'Every page', 'type' => 'info', 'is_active' => true]);
        Notice::create(['title' => 'Home', 'message' => 'Homepage only', 'type' => 'festive', 'is_active' => true, 'pages' => ['home']]);
        Notice::create(['title' => 'Schedule', 'message' => 'Schedule only', 'type' => 'info', 'is_active' => true, 'pages' => ['flight-schedule']]);

        $messages = fn (string $url) => collect($this->getJson($url)->assertOk()->json('items'))->pluck('message')->sort()->values()->all();

        $this->assertSame(['Every page'], $messages('/api/notice-bar'));
        $this->assertSame(['Every page', 'Homepage only'], $messages('/api/notice-bar?page=home'));
        $this->assertSame(['Every page', 'Schedule only'], $messages('/api/notice-bar?page=flight-schedule'));
        $this->assertSame(['Every page'], $messages('/api/notice-bar?page=unknown'));
        $this->assertSame(['home'], collect($this->getJson('/api/notice-bar?page=home')->json('items'))->firstWhere('message', 'Homepage only')['pages']);
    }

    public function test_corporate_login_switch_is_off_until_turned_on(): void
    {
        $this->assertFalse($this->getJson('/api/settings')->assertOk()->json('data.corporate_login_enabled'));

        SiteSetting::updateOrCreate(['key' => 'corporate_login_enabled'], ['value' => '1', 'group' => 'general', 'type' => 'boolean']);

        $this->assertTrue($this->getJson('/api/settings')->json('data.corporate_login_enabled'));
    }

    public function test_the_dashboard_lists_every_ticker_and_counts_them_by_status(): void
    {
        $festive = Notice::create(['title' => 'Greetings', 'message' => 'Merry Christmas and a very Happy New Year!', 'type' => 'festive', 'is_active' => true, 'priority' => 50, 'pages' => ['home', 'flight-schedule'], 'starts_at' => now()->subHour(), 'expires_at' => now()->addWeek()]);
        Notice::create(['title' => 'Old', 'message' => 'Rescheduled flight', 'type' => 'warning', 'is_active' => true, 'priority' => 10, 'starts_at' => now()->subWeeks(2), 'expires_at' => now()->subWeek()]);
        Notice::create(['title' => 'Later', 'message' => 'Next month', 'type' => 'info', 'is_active' => true, 'starts_at' => now()->addDay(), 'expires_at' => now()->addDays(3)]);
        Notice::create(['title' => 'Off', 'message' => 'Switched off', 'type' => 'info', 'is_active' => false]);

        $response = $this->actingAs($this->admin)->get(route('admin.notices.index'))->assertOk();
        // A ticker chosen for some pages only is listed too (and shown in the preview).
        $response->assertSee('Merry Christmas and a very Happy New Year!')->assertSee('Rescheduled flight')->assertSee('Next month')->assertSee('Switched off');
        $this->assertSame(1, $response->viewData('activeCount'));
        $this->assertSame(1, $response->viewData('scheduledCount'));
        $this->assertSame(1, $response->viewData('expiredCount'));
        $this->assertSame(1, $response->viewData('inactiveCount'));
        $this->assertTrue($response->viewData('notices')->contains($festive));
    }

    public function test_a_new_ticker_starts_with_no_link(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.notices.create'))->assertOk()->getContent();
        $this->assertStringContainsString("link: '',", $html);
        $this->assertStringNotContainsString("link: '/destinations'", $html);
    }
}
