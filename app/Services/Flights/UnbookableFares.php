<?php

namespace App\Services\Flights;

use App\Services\Support\Js;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fares the airline shows in search but will not hold a seat in: CreateBooking
 * fails in Zenith's inventory ("StockService ... The offer has changed")
 * however often it is retried. Each such booking class on a flight is left out
 * of search results for a while, so customers are not sent round in circles.
 */
class UnbookableFares
{
    /** How long a refused fare stays hidden, in seconds. */
    public const HIDE_FOR = 1800;

    private const KEY = 'naoero:unbookable-fares';

    /**
     * True when a CreateBooking refusal came from the airline's seat stock
     * rather than from a genuinely changed price.
     *
     * @param  array<string, mixed>|null  $body
     */
    public static function isStockRefusal(?array $body): bool
    {
        $text = (string) ($body['ResponseInfo']['Error']['FullText'] ?? '');

        return $text !== '' && preg_match('/StockService|BlockOrFreeStock|BlockCreatedSegments/', $text) === 1;
    }

    /**
     * "ON091|2026-12-16T14:05:00|J" for each flight and booking class of one
     * itinerary in a SearchFlights or PrepareFlights answer.
     *
     * @return list<string>
     */
    public static function keysFor(array $answer, string $itineraryRef): array
    {
        $segments = [];
        foreach (Js::list($answer['Segments'] ?? null) as $s) {
            $segments[(string) ($s['Ref'] ?? '')] = $s;
        }
        $keys = [];
        foreach (Js::list($answer['FareInfo']['Itineraries'] ?? null) as $itin) {
            // PrepareFlights renames the chosen itinerary; it is the only one there.
            if (($itin['Ref'] ?? null) !== $itineraryRef && count(Js::list($answer['FareInfo']['Itineraries'])) > 1) {
                continue;
            }
            foreach (Js::list($itin['AirOriginDestinations'] ?? null) as $od) {
                foreach (Js::list($od['AirCoupons'] ?? null) as $c) {
                    $segment = $segments[(string) ($c['RefSegment'] ?? '')] ?? null;
                    $key = $segment ? self::key($segment, (string) ($c['BookingClassCode'] ?? '')) : null;
                    if ($key !== null) {
                        $keys[] = $key;
                    }
                }
            }
        }

        return array_values(array_unique($keys));
    }

    public static function key(array $segment, string $bookingClass): ?string
    {
        $number = trim(($segment['AirlineDesignator'] ?? $segment['FlightInfo']['OperatingAirlineDesignator'] ?? '').($segment['FlightInfo']['FlightNumber'] ?? ''));
        $departure = (string) ($segment['FlightInfo']['DepartureDate'] ?? '');

        return $number !== '' && $departure !== '' && $bookingClass !== '' ? "{$number}|{$departure}|{$bookingClass}" : null;
    }

    /** @param list<string> $keys */
    public static function remember(array $keys): void
    {
        if (! $keys) {
            return;
        }
        try {
            $now = time();
            $all = array_filter(self::store()->get(self::KEY, []), fn ($until) => $until > $now);
            foreach ($keys as $key) {
                $all[$key] = $now + self::HIDE_FOR;
            }
            self::store()->put(self::KEY, $all, self::HIDE_FOR);
        } catch (Throwable) {
            // Hiding the fare is a courtesy; the refusal itself is still reported.
        }
    }

    /** @return array<string, true> the fares hidden right now */
    public static function current(): array
    {
        try {
            $now = time();

            return array_map(fn () => true, array_filter(self::store()->get(self::KEY, []), fn ($until) => $until > $now));
        } catch (Throwable) {
            return [];
        }
    }

    public static function forget(): void
    {
        self::store()->forget(self::KEY);
    }

    private static function store(): Repository
    {
        return Cache::store(config('naoero.cache_store'));
    }
}
