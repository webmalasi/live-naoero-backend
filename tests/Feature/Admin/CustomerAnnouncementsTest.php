<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\V1\AppApiTestCase;

/**
 * General notifications from the admin reach every customer's inbox
 * (website and app), accounts made later included, and leave it when
 * switched off, deleted or ended.
 */
class CustomerAnnouncementsTest extends AppApiTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('Super Admin');
    }

    private function inbox(string $token): array
    {
        return $this->api('GET', 'me/notifications', token: $token)->assertOk()->json();
    }

    public function test_a_general_notification_reaches_every_customer_and_later_accounts(): void
    {
        $ana = $this->signUp()['accessToken'];

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'New Brisbane flights',
            'body' => 'Twice weekly from March.',
            'link_url' => '/specials',
            'link_label' => 'See fares',
            'send_push' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.announcements.index'));

        $list = $this->inbox($ana);
        $notice = collect($list['notifications'])->firstWhere('type', 'announcement');
        $this->assertSame('general', $notice['category']);
        $this->assertSame('New Brisbane flights', $notice['title']);
        $this->assertSame(['screen' => 'link', 'url' => 'https://napacificbridge.info/specials'], $notice['action']);
        $this->assertSame(1, $list['unreadByCategory']['general']);

        // An account made afterwards gets it when it opens its inbox, once.
        $ben = $this->signUp('ben@example.com')['accessToken'];
        $this->assertCount(1, collect($this->inbox($ben)['notifications'])->where('type', 'announcement'));
        $this->assertCount(1, collect($this->inbox($ben)['notifications'])->where('type', 'announcement'));

        $id = (int) DB::table('customer_announcements')->value('id');
        $this->actingAs($this->admin)->get(route('admin.announcements.index'))->assertOk()->assertSee('New Brisbane flights');

        // Edited: the notices already sent change with it.
        $this->actingAs($this->admin)->put(route('admin.announcements.update', $id), [
            'title' => 'New Brisbane flights from 3 March', 'body' => 'Twice weekly.', 'send_push' => '0', 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame('New Brisbane flights from 3 March', collect($this->inbox($ana)['notifications'])->firstWhere('type', 'announcement')['title']);

        // Deleted by the customer: it never comes back.
        $noticeId = collect($this->inbox($ana)['notifications'])->firstWhere('type', 'announcement')['id'];
        $this->api('DELETE', "me/notifications/{$noticeId}", token: $ana)->assertOk();
        $this->assertCount(0, collect($this->inbox($ana)['notifications'])->where('type', 'announcement'));

        // Switched off: out of every inbox.
        $this->actingAs($this->admin)->patch(route('admin.announcements.toggle', $id))->assertRedirect();
        $this->assertCount(0, collect($this->inbox($ben)['notifications'])->where('type', 'announcement'));
        $this->assertSame(0, DB::table('customer_notifications')->where('type', 'announcement')->count());
    }

    public function test_a_scheduled_notification_waits_and_an_ended_one_leaves(): void
    {
        $ana = $this->signUp()['accessToken'];
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'title' => 'Sale', 'body' => 'Starts soon.', 'is_active' => '1',
            'starts_at' => now()->addHour()->timezone(config('app.timezone'))->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHours(3)->timezone(config('app.timezone'))->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $this->assertCount(0, collect($this->inbox($ana)['notifications'])->where('type', 'announcement'));

        $this->travel(2)->hours();
        $this->artisan('naoero:announcements')->assertSuccessful();
        $this->assertSame(1, DB::table('customer_notifications')->where('type', 'announcement')->count());

        $this->travel(2)->hours();
        $this->artisan('naoero:announcements')->assertSuccessful();
        $this->assertCount(0, collect($this->inbox($ana)['notifications'])->where('type', 'announcement'));
    }

    public function test_a_password_change_is_in_the_inbox(): void
    {
        $session = $this->signUp();
        $this->api('POST', 'auth/change-password', ['currentPassword' => 'Passw0rd!', 'newPassword' => 'N3w-Passw0rd'], $session['accessToken'])->assertOk();

        $types = array_column($this->inbox($session['accessToken'])['notifications'], 'type');
        $this->assertContains('password_changed', $types);
    }
}
