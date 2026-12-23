<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * The app's "Continue as guest": booking and paying without an account,
 * with a guest token instead of a sign-in.
 */
class GuestCheckoutApiTest extends AppApiTestCase
{
    private const ADULT = 'Traveler_Type_1_Index_0';

    private const CHILD = 'Traveler_Type_2_Index_1';

    private const INFANT = 'Traveler_Type_3_Index_2';

    /** The first passenger's surname in the CreateBooking fixture. */
    private const SURNAME = 'TESTNYWXTS';

    private function startGuest(): string
    {
        return $this->api('POST', 'guest/checkouts', headers: ['X-Client-Platform' => 'app'])->assertCreated()->json('guestToken');
    }

    private function guest(string $method, string $uri, array $data, ?string $token): TestResponse
    {
        return $this->api($method, "guest/checkout/{$uri}", $data, headers: $token === null ? [] : ['X-Guest-Token' => $token]);
    }

    private function passengers(): array
    {
        $doc = ['docType' => 'PP', 'docNumber' => 'PA1234567', 'nationality' => 'AU', 'docIssueCountry' => 'AU', 'docExpiry' => '2031-01-01'];

        return [
            ['ref' => self::ADULT, 'values' => ['title' => 'MR', 'firstName' => 'John', 'lastName' => 'Citizen', 'dateOfBirth' => '1985-03-14', 'email' => 'john@example.com', 'mobilePhone' => '+61 400 000 001', ...$doc]],
            ['ref' => self::CHILD, 'values' => ['firstName' => 'Amy', 'lastName' => 'Citizen', 'gender' => 'F', 'dateOfBirth' => '2018-05-05', ...$doc, 'docNumber' => 'PB1234567']],
            ['ref' => self::INFANT, 'values' => ['firstName' => 'Ben', 'lastName' => 'Citizen', 'gender' => 'M', 'dateOfBirth' => '2026-01-10', ...$doc, 'docNumber' => 'PC1234567']],
        ];
    }

    private function book(string $token): TestResponse
    {
        $prepared = $this->guest('POST', 'bookings/prepare', ['offerRef' => 'OFFER-1', 'itineraryRef' => 'IT_0'], $token)->assertOk();

        return $this->guest('POST', 'bookings', [
            'draftId' => $prepared->json('draftId'), 'passengers' => $this->passengers(), 'saveTravellers' => [self::ADULT],
        ], $token);
    }

    public function test_a_guest_books_and_pays_without_an_account(): void
    {
        $token = $this->startGuest();
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseMissing('guest_checkouts', ['token_hash' => $token]);
        $this->assertDatabaseHas('guest_checkouts', ['token_hash' => hash('sha256', $token), 'platform' => 'app']);

        // Nothing to prefill: a guest has no profile or saved passengers.
        $prepared = $this->guest('POST', 'bookings/prepare', ['offerRef' => 'OFFER-1', 'itineraryRef' => 'IT_0'], $token)->assertOk();
        $this->assertSame([], $prepared->json('savedTravellers'));
        $this->assertEmpty(array_filter($prepared->json('prefill') ?? []));

        $created = $this->guest('POST', 'bookings', [
            'draftId' => $prepared->json('draftId'), 'passengers' => $this->passengers(), 'saveTravellers' => [self::ADULT],
        ], $token)->assertCreated();
        $created->assertJsonPath('booking.pnr', '003PUX')->assertJsonPath('booking.status', 'pending_payment')
            ->assertJsonPath('booking.source', 'guest')->assertJsonPath('booking.sourceLabel', 'Booked as a guest');

        // Not tied to any airline account; later calls are verified by the passenger's surname.
        $this->assertArrayNotHasKey('RefCustomer', $this->zenith->calls('CreateBooking')[0]);
        $this->assertDatabaseHas('bookings', ['pnr' => '003PUX', 'source' => 'guest', 'verify_surname' => self::SURNAME, 'customer_email' => 'john@example.com']);
        $this->assertDatabaseHas('guest_checkouts', ['email' => 'john@example.com', 'phone' => '+61 400 000 001']);
        $this->assertDatabaseHas('customers', ['status' => 'guest', 'first_name' => 'John', 'last_name' => 'Citizen', 'email' => null]);
        $this->assertSame(0, DB::table('saved_travellers')->count());

        $this->guest('GET', 'bookings/003pux', [], $token)->assertOk()->assertJsonPath('booking.pnr', '003PUX');
        $this->assertSame(['PassengerName' => self::SURNAME], end($this->zenith->calls)[1]['Verification']);

        $this->guest('GET', 'bookings/003PUX/payment-options', [], $token)->assertOk();
        $payment = $this->guest('POST', 'bookings/003PUX/payments', [], $token)->assertCreated();
        $this->assertSame(['PassengerName' => self::SURNAME], $this->zenith->calls('CreateTicket')[0]['Verification']);
        $this->assertStringStartsWith('https://payment-return.naoero.invalid/', $payment->json('returnUrlPrefix'));

        $paid = FakeZenith::fixture('CreateBooking')['Booking'];
        $paid['TicketInfo']['ETTickets'] = [['DocumentNumber' => '9512100000001', 'RefPassenger' => '237560']];
        $paid['MiscInfo']['ContainsIssuableTickets'] = false;
        $this->zenith->booking = $paid;
        $this->guest('POST', "bookings/003PUX/payments/{$payment->json('paymentId')}", ['outcome' => 'accept'], $token)
            ->assertOk()->assertJsonPath('booking.status', 'ticketed')->assertJsonPath('booking.tickets.0.number', '9512100000001');

        $this->guest('POST', 'bookings/003PUX/confirmation', [], $token)->assertOk()->assertJsonPath('ok', true);
        $this->guest('GET', 'bookings/003PUX/flight-status', [], $token)->assertOk();
    }

