<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Services\Guests\GuestBookings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** A guest sees the whole booking with a ticket number or PNR and a passenger's surname, and nothing without them. */
class GuestBookingApiTest extends AppApiTestCase
{
    private const TICKET = '1232415191663';

    protected function setUp(): void
    {
        parent::setUp();
        $this->zenith->pnrBookings = ['003PVE' => FakeZenith::fixture('LoadBookingTicketed')['Booking']];
    }

    private function find(array $with = [], array $headers = []): TestResponse
    {
        return $this->api('POST', 'guest/bookings/find', [...['searchType' => 'TicketNumber', 'referenceNumber' => self::TICKET, 'travelerSurname' => 'Tester'], ...$with], null, $headers);
    }

    private static function values(TestResponse $response): array
    {
        $out = [];
        foreach ($response->json('sections') as $section) {
            foreach ($section['items'] as $item) {
                foreach ($item['rows'] as $row) {
                    $out[$section['key']][$row['label']] = $row['value'];
                }
            }
        }

        return $out;
    }

    public function test_the_whole_booking_is_returned_without_signing_in(): void
    {
        $response = $this->find()->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $v = self::values($response);
        $this->assertSame('003PVE', $v['booking']['Booking reference']);
        $this->assertSame('Tester', $v['passengers']['Surname']);
        $this->assertSame(self::TICKET, $v['tickets']['Ticket number']);
        $this->assertStringContainsString('INU', $v['flights']['From'].$v['flights']['To']);
        // Nothing personal is taken out: document and contact data are in the answer.
        $raw = FakeZenith::fixture('LoadBookingTicketed')['Booking'];
        $this->assertSame(count($raw['SpecialServices']), count($response->json('zenith.SpecialServices')));
        $this->assertSame($raw['PnrInformation']['RefCustomer'], $response->json('zenith.PnrInformation.RefCustomer'));
        $this->assertStringNotContainsString('test-zenith-key', $response->getContent());
        $this->assertStringStartsWith('https://', (string) $response->json('zenith.MiscInfo.TicketPrintHttpLink'));

        $call = collect($this->zenith->calls('LoadBooking'))->last();
        $this->assertSame(['TypeCode' => 'ETTicketNumber', 'ID' => self::TICKET], $call['UniqueID']);
        $this->assertSame('TESTER', $call['Verification']['PassengerName']);
        $this->assertTrue($call['IncludeSeatMaps'] && $call['IncludeFareRules'] && $call['IncludeDCSCoupons']);
        // Nothing is saved to anyone's account.
        $this->assertSame(0, DB::table('bookings')->count());
    }

    #[DataProvider('spellings')]
    public function test_the_address_is_understood_however_it_is_written(array $with): void
    {
        $this->find($with)->assertOk();
    }

