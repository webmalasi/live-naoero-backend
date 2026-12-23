<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Api\V1\AppApiTestCase;

/**
 * The dashboard shows real figures: paid bookings and their takings,
 * routes, departures, and what is waiting for the team; staff without
 * access to bookings don't see them.
 */
class DashboardInsightsTest extends AppApiTestCase
{
    private function booking(string $pnr, string $status, float $total, string $route, ?string $departure = null): void
    {
        $customerId = DB::table('customers')->value('id') ?? $this->signUp()['customer']['id'];
        DB::table('bookings')->insert([
            'id' => (string) Str::uuid(), 'customer_id' => $customerId, 'zenith_environment' => 'Preprod', 'pnr' => $pnr, 'status' => $status,
            'currency' => 'AUD', 'total_amount' => $total, 'amount_due' => 0, 'time_limit' => now()->addDay(),
            'route' => $route, 'source' => 'app', 'passenger_count' => 2, 'customer_name' => 'Ana Citizen',
            'departure_at' => $departure, 'summary' => '{}', 'zenith_booking' => '{}', 'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
    }

    public function test_the_dashboard_shows_real_takings_routes_and_open_work(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');

        $this->booking('003AAA', 'ticketed', 1200.50, 'BNE → INU', now()->addDays(3)->toDateTimeString());
        $this->booking('003BBB', 'ticketed', 800, 'BNE → INU');
        $this->booking('003CCC', 'expired', 500, 'INU → TRW');
        DB::table('inquiries')->insert(['type' => 'contact', 'name' => 'Sam', 'email' => 'sam@example.com', 'message' => 'Hi', 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->get(route('admin.dashboard', ['range' => 7]))->assertOk()
            ->assertSee('A$2,001')
            ->assertSee('67%')
            ->assertSee('2 tickets issued')
            ->assertSee('BNE → INU')
            ->assertSee('003AAA')
            ->assertSee('New enquiries')
            ->assertSee('Flight Network & Content Hub', false)
            ->assertSee('Inquiries Inbox')
            ->assertSee('Last 7 days');
    }

    public function test_the_pie_counts_every_ticketed_flight_by_where_it_lands(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');

        $this->booking('003AAA', 'ticketed', 900, 'BNE → INU → BNE');
        $this->booking('003BBB', 'ticketed', 500, 'BNE → INU');
        $this->booking('003CCC', 'ticketed', 400, 'INU → MAJ');
        $this->booking('003DDD', 'expired', 500, 'INU → TRW');
        DB::table('bookings')->where('pnr', '003CCC')->update(['created_at' => now()->subYear()]);

        $this->actingAs($admin)->get(route('admin.dashboard', ['range' => 7]))->assertOk()
            ->assertSee('Where people are flying')
            ->assertSee('Majuro')
            ->assertViewHas('insights', fn (array $i) => $i['flights']['destinations'] === [
                'total' => 4,
                'slices' => [
                    ['code' => 'INU', 'name' => 'Naoero', 'flights' => 2],
                    ['code' => 'BNE', 'name' => 'Brisbane', 'flights' => 1],
                    ['code' => 'MAJ', 'name' => 'Majuro', 'flights' => 1],
                ],
            ]);
    }

    public function test_staff_without_bookings_access_see_no_takings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $staff = User::factory()->create(['status' => 'active']);
        $this->booking('003AAA', 'ticketed', 1200.50, 'BNE → INU');

        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Flight takings')->assertDontSee('A$1,201')->assertDontSee('Takings per day');
    }
}