    public function test_the_guest_token_is_required_and_only_reaches_its_own_booking(): void
    {
        $this->guest('POST', 'bookings/prepare', ['offerRef' => 'OFFER-1', 'itineraryRef' => 'IT_0'], null)
            ->assertUnauthorized()->assertJsonPath('error.code', 'guest_session_expired');
        $this->guest('GET', 'bookings/003PUX', [], str_repeat('x', 64))->assertUnauthorized()->assertJsonPath('error.code', 'guest_session_expired');

        $first = $this->startGuest();
        $this->book($first)->assertCreated();

        // Another guest, or the same token used as a sign-in, gets nowhere.
        $other = $this->startGuest();
        $this->guest('GET', 'bookings/003PUX', [], $other)->assertNotFound();
        $this->guest('POST', 'bookings/003PUX/payments', [], $other)->assertNotFound();
        $this->api('GET', 'bookings', token: $first)->assertUnauthorized();
        $this->api('GET', 'me', token: $first)->assertUnauthorized();

        // A guest account can't be signed into with its made-up login.
        $login = (string) DB::table('customers')->where('status', 'guest')->value('zenith_login');
        $this->assertGreaterThanOrEqual(400, $this->api('POST', 'auth/login', ['login' => $login, 'password' => 'anything', 'deviceLabel' => 'x'])->status());
        $this->assertSame(0, DB::table('refresh_tokens')->count());

        // After 30 days the token stops working.
        $this->travel(31)->days();
        $this->guest('GET', 'bookings/003PUX', [], $first)->assertUnauthorized()->assertJsonPath('error.code', 'guest_session_expired');
    }

    public function test_a_signed_in_customer_keeps_a_guest_booking_with_its_reference_and_surname(): void
    {
        $guestToken = $this->startGuest();
        $this->book($guestToken)->assertCreated();

        $token = $this->signUp()['accessToken'];
        $this->api('POST', 'bookings/find', ['pnr' => '003PUX', 'lastName' => 'testnywxts'], $token)
            ->assertCreated()->assertJsonPath('booking.pnr', '003PUX')->assertJsonPath('booking.source', 'guest');

        $owner = DB::table('customers')->where('status', 'active')->value('id');
        $this->assertDatabaseHas('bookings', ['pnr' => '003PUX', 'customer_id' => $owner]);
        $this->assertDatabaseHas('guest_checkouts', ['claimed_by' => $owner]);
        $this->assertSame(['003PUX'], array_column($this->api('GET', 'bookings', token: $token)->json('bookings'), 'pnr'));
        // The guest token no longer reaches it.
        $this->guest('GET', 'bookings/003PUX', [], $guestToken)->assertNotFound();
    }

    public function test_guest_checkouts_are_limited_per_network(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->startGuest();
        }
        $this->api('POST', 'guest/checkouts')->assertStatus(429)->assertJsonPath('error.code', 'too_many_attempts');
    }

    public function test_the_app_token_is_required_when_set(): void
    {
        config(['naoero.app_access_token' => 'app-secret']);
        $this->api('POST', 'guest/checkouts')->assertUnauthorized();
        $this->api('POST', 'guest/checkouts', headers: ['X-App-Token' => 'app-secret'])->assertCreated();
    }
}