    public static function spellings(): array
    {
        return [
            'dashes' => [['referenceNumber' => ' 123-2415191663 ']],
            'a number' => [['referenceNumber' => 1232415191663]],
            'case and accents' => [['searchType' => 'ticketnumber', 'travelerSurname' => ' tésTER ']],
            'PNR' => [['searchType' => 'PnrCode', 'referenceNumber' => '003pve']],
            'no type, ticket' => [['searchType' => null]],
            'no type, PNR' => [['searchType' => '', 'referenceNumber' => '003PVE']],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_never_reaches_zenith_and_is_logged(array $with): void
    {
        $this->find($with)->assertStatus(400)->assertJsonPath('error.code', 'invalid_request');
        $this->assertSame([], $this->zenith->calls('LoadBooking'));
        $this->assertDatabaseHas('guest_lookups', ['outcome' => 'invalid', 'status' => 400]);
    }

    public static function invalid(): array
    {
        return [
            'no surname' => [['travelerSurname' => '']], 'surname is a list' => [['travelerSurname' => ['Tester']]], 'surname is markup' => [['travelerSurname' => '<b>']],
            'short ticket' => [['referenceNumber' => '12324']], 'letters in a ticket' => [['referenceNumber' => '12324151916AB']], 'no reference' => [['referenceNumber' => null]],
            'other type' => [['searchType' => 'Email']], 'PNR too long' => [['searchType' => 'PNR', 'referenceNumber' => 'ABCDEFGHIJ']],
        ];
    }

    public function test_a_wrong_surname_and_an_unknown_ticket_get_the_same_answer(): void
    {
        // The fake Zenith doesn't check names: our own check refuses.
        $wrong = $this->find(['travelerSurname' => 'Someone'])->assertNotFound();
        $unknown = $this->find(['referenceNumber' => '1239999999999'])->assertNotFound();
        $this->assertSame($wrong->getContent(), $unknown->getContent());
        $reasons = DB::table('guest_lookups')->orderBy('id')->pluck('reason')->all();
        $this->assertSame('surname is not a passenger on the booking', $reasons[0]);
        $this->assertNotSame($reasons[0], $reasons[1]);
    }

    public function test_wrong_tries_are_limited_per_ticket_from_any_network(): void
    {
        for ($i = 1; $i <= GuestBookings::WRONG_PER_REFERENCE; $i++) {
            $this->find(['travelerSurname' => 'Wrong'], ['X-Forwarded-For' => "198.51.100.{$i}"])->assertNotFound();
        }
        $calls = count($this->zenith->calls('LoadBooking'));
        // Even the right surname waits now, so a guess can't be confirmed.
        $this->find([], ['X-Forwarded-For' => '198.51.100.99'])->assertStatus(429)->assertJsonPath('error.code', 'too_many_attempts')->assertHeader('Retry-After');
        $this->assertCount($calls, $this->zenith->calls('LoadBooking'));
        $this->assertDatabaseHas('guest_lookups', ['outcome' => 'limited', 'reason' => 'wrong tries per reference']);
        $this->travel(16)->minutes();
        $this->find()->assertOk();
    }

    public function test_wrong_tries_are_limited_per_network_and_an_ipv6_block_is_one_network(): void
    {
        for ($i = 0; $i < GuestBookings::WRONG_PER_NETWORK; $i++) {
            $this->find(['referenceNumber' => (string) (1230000000000 + $i)], ['X-Forwarded-For' => "2001:db8:1:1::{$i}"])->assertNotFound();
        }
        $this->find([], ['X-Forwarded-For' => '2001:db8:1:1::ffff'])->assertStatus(429);
        $this->find([], ['X-Forwarded-For' => '2001:db8:1:2::1'])->assertOk();
    }

    public function test_right_answers_and_outages_do_not_use_up_tries(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->find()->assertOk();
        }
        $this->zenith->failures['LoadBooking'] = 'down';
        for ($i = 0; $i < 8; $i++) {
            $this->find()->assertStatus(503)->assertJsonPath('error.code', 'unavailable');
        }
        unset($this->zenith->failures['LoadBooking']);
        $this->find()->assertOk();
    }

    public function test_a_failing_extra_still_shows_the_booking_and_errors_never_leak(): void
    {
        $this->zenith->failures['LoadBooking'] = FakeZenith::error('SeatMapFailure', 'at TTI.PublicApi.Secret.cs:line 1');
        $content = $this->find()->assertNotFound()->getContent();
        $this->assertStringNotContainsString('TTI', $content);
        $calls = $this->zenith->calls('LoadBooking');
        $this->assertCount(2, $calls);
        $this->assertArrayNotHasKey('IncludeSeatMaps', $calls[1]);
    }

    public function test_the_link_ends_some_time_after_the_last_flight(): void
    {
        $this->travelTo('2026-12-01'); // last flight 9 Nov
        $this->find()->assertOk();
        $this->travelTo('2026-12-20');
        $this->find()->assertStatus(410)->assertJsonPath('error.code', 'booking_expired');
        config(['naoero.guest_bookings.days_after_travel' => 0]);
        $this->find()->assertOk();
    }

    public function test_a_booking_with_odd_or_missing_parts_is_still_shown(): void
    {
        $b = FakeZenith::fixture('LoadBookingTicketed')['Booking'];
        unset($b['FareInfo'], $b['MiscInfo'], $b['SpecialServices']);
        $b['Segments'][0]['FlightInfo'] = ['DepartureDate' => 'soon'];
        $this->zenith->pnrBookings = ['003PVE' => $b];
        $this->assertSame('003PVE', self::values($this->find()->assertOk())['booking']['Booking reference']);
    }

    public function test_penalties_say_when_they_apply(): void
    {
        $b = FakeZenith::fixture('LoadBookingTicketed')['Booking'];
        $fee = fn (?int $from, ?int $to, bool $noShow = false) => ['FromHours' => $from, 'ToHours' => $to, 'IsNoShowPenalty' => $noShow, 'Amount' => ['TotalAmount' => 55]];
        $b['FareInfo']['FareRules'] = [['VoluntaryChangeCode' => 'WithPenalties', 'VoluntaryRefundCode' => 'Forbidden', 'FareConditionText' => 'No upgrades',
            'Details' => ['ExchangePenalties' => [$fee(0, 10000), $fee(-24, 0), $fee(-10000, -24), $fee(null, null, true), $fee(-48, -24)]]]];
        $this->zenith->pnrBookings = ['003PVE' => $b];
        $rules = self::values($this->find()->assertOk())['fareRules'];
        $this->assertSame(['With penalties', 'Forbidden', 'No upgrades'], [$rules['Changes'], $rules['Refund'], $rules['Conditions']]);
        foreach (['after departure', 'within 24 h before departure', 'more than 24 h before departure', 'no-show', '24 to 48 h before departure'] as $window) {
            $this->assertSame('AUD 55.00', $rules["Change fee ({$window})"] ?? null, $window);
        }
    }

    public function test_seats_contacts_and_documents_are_shown(): void
    {
        $b = FakeZenith::fixture('LoadBookingTicketed')['Booking'];
        $passenger = $b['Passengers'][0]['Ref'];
        array_push($b['SpecialServices'],
            ['Code' => 'SEAT', 'RefPassenger' => $passenger, 'RefSegment' => $b['Segments'][0]['Ref'], 'Text' => '', 'Data' => ['Seat' => ['SeatRow' => 12, 'SeatLetter' => 'A']]],
            ['Code' => 'CTCE', 'RefPassenger' => $passenger, 'Text' => 'anna@example.com', 'Data' => null],
            ['Code' => 'DOCS', 'RefPassenger' => $passenger, 'Text' => '', 'Data' => ['Docs' => ['Documents' => [['DocumentTypeCode' => 'PP', 'DocumentNumber' => 'X123', 'DateOfBirth' => '1990-05-01T00:00:00', 'DocumentExpiryDate' => '2030-01-01T00:00:00']]]]]);
        $this->zenith->pnrBookings = ['003PVE' => $b];
        $json = $this->find()->assertOk()->getContent();
        foreach (['12A', 'anna@example.com', 'X123', '14 Mar 1992', '1 Jan 2030'] as $text) {
            $this->assertStringContainsString($text, $json);
        }
    }

    public function test_every_lookup_is_recorded_without_the_booking_itself(): void
    {
        $agent = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';
        $this->find(['client' => ['screen' => '412x915', 'timeZone' => 'Pacific/Nauru', 'model' => 'Pixel 9', 'nested' => ['x' => 1], "bad\0" => "\0z"]],
            ['X-Forwarded-For' => '203.0.113.9', 'User-Agent' => $agent, 'Cookie' => 'secret=1', 'Authorization' => 'Bearer secret', 'Origin' => 'https://napacificbridge.info'])->assertOk();
        $r = DB::table('guest_lookups')->first();
        $this->assertSame(['found', '003PVE', '203.0.113.9', 'mobile', 'Google', 'Pixel 9', 'Tester', 'https://napacificbridge.info'], [$r->outcome, $r->pnr, $r->ip, $r->device_type, $r->device_brand, $r->device_model, $r->surname, $r->origin]);
        $this->assertSame('Pacific/Nauru', json_decode($r->client, true)['timeZone']);
        $this->assertStringNotContainsString('secret', $r->headers);
        $this->assertNotNull($r->request_id);

        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['status' => 'active']);
        $this->actingAs($admin)->get(route('admin.guest-visits.lookups'))->assertForbidden();
        $admin->givePermissionTo('guests.view');
        $this->actingAs($admin->fresh())->get(route('admin.guest-visits.lookups', ['search' => 'tester', 'outcome' => 'found']))->assertOk()
            ->assertSee(self::TICKET)->assertSee('Pixel 9')->assertSee('412x915')->assertDontSee('No lookups')->assertSee('PNR: 003PVE');

        // The page hit with this ticket shows the PNR the lookup found.
        DB::table('guest_visits')->insert(['visit_key' => 'v1', 'source' => 'live', 'visited_at' => now(), 'kind' => 'page', 'reference' => self::TICKET, 'lookup_type' => 'TicketNumber',
            'params' => '{}', 'url' => '/return-main/', 'device_type' => 'mobile', 'visitor_key' => 'x', 'details' => '{}', 'raw' => '', 'imported_at' => now()]);
        $this->actingAs($admin->fresh())->get(route('admin.guest-visits.index'))->assertOk()->assertSee('Guest Visit Logs')->assertSee('PNR: 003PVE');
    }

    public function test_only_post_is_accepted_and_bad_json_is_refused(): void
    {
        $this->api('GET', 'guest/bookings/find')->assertStatus(405);
        $this->call('POST', '/api/v1/guest/bookings/find', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{bad')->assertStatus(400);
        $this->assertDatabaseHas('guest_lookups', ['outcome' => 'invalid']);
    }
}
