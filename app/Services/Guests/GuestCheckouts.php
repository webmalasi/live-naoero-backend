<?php

namespace App\Services\Guests;

use App\Exceptions\ApiException;
use App\Services\Auth\RequestMeta;
use App\Services\Auth\ZenithCustomers;
use App\Services\Logging\ServerLog;
use App\Services\Support\Js;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Booking without an account: the app's "Continue as guest".
 *
 * A guest checkout is a customers row with status "guest" plus a random
 * token the app sends in X-Guest-Token. The booking and payment code then
 * runs unchanged with that row as the customer. A guest row can't sign in
 * (it has no Zenith login), is refused on every account route (they need
 * status "active"), and only reaches its own bookings.
 */
class GuestCheckouts
{
    public const STATUS = 'guest';

    /** Long enough to pay before the airline's time limit and come back to the booking. */
    public const DAYS = 30;

    /** New guest checkouts per network, per hour. */
    private const STARTS_PER_NETWORK = 30;

    public function __construct(
        private readonly ZenithCustomers $zenith,
        private readonly ServerLog $log,
    ) {}

    public static function isGuest(object $customer): bool
    {
        return ($customer->status ?? null) === self::STATUS;
    }

    /**
     * A new guest checkout.
     *
     * @return array{guestToken: string, expiresAt: string}
     */
    public function start(RequestMeta $meta, ?string $platform): array
    {
        $key = 'guest-checkout:'.GuestBookings::network((string) ($meta->ip ?? 'local'));
        if (RateLimiter::tooManyAttempts($key, self::STARTS_PER_NETWORK)) {
            throw ApiException::tooManyAttempts(max(1, RateLimiter::availableIn($key)));
        }
        RateLimiter::hit($key, 3600);

        $environment = $this->zenith->environment();
        $token = Str::random(64);
        $now = CarbonImmutable::now();
        $expiresAt = $now->addDays(self::DAYS);
        $customerId = (string) Str::uuid();

        DB::transaction(function () use ($environment, $token, $now, $expiresAt, $customerId, $meta, $platform) {
            DB::table('customers')->insert([
                'id' => $customerId,
                'zenith_environment' => $environment,
                // Never a real Zenith reference or login: nothing can match or sign in with them.
                'zenith_customer_ref' => "guest:{$customerId}",
                'zenith_login' => "guest:{$customerId}",
                'status' => self::STATUS,
                'created_at' => Js::dbTime($now),
                'updated_at' => Js::dbTime($now),
            ]);
            DB::table('guest_checkouts')->insert([
                'id' => (string) Str::uuid(),
                'customer_id' => $customerId,
                'token_hash' => hash('sha256', $token),
                'ip' => $meta->ip,
                'user_agent' => $meta->userAgent,
                'platform' => $platform !== null ? mb_substr($platform, 0, 20) : null,
                'expires_at' => Js::dbTime($expiresAt),
                'created_at' => Js::dbTime($now),
            ]);
        });
        $this->log->setCustomer($customerId);
        $this->log->info('booking', 'guest checkout started', ['platform' => $platform]);

        return ['guestToken' => $token, 'expiresAt' => Js::iso($expiresAt)];
    }

    /**
     * The guest customer for a token, or an error the app understands
     * (guest_session_expired: start a new guest checkout).
     *
     * @return object{id: string, zenith_environment: string, zenith_customer_ref: string, zenith_login: string, email: ?string, status: string}
     */
    public function resolve(?string $token): object
    {
        $token = trim((string) $token);
        if ($token === '' || strlen($token) > 200) {
            throw new ApiException(401, 'guest_session_expired', 'Your guest session has ended. Please start again.');
        }
        $row = DB::table('guest_checkouts as g')->join('customers as c', 'c.id', '=', 'g.customer_id')
            ->where('g.token_hash', hash('sha256', $token))
            ->first(['g.id as checkout_id', 'g.expires_at', 'g.last_used_at', 'c.id', 'c.zenith_environment', 'c.zenith_customer_ref', 'c.zenith_login', 'c.email', 'c.status']);
        if (! $row || $row->status !== self::STATUS || CarbonImmutable::parse($row->expires_at)->isPast()) {
            throw new ApiException(401, 'guest_session_expired', 'Your guest session has ended. Please start again.');
        }
        // At most once a minute: it is only for the admin's eyes.
        if (! $row->last_used_at || CarbonImmutable::parse($row->last_used_at)->lessThan(CarbonImmutable::now()->subMinute())) {
            DB::table('guest_checkouts')->where('id', $row->checkout_id)->update(['last_used_at' => Js::dbTime()]);
        }
        $this->log->setCustomer($row->id);

        return (object) [
            'id' => $row->id,
            'zenith_environment' => $row->zenith_environment,
            'zenith_customer_ref' => $row->zenith_customer_ref,
            'zenith_login' => $row->zenith_login,
            'email' => $row->email,
            'status' => $row->status,
        ];
    }

    /**
     * After the airline accepted the booking: the guest's name (for the
     * admin pages) and the booking's contact email and phone.
     *
     * @param  array{passengers: list<array{ref: string, values: array}>, booking?: array|null}  $input
     */
    public function remember(object $customer, array $input): void
    {
        $lead = $input['passengers'][0]['values'] ?? [];
        $email = null;
        $phone = null;
        foreach ([$input['booking'] ?? [], ...array_column($input['passengers'], 'values')] as $values) {
            $email ??= self::text($values['email'] ?? null);
            $phone ??= self::text($values['mobilePhone'] ?? $values['homePhone'] ?? null);
        }
        DB::table('customers')->where('id', $customer->id)->update([
            'first_name' => self::text($lead['firstName'] ?? null),
            'last_name' => self::text($lead['lastName'] ?? null),
            'updated_at' => Js::dbTime(),
        ]);
        DB::table('guest_checkouts')->where('customer_id', $customer->id)->update(['email' => $email, 'phone' => $phone]);
    }

    /** The guest's contact email, for the booking's readable columns. */
    public function email(string $customerId): ?string
    {
        return DB::table('guest_checkouts')->where('customer_id', $customerId)->value('email');
    }

    /**
     * A signed-in customer added a guest booking with its reference and a
     * passenger's surname: it moves to their account.
     */
    public function claim(string $bookingId, string $guestCustomerId, object $customer): void
    {
        DB::transaction(function () use ($bookingId, $guestCustomerId, $customer) {
            DB::table('bookings')->where('id', $bookingId)->where('customer_id', $guestCustomerId)
                ->update(['customer_id' => $customer->id, 'hidden_at' => null, 'updated_at' => Js::dbTime()]);
            DB::table('guest_checkouts')->where('customer_id', $guestCustomerId)->whereNull('claimed_at')
                ->update(['claimed_by' => $customer->id, 'claimed_at' => Js::dbTime()]);
        });
        $this->log->info('booking', 'guest booking moved to an account', ['booking' => $bookingId]);
    }

    private static function text(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, 200) : null;
    }
}
