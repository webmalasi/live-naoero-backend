<?php

namespace App\Services\Content;

/**
 * A flight schedule's timetable, as the published PDF lays it out:
 *
 * - flights: one row per flight leg (departure day, flight number, from,
 *   departure time, to, arrival time, "+1" when it lands the next day,
 *   arrival day). `markers` are the coloured arrows that tie a flight to the
 *   weekly connections it belongs to; `gap` draws a dividing line above it.
 * - notes: the "NB:" lines under the flights.
 * - connections: the weekly additional connections (marker colour, flight
 *   combination, route, days), each with an optional red note under it.
 * - published: "Accurate at the date of publication" text.
 *
 * clean() keeps only these fields, trimmed, so whatever the editor sends is
 * stored in one known shape.
 */
class FlightTimetable
{
    /** The arrow colours, with the colour the website and the admin panel draw. */
    public const MARKERS = [
        'orange' => '#e0782a',
        'purple' => '#7c3aed',
        'red' => '#dc2626',
        'green' => '#16a34a',
        'blue' => '#2563eb',
    ];

    public const DAYS = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];

    /**
     * @return array{flights: list<array<string, mixed>>, notes: list<string>, connections: list<array<string, mixed>>, published: ?string}
     */
    public static function clean(mixed $input): array
    {
        $input = is_string($input) ? json_decode($input, true) : $input;
        $input = is_array($input) ? $input : [];
        // "->" typed in the admin panel is shown as an arrow.
        $text = fn ($v, int $max = 255) => mb_substr(trim(str_replace('->', '→', strip_tags((string) ($v ?? '')))), 0, $max);
        $markers = fn ($v) => array_values(array_intersect(array_keys(self::MARKERS), array_map('strval', (array) $v)));

        $flights = [];
        foreach ((array) ($input['flights'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $flight = [
                'day' => mb_strtoupper($text($row['day'] ?? '', 20)),
                'flight' => mb_strtoupper($text($row['flight'] ?? '', 20)),
                'markers' => $markers($row['markers'] ?? []),
                'from' => $text($row['from'] ?? '', 60),
                'departs' => $text($row['departs'] ?? '', 10),
                'to' => $text($row['to'] ?? '', 60),
                'arrives' => $text($row['arrives'] ?? '', 10),
                'next_day' => (bool) ($row['next_day'] ?? false),
                'arrival_day' => mb_strtoupper($text($row['arrival_day'] ?? '', 20)),
                'gap' => (bool) ($row['gap'] ?? false),
            ];
            if ($flight['flight'] !== '' || $flight['from'] !== '' || $flight['to'] !== '') {
                $flights[] = $flight;
            }
        }

        $connections = [];
        foreach ((array) ($input['connections'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $connection = [
                'marker' => $markers([$row['marker'] ?? ''])[0] ?? null,
                'flights' => $text($row['flights'] ?? '', 60),
                'route' => $text($row['route'] ?? '', 160),
                'timing' => $text($row['timing'] ?? '', 160),
                'note' => $text($row['note'] ?? '', 500),
            ];
            if ($connection['flights'] !== '' || $connection['route'] !== '' || $connection['note'] !== '') {
                $connections[] = $connection;
            }
        }

        $notes = array_values(array_filter(array_map(fn ($n) => $text($n, 500), (array) ($input['notes'] ?? [])), fn ($n) => $n !== ''));

        return [
            'flights' => $flights,
            'notes' => $notes,
            'connections' => $connections,
            'published' => $text($input['published'] ?? '', 60) ?: null,
        ];
    }

    /** True when there is a timetable to show. */
    public static function filled(?array $timetable): bool
    {
        return ! empty($timetable['flights']) || ! empty($timetable['connections']);
    }
}
