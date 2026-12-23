<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Guests\DeviceInfo;
use App\Services\Guests\GuestVisits;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every hit on the website's /return-main is stored once, completely, and shown to those allowed. */
class GuestVisitsTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    private string $dir;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/guest-visits-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->dir);
        config(['naoero.guest_visits.directory' => $this->dir, 'naoero.guest_visits.geoip' => $this->dir.'/geoip']);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('Super Admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private static function line(string $id, array $with = []): string
    {
        return json_encode(array_merge([
            'id' => $id, 'time' => now()->toIso8601String(), 'ip' => '203.0.113.9', 'port' => '50111', 'scheme' => 'https', 'host' => 'napacificbridge.info',
            'method' => 'GET', 'uri' => '/return-main/?SearchType=TicketNumber&ReferenceNumber=1232415191708&TravelerSurname=kamal', 'protocol' => 'HTTP/2.0',
            'status' => '200', 'bytes' => '54243', 'duration' => '0.012', 'tls' => 'TLSv1.3', 'user_agent' => self::IPHONE, 'accept_language' => 'en-AU,en;q=0.9',
        ], $with), JSON_UNESCAPED_SLASHES)."\n";
    }

    private function write(string $text, string $file = 'return-main.log'): void
    {
        file_put_contents("{$this->dir}/{$file}", $text, FILE_APPEND);
    }

    private function import(): int
    {
        return app(GuestVisits::class)->import();
    }

    public function test_a_hit_is_stored_with_everything_and_only_once(): void
    {
        $this->write(self::line('a1'));
        $this->assertSame(1, $this->import());
        $this->assertSame(0, $this->import());

        $v = DB::table('guest_visits')->first();
        $this->assertSame(['page', 'TicketNumber', '1232415191708', 'kamal', '203.0.113.9', 'mobile', 'Apple', 'iPhone', 'iOS', '18.1', 'Safari', 'en-AU', 12],
            [$v->kind, $v->lookup_type, $v->reference, $v->surname, $v->ip, $v->device_type, $v->device_brand, $v->device_model, $v->os, $v->os_version, $v->browser, $v->language, (int) $v->duration_ms]);
        $this->assertSame('kamal', json_decode($v->params, true)['TravelerSurname']);
        $this->assertSame('50111', json_decode($v->details, true)['port']);
    }

    public function test_nothing_is_lost_over_partial_lines_rotation_and_bad_lines(): void
    {
        $this->write(self::line('a1').substr(self::line('a2'), 0, 40));
        $this->assertSame(1, $this->import()); // a2 is still being written
        $this->write(substr(self::line('a2'), 40));
        $this->assertSame(1, $this->import());

        // Rotated with a line not read yet.
        $this->write(self::line('a3'));
        rename("{$this->dir}/return-main.log", "{$this->dir}/return-main.log.1");
        $this->write(self::line('b1')."{broken \xff\n".self::line('b2', ['time' => 'not a time']).self::line('b3', ['uri' => "/return-main/?ReferenceNumber=%00%ff'\"<script>&a[]=1", 'ip' => 'x']));
        $this->assertSame(5, $this->import());
        $this->assertSame(0, $this->import());
        $this->assertSame(7, DB::table('guest_visits')->count());
        $this->assertSame(2, DB::table('guest_visits')->where('kind', 'unreadable')->count());
        $this->assertNull(DB::table('guest_visits')->where('visit_key', 'b3')->value('ip'));
    }

    public function test_each_kind_of_hit_is_told_apart(): void
    {
        $this->write(self::line('r', ['uri' => '/return-main?x=1', 'status' => '301']).self::line('d', ['uri' => '/return-main/__next._tree.txt?_rsc=1'])
            .self::line('h', ['method' => 'HEAD']).self::line('e', ['method' => 'POST', 'status' => '405']).self::line('p', ['status' => '304']));
        $this->import();
        $this->assertEquals(['r' => 'redirect', 'd' => 'data', 'h' => 'head', 'e' => 'error', 'p' => 'page'], DB::table('guest_visits')->pluck('kind', 'visit_key')->all());
    }

    public function test_older_hits_are_recovered_from_the_access_log(): void
    {
        $hit = '203.0.113.9 - - [20/Nov/2026:10:00:00 +0100] "GET /return-main/?ReferenceNumber=ABC123 HTTP/2.0" 200 5 "-" "'.self::IPHONE.'"'."\n";
        $this->write($hit.$hit.str_replace('/return-main/', '/return-mainland/', $hit).str_replace('20/Nov', '30/Nov', $hit), 'old.log');
        $visits = app(GuestVisits::class);
        $before = CarbonImmutable::parse('2026-11-25');
        $this->assertSame(2, $visits->importAccessLog("{$this->dir}/old.log", $before)); // the same line twice is two hits
        $this->assertSame(0, $visits->importAccessLog("{$this->dir}/old.log", $before));
    }

    public function test_the_admin_screens_show_search_and_flag_guessing(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->write(self::line("g{$i}", ['ip' => '198.51.100.7', 'uri' => "/return-main/?ReferenceNumber=REF00{$i}&TravelerSurname=%3Cscript%3Ealert(1)"]));
        }
        $this->write(self::line('a1'));
        // Opening the page reads the log by itself.
        $this->actingAs($this->admin)->get(route('admin.guest-visits.index'))->assertOk()
            ->assertSee('1232415191708')->assertSee('Possible guessing')->assertSee('198.51.100.7')->assertDontSee('<script>alert(1)', false);
        $this->actingAs($this->admin)->get(route('admin.guest-visits.index', ['search' => 'KAMAL', 'device' => 'mobile', 'with' => 'reference', 'from' => '2020-01-01']))
            ->assertOk()->assertSee('1232415191708')->assertDontSee('REF001');
        $this->actingAs($this->admin)->get(route('admin.guest-visits.index', ['search' => '100%']))->assertOk()->assertSee('No hits match');
        $this->actingAs($this->admin)->get(route('admin.guest-visits.show', DB::table('guest_visits')->where('visit_key', 'g1')->value('id')))
            ->assertOk()->assertSee('REF001')->assertSee('Same IP address')->assertSee('REF002')->assertDontSee('<script>alert(1)', false);
        $this->actingAs($this->admin)->get(route('admin.guest-visits.show', 999999))->assertNotFound();
    }

    public function test_the_export_is_complete_safe_for_spreadsheets_and_audited(): void
    {
        $this->write(self::line('a1', ['uri' => '/return-main/?ReferenceNumber=%3DHYPERLINK(1)']).self::line('a2'));
        $this->import();
        $csv = $this->actingAs($this->admin)->get(route('admin.guest-visits.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(1)", $csv);
        $this->assertStringContainsString('1232415191708', $csv);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Guest Visit Logs']);
    }

    public function test_view_and_export_need_their_own_permissions(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $this->actingAs($staff)->get(route('admin.guest-visits.index'))->assertForbidden();
        $staff->givePermissionTo('guests.view');
        $this->actingAs($staff->fresh())->get(route('admin.guest-visits.index'))->assertOk()->assertDontSee('Export CSV');
        $this->actingAs($staff->fresh())->get(route('admin.guest-visits.export'))->assertForbidden();
    }

    /** A value in the MaxMind DB format. */
    private static function mmdb(mixed $v): string
    {
        $head = fn (int $type, int $size) => $type > 7 ? chr($size).chr($type - 7) : chr(($type << 5) | $size);

        return match (true) {
            is_string($v) => (strlen($v) < 29 ? $head(2, strlen($v)) : chr((2 << 5) | 29).chr(strlen($v) - 29)).$v,
            is_int($v) => $head(6, 4).pack('N', $v),
            is_float($v) => $head(3, 8).pack('E', $v),
            array_is_list($v) => $head(11, count($v)).implode('', array_map(self::mmdb(...), $v)),
            default => $head(7, count($v)).implode('', array_map(fn ($k) => self::mmdb($k).self::mmdb($v[$k]), array_keys($v))),
        };
    }

    /** A database that knows 203.0.0.0/8 only, with this answer. */
    private function locationFile(string $name, array $answer, int $bits): void
    {
        $nodes = 104; // 96 zero bits, then the first 8 bits of the IPv4 address
        $pack = fn (int $l, int $r) => match ($bits) {
            24 => substr(pack('N', $l), 1).substr(pack('N', $r), 1),
            28 => substr(pack('N', $l), 1).chr((($l >> 24) << 4) | ($r >> 24)).substr(pack('N', $r), 1),
            32 => pack('NN', $l, $r),
        };
        $tree = '';
        for ($i = 0; $i < $nodes; $i++) {
            $next = $i === $nodes - 1 ? $nodes + 16 : $i + 1;
            $bit = $i < 96 ? 0 : (203 >> (103 - $i)) & 1;
            $tree .= $bit ? $pack($nodes, $next) : $pack($next, $nodes);
        }
        File::ensureDirectoryExists("{$this->dir}/geoip");
        file_put_contents("{$this->dir}/geoip/{$name}.mmdb", $tree.str_repeat("\0", 16).self::mmdb($answer)."\xab\xcd\xefMaxMind.com"
            .self::mmdb(['node_count' => $nodes, 'record_size' => $bits, 'ip_version' => 6, 'build_epoch' => 1796083200]));
    }

    public function test_visits_show_the_nearest_location_of_their_ip(): void
    {
        // Stored before the location database existed, then located afterwards.
        $this->write(self::line('a1'));
        $this->import();
        $this->actingAs($this->admin)->get(route('admin.guest-visits.index'))->assertOk()->assertSee('Location unknown')->assertSee('database is missing');

        $this->locationFile('city', ['city' => ['names' => ['en' => 'Brisbane']], 'subdivisions' => [['names' => ['en' => 'Queensland']]],
            'country' => ['iso_code' => 'AU', 'names' => ['en' => 'Australia']], 'location' => ['latitude' => -27.4705, 'longitude' => 153.026]], 28);
        $this->locationFile('asn', ['autonomous_system_number' => 1221, 'autonomous_system_organization' => 'Telstra Limited'], 24);
        $this->app->forgetInstance(GuestVisits::class);
        $this->write(self::line('a2').self::line('a3', ['ip' => '10.0.0.1']).self::line('a4', ['ip' => '2001:db8::1']));
        $this->assertSame(3, $this->import());

        $page = $this->actingAs($this->admin)->get(route('admin.guest-visits.index', ['search' => 'brisbane']))->assertOk()
            ->assertSee('Brisbane, Queensland, Australia')->assertSee('Telstra Limited')->assertDontSee('10.0.0.1');
        $this->assertSame(2, substr_count($page->getContent(), 'Brisbane, Queensland, Australia'));
        $this->actingAs($this->admin)->get(route('admin.guest-visits.show', DB::table('guest_visits')->where('visit_key', 'a2')->value('id')))
            ->assertOk()->assertSee('Brisbane, Queensland, Australia')->assertSee('-27.4705, 153.026')->assertSee('AS1221');
        $this->assertStringContainsString('Brisbane,Queensland,Australia', $this->actingAs($this->admin)->get(route('admin.guest-visits.export'))->streamedContent());
        $this->assertNull(DB::table('guest_ip_locations')->where('ip', '10.0.0.1')->value('country'));
    }

    public function test_a_broken_location_database_never_costs_a_visit(): void
    {
        File::ensureDirectoryExists("{$this->dir}/geoip");
        file_put_contents("{$this->dir}/geoip/city.mmdb", 'garbage');
        $this->write(self::line('a1'));
        $this->assertSame(1, $this->import());
        $this->assertDatabaseHas('guest_visits', ['visit_key' => 'a1', 'kind' => 'page', 'location_id' => null]);
    }

    #[DataProvider('devices')]
    public function test_devices_are_recognised(string $agent, array $hints, array $expected): void
    {
        $d = DeviceInfo::from($agent, $hints);
        $this->assertSame($expected, [$d['type'], $d['brand'], $d['os'], $d['browser']]);
    }

    public static function devices(): array
    {
        $android = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';

        return [
            'iPhone' => [self::IPHONE, [], ['mobile', 'Apple', 'iOS', 'Safari']],
            'Samsung phone' => [$android, [], ['mobile', 'Samsung', 'Android', 'Chrome']],
            'frozen agent, hints' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', ['model' => '"Pixel 9"', 'mobile' => '?1'], ['mobile', 'Google', 'Android', 'Chrome']],
            'Android tablet' => [str_replace([' Mobile', 'SM-S918B'], ['', 'SM-X710'], $android), [], ['tablet', 'Samsung', 'Android', 'Chrome']],
            'Windows Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 Edg/130.0.0.0', [], ['desktop', null, 'Windows', 'Edge']],
            'Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', [], ['desktop', 'Apple', 'macOS', 'Safari']],
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', [], ['bot', null, null, 'Googlebot']],
            'curl' => ['curl/8.4.0', [], ['tool', null, null, 'curl']],
            'nothing' => ['', [], ['unknown', null, null, null]],
        ];
    }
}
