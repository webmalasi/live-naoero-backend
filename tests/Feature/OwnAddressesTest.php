<?php

namespace Tests\Feature;

use App\Services\Content\OwnAddresses;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Each server stands alone: content saved with another of our addresses
 * (the live one on the AWS test server, or an earlier one) goes out with this
 * server's own, and a test server's scheduler leaves customers, NAB and
 * Zenith alone.
 */
class OwnAddressesTest extends TestCase
{
    private function onTestServer(): void
    {
        config(['app.url' => 'https://api.napacificbridge.co.in', 'app.website_url' => 'https://napacificbridge.co.in']);
    }

    public function test_our_other_addresses_become_this_servers_own(): void
    {
        $this->onTestServer();
        $text = '<img src="https://api.napacificbridge.info/storage/a.jpg"> <a href="https://www.napacificbridge.info/about/">About</a>'
            .' http://api.napacificbridge.info:443/storage/b.pdf https://napacificbridge.info';

        $this->assertSame('<img src="https://api.napacificbridge.co.in/storage/a.jpg"> <a href="https://napacificbridge.co.in/about/">About</a>'
            .' https://api.napacificbridge.co.in/storage/b.pdf https://napacificbridge.co.in',
            app(OwnAddresses::class)->localise($text));
    }

    public function test_other_sites_and_look_alike_hosts_are_left_alone(): void
    {
        $this->onTestServer();
        // Only .info and .co.in are ours: the old IP and nip.io addresses are not.
        $text = 'http://naoero.37.60.224.111.nip.io/storage/b.pdf http://37.60.224.111:3220/api/x https://tstws2.ttinteractive.com/x https://api.napacificbridge.info.example.com/x https://evilnapacificbridge.info/x mailto:help@napacificbridge.info napacificbridge.info';

        $this->assertSame($text, app(OwnAddresses::class)->localise($text));
    }

    public function test_the_live_server_keeps_its_own_address_and_takes_in_the_others(): void
    {
        config(['app.url' => 'https://api.napacificbridge.info', 'app.website_url' => 'https://napacificbridge.info']);

        $this->assertSame('https://api.napacificbridge.info/a https://api.napacificbridge.info/b https://napacificbridge.info/c',
            app(OwnAddresses::class)->localise('https://api.napacificbridge.info/a https://api.napacificbridge.co.in/b https://www.napacificbridge.co.in/c'));
    }

    public function test_only_the_info_and_co_in_websites_may_call_the_api_from_a_browser(): void
    {
        Route::get('/api/own-cors-check', fn () => response()->json(['ok' => true]));
        foreach (['https://napacificbridge.info', 'https://www.napacificbridge.info', 'https://napacificbridge.co.in', 'https://www.napacificbridge.co.in'] as $site) {
            $this->withHeaders(['Origin' => $site])->get('/api/own-cors-check')->assertHeader('Access-Control-Allow-Origin', $site);
        }
        foreach (['https://naoero.37.60.224.111.nip.io', 'http://37.60.224.111:3220', 'https://example.com', 'http://napacificbridge.info'] as $other) {
            $this->withHeaders(['Origin' => $other])->get('/api/own-cors-check')->assertHeaderMissing('Access-Control-Allow-Origin');
        }
        // The app sends no Origin and is not affected.
        $this->get('/api/own-cors-check')->assertOk();
    }

    public function test_api_answers_and_pages_carry_this_servers_address(): void
    {
        $this->onTestServer();
        Route::get('/own-urls-json', fn () => response()->json(['image' => 'https://api.napacificbridge.info/storage/d.jpg', 'body' => '<a href="https://napacificbridge.info/shop">Shop</a>']));
        Route::get('/own-urls-page', fn () => response('<a href="https://api.napacificbridge.info/storage/e.pdf">PDF</a>'));

        $json = $this->get('/own-urls-json')->assertOk();
        $this->assertStringNotContainsString('napacificbridge.info', $json->getContent());
        $json->assertJson(['image' => 'https://api.napacificbridge.co.in/storage/d.jpg', 'body' => '<a href="https://napacificbridge.co.in/shop">Shop</a>']);

        $this->get('/own-urls-page')->assertOk()->assertSee('https://api.napacificbridge.co.in/storage/e.pdf', false)
            ->assertDontSee('napacificbridge.info', false);
    }

    public function test_redirects_and_files_are_not_rewritten(): void
    {
        $this->onTestServer();
        Route::get('/own-urls-away', fn () => redirect()->away('https://napacificbridge.info/x'));
        Route::get('/own-urls-file', fn () => response('https://api.napacificbridge.info/f', 200, ['Content-Type' => 'application/pdf']));

        $this->get('/own-urls-away')->assertRedirect('https://napacificbridge.info/x');
        $this->assertSame('https://api.napacificbridge.info/f', $this->get('/own-urls-file')->getContent());
    }

    public function test_a_test_server_scheduler_skips_tasks_that_reach_customers_or_payments(): void
    {
        $outside = ['naoero:shop-reconcile', 'naoero:booking-payments-reconcile', 'naoero:zenith-events --failed', 'naoero:announcements'];
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => trim(preg_replace('/^.*artisan.? /', '', $e->command)));

        foreach ([true, false] as $on) {
            config(['naoero.schedule_external' => $on]);
            foreach ($outside as $command) {
                $this->assertSame($on, $events[$command]->filtersPass($this->app), "{$command} with schedule_external ".var_export($on, true));
                $this->assertTrue($events[$command]->onOneServer, "{$command} runs once across servers sharing a database");
            }
            // Everything else still runs on every server.
            foreach (['naoero:prune', 'naoero:guest-visits', 'naoero:shop-low-stock', 'naoero:geoip-update'] as $command) {
                $this->assertTrue($events[$command]->filtersPass($this->app), $command);
            }
        }
    }
}
