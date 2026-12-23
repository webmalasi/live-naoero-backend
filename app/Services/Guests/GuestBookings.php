<?php

namespace App\Services\Guests;

use App\Exceptions\ApiException;
use App\Services\Booking\BookingFinder;
use App\Services\Support\Js;
use App\Services\Zenith\ZenithBusinessException;
use App\Services\Zenith\ZenithClient;
use App\Services\Zenith\ZenithUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * A guest's booking by ticket number or PNR and a passenger's surname,
 * without signing in (Zenith LoadBooking). Reads only; nothing is saved.
 *
 * The surname is the only proof, so it is checked by Zenith and again here,
 * wrong tries are limited per reference and per network, and a wrong
 * surname and an unknown reference get the same answer.
 */
class GuestBookings
{
    private const WINDOW = 900;

    /** Wrong tries per window: for one ticket or PNR, and from one network. */
    public const WRONG_PER_REFERENCE = 5;

    public const WRONG_PER_NETWORK = 20;

    /** All calls from one network per window, right or wrong. */
    public const CALLS_PER_NETWORK = 120;

    /** Why the last lookup ended as it did: for the log, never for the guest. */
    public ?string $reason = null;

    public function __construct(private readonly ZenithClient $zenith) {}

    /** @return array<string, mixed> Zenith's Booking, complete */
    public function find(string $type, string $reference, string $surname, string $ip): array
    {
        $network = self::network($ip);
        $keys = ['calls' => "guest-find:calls:{$network}", 'network' => "guest-find:wrong:{$network}", 'reference' => 'guest-find:ref:'.sha1("{$type}|{$reference}")];
        if (RateLimiter::increment($keys['calls'], self::WINDOW) > self::CALLS_PER_NETWORK) {
            $this->limited('calls per network', $keys['calls']);
        }
        // Counted before asking Zenith, so parallel tries can't slip past; given back unless wrong.
        $wrong = [
            'reference' => RateLimiter::increment($keys['reference'], self::WINDOW) > self::WRONG_PER_REFERENCE,
            'network' => RateLimiter::increment($keys['network'], self::WINDOW) > self::WRONG_PER_NETWORK,
        ];
        $giveBack = fn () => array_map(fn (string $key) => RateLimiter::decrement($key, self::WINDOW), [$keys['reference'], $keys['network']]);
        if ($over = array_search(true, $wrong, true)) {
            $giveBack();
            $this->limited("wrong tries per {$over}", $keys[$over]);
        }

        try {
            $booking = $this->load($type, $reference, $surname);
        } catch (Throwable $e) {
            $giveBack();
            throw $e;
        }
        if ($booking === null) {
            throw new ApiException(404, 'booking_not_found', "We couldn't find a booking with that number and surname. Check both exactly as they appear on your e-ticket or booking confirmation.");
        }
        $giveBack();

        $days = (int) config('naoero.guest_bookings.days_after_travel');
        $last = self::lastTravel($booking);
        if ($days > 0 && $last !== null && $last->addDays($days)->isPast()) {
            $this->reason = 'last flight '.$last->toDateString();

            throw new ApiException(410, 'booking_expired', 'This link is no longer available, as the trip has ended. Please contact Naoero Airlines if you need your booking details.');
        }

        return $booking;
    }

    /** The booking, or null when the reference or the surname is wrong. */
    private function load(string $type, string $reference, string $surname): ?array
    {
        $body = [
            'UniqueID' => ['TypeCode' => $type === 'PNR' ? 'PnrCode' : 'ETTicketNumber', 'ID' => $reference],
            'Verification' => ['PassengerName' => strtoupper(Str::ascii($surname))],
            'IncludeSegmentStops' => true,
        ];
        // Everything Zenith can add. If that fails, the booking itself still matters most.
        $extras = ['IncludeDetails' => true, 'IncludeFareRules' => true, 'IncludeSeatMaps' => true, 'IncludeDCSCoupons' => true];
        try {
            try {
                $res = $this->zenith->call('LoadBooking', $body + $extras);
            } catch (ZenithBusinessException $e) {
                if (self::isWrong($e) || self::isBusy($e)) {
                    throw $e;
                }
                $res = $this->zenith->call('LoadBooking', $body);
            } catch (ZenithUnavailableException $e) {
                if (($e->httpStatus ?? 0) < 500) {
                    throw $e;
                }
                $res = $this->zenith->call('LoadBooking', $body);
            }
        } catch (ZenithBusinessException $e) {
            $this->reason = mb_substr("{$e->zenithCode}: {$e->getMessage()}", 0, 120);
            if (self::isBusy($e)) {
                throw new ApiException(429, 'busy', 'The airline system is busy. Please try again in a minute.', 60);
            }

            return null;
        } catch (ZenithUnavailableException $e) {
            $this->reason = mb_substr($e->getMessage(), 0, 120);

            throw new ApiException(503, 'unavailable', 'Bookings are temporarily unavailable. Please try again shortly.');
        }

        $booking = is_array($res['Booking'] ?? null) ? $res['Booking'] : null;
        $pnr = strtoupper((string) ($booking['PnrInformation']['PnrCode'] ?? ''));
        if ($booking === null || $pnr === '' || ($type === 'PNR' && $pnr !== $reference)) {
            $this->reason = 'no booking in the answer';

            return null;
        }
        // Our own check: Zenith also accepts the account holder's name, and some keys check no name at all.
        $wanted = BookingFinder::normalize($surname);
        foreach (Js::list($booking['Passengers'] ?? null) as $p) {
            if ($wanted !== '' && BookingFinder::normalize($p['NameElement']['Surname'] ?? null) === $wanted) {
                return $booking;
            }
        }
        $this->reason = 'surname is not a passenger on the booking';

        return null;
    }

    private function limited(string $reason, string $key): never
    {
        $this->reason = $reason;

        throw ApiException::tooManyAttempts(max(1, RateLimiter::availableIn($key)));
    }

    private static function isWrong(ZenithBusinessException $e): bool
    {
        return preg_match('/wrong|not ?found|not match|not exist|unknown|invalid ?id/i', "{$e->zenithCode} {$e->getMessage()}") === 1;
    }

    private static function isBusy(ZenithBusinessException $e): bool
    {
        return preg_match('/quota/i', $e->zenithCode) === 1;
    }

    /** An IPv6 user holds a whole /64; counting single addresses would count nothing. */
    public static function network(string $ip): string
    {
        $packed = @inet_pton($ip);

        return $packed !== false && strlen($packed) === 16 ? bin2hex(substr($packed, 0, 8)) : $ip;
    }

    private static function lastTravel(array $booking): ?CarbonImmutable
    {
        $dates = [];
        foreach (Js::list($booking['Segments'] ?? null) as $s) {
            $dates[] = $s['FlightInfo']['ArrivalDate'] ?? $s['FlightInfo']['DepartureDate'] ?? null;
        }
        if (array_filter($dates) === []) {
            foreach (Js::list($booking['TicketInfo']['ETTickets'] ?? null) as $t) {
                foreach (Js::list($t['Coupons'] ?? null) as $c) {
                    $dates[] = $c['SegmentSold']['FlightInfo']['ArrivalDate'] ?? $c['SegmentSold']['FlightInfo']['DepartureDate'] ?? null;
                }
            }
        }
        $dates = array_filter($dates, fn ($d) => is_string($d) && preg_match('/^(19|20)\d\d-/', $d));

        return $dates === [] ? null : rescue(fn () => CarbonImmutable::parse(max($dates), 'UTC'), null, false);
    }
}
