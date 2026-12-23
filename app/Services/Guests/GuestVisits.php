<?php

namespace App\Services\Guests;

use App\Services\Support\Js;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Guest visits: nginx writes one JSON line per hit on /return-main to
 * storage/guest-visits/return-main.log, so a hit is kept even while the
 * backend or the database is down. This reads the new lines into
 * guest_visits. A line is stored once (nginx's request id) and the read
 * position moves in the same transaction, so nothing is lost or doubled.
 */
final class GuestVisits
{
    public const KINDS = [
        'page' => 'Page opened', 'redirect' => 'Redirect', 'data' => 'Site prefetch', 'head' => 'HEAD check',
        'error' => 'Error', 'other' => 'Other', 'unreadable' => 'Unreadable',
    ];

    public const DEVICES = ['mobile', 'tablet', 'desktop', 'tv', 'bot', 'tool', 'unknown'];

    /** This many different references from one IP in a day looks like guessing. */
    public const GUESSING = 5;

    private const BATCH = 500;

    private const IMPORTED_AT = 'guest-visits-imported-at';

    public function __construct(private readonly IpLocations $locations) {}

    /** Reads what is new in the log files. Returns how many hits were added. */
    public function import(): int
    {
        $lock = Cache::lock('guest-visits-import', 300);
        if (! $lock->get()) {
            return 0;
        }
        try {
            $added = 0;
            foreach ($this->files() as $file) {
                $added += $this->importFile($file);
            }
            Cache::forever(self::IMPORTED_AT, now()->toIso8601String());
            $this->locations->locateMissing();

            return $added;
        } finally {
            $lock->release();
        }
    }

    /** @return array{file: bool, waiting: int, imported_at: ?string} whether the recording works */
    public function health(): array
    {
        $waiting = 0;
        foreach ($this->files() as $file) {
            if (($key = $this->fileKey($file)) !== null) {
                $waiting += max(0, (int) filesize($file) - (int) DB::table('guest_visit_files')->where('file_key', $key)->value('position'));
            }
        }

        return ['file' => is_readable($this->directory().'/return-main.log'), 'waiting' => $waiting, 'imported_at' => Cache::get(self::IMPORTED_AT)];
    }

    /** Hits before this recording began, from nginx's ordinary access log (combined format). */
    public function importAccessLog(string $file, ?CarbonImmutable $before = null): int
    {
        $handle = @fopen($file, 'rb') ?: throw new RuntimeException("Cannot read {$file}");
        $seen = [];
        $added = 0;
        while (($line = fgets($handle)) !== false) {
            $line = self::clean(rtrim($line, "\r\n"));
            if (! preg_match('/^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+) ([^"]*)" (\d{3}) (\d+) "(.*?)" "(.*)"$/', $line, $m)
                || ! preg_match('#^/+return-main(?:[/?.]|$)#i', $m[4])) {
                continue;
            }
            $at = CarbonImmutable::createFromFormat('d/M/Y:H:i:s O', $m[2]);
            if ($before !== null && $at->gte($before)) {
                continue;
            }
            $seen[$line] = ($seen[$line] ?? 0) + 1;
            $dash = fn (string $v) => $v === '-' ? '' : $v;
            $added += $this->store(hash('sha256', "access_log|{$line}|{$seen[$line]}"), [
                'time' => $at->toIso8601String(), 'ip' => $m[1], 'method' => $m[3], 'uri' => $m[4], 'protocol' => $m[5],
                'status' => $m[6], 'bytes' => $m[7], 'referer' => $dash($m[8]), 'user_agent' => $dash($m[9]),
            ], $line, 'access_log');
        }
        fclose($handle);

        return $added;
    }

    private function directory(): string
    {
        return (string) config('naoero.guest_visits.directory');
    }

    /** @return list<string> the log and its rotated parts not compressed yet, oldest first */
    private function files(): array
    {
        $files = array_filter(glob($this->directory().'/return-main.log*') ?: [], fn (string $f) => ! str_ends_with($f, '.gz') && is_readable($f));
        usort($files, fn (string $a, string $b) => strnatcmp($b, $a));

        return $files;
    }

    private function fileKey(string $file): ?string
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }
        $first = fgets($handle);
        fclose($handle);

        return $first !== false && str_ends_with($first, "\n") ? hash('sha256', $first) : null;
    }

    private function importFile(string $file): int
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return 0;
        }
        try {
            $first = fgets($handle);
            if ($first === false || ! str_ends_with($first, "\n")) {
                return 0; // empty, or its first line is still being written
            }
            $key = hash('sha256', $first);
            $position = (int) DB::table('guest_visit_files')->where('file_key', $key)->value('position');
            fseek($handle, $position);
            $added = 0;
            do {
                $lines = [];
                while (count($lines) < self::BATCH && ($line = fgets($handle)) !== false && str_ends_with($line, "\n")) {
                    $lines[] = $line;
                    $position += strlen($line);
                }
                if ($lines === []) {
                    break;
                }
                $added += DB::transaction(function () use ($lines, $key, $file, $position): int {
                    $stored = 0;
                    foreach ($lines as $line) {
                        $stored += $this->storeLine($line);
                    }
                    DB::table('guest_visit_files')->updateOrInsert(
                        ['file_key' => $key],
                        ['name' => basename($file), 'position' => $position, 'updated_at' => Js::dbTime()],
                    );

                    return $stored;
                });
            } while (count($lines) === self::BATCH);

            return $added;
        } finally {
            fclose($handle);
        }
    }

    private function storeLine(string $line): int
    {
        $line = self::clean(rtrim($line, "\r\n"));
        if (trim($line) === '') {
            return 0;
        }
        $entry = json_decode($line, true);
        if (is_array($entry) && is_string($entry['id'] ?? null) && $entry['id'] !== '') {
            return $this->store($entry['id'], self::cleanAll($entry), $line, 'live');
        }

        return $this->storeUnreadable(hash('sha256', $line), $line, 'live');
    }

    /** @param  array<string, mixed>  $entry */
    private function store(string $key, array $entry, string $raw, string $source): int
    {
        try {
            // A savepoint: one bad record never blocks the rest.
            return DB::transaction(fn () => DB::table('guest_visits')->insertOrIgnore($this->row($key, $entry, $raw, $source)));
        } catch (Throwable $e) {
            // If the database went away this throws too, and the line is read again next time.
            DB::select('select 1');
            Log::warning('guest visit stored unparsed: '.$e->getMessage());

            return $this->storeUnreadable($key, $raw, $source);
        }
    }

    private function storeUnreadable(string $key, string $raw, string $source): int
    {
        return DB::table('guest_visits')->insertOrIgnore([
            'visit_key' => mb_substr($key, 0, 64), 'source' => $source, 'visited_at' => Js::dbTime(), 'kind' => 'unreadable',
            'params' => '{}', 'url' => '', 'device_type' => 'unknown', 'visitor_key' => '', 'details' => '{}', 'raw' => $raw, 'imported_at' => Js::dbTime(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function row(string $key, array $entry, string $raw, string $source): array
    {
        $text = fn (string $k, int $max = 4000): ?string => is_scalar($entry[$k] ?? null) && (string) $entry[$k] !== '' ? mb_substr((string) $entry[$k], 0, $max) : null;
        $number = fn (string $k): ?float => is_numeric($entry[$k] ?? null) ? (float) $entry[$k] : null;
        $uri = $text('uri', 32_000) ?? '';
        parse_str(explode('?', $uri, 2)[1] ?? '', $params);
        $params = self::cleanAll($params);
        $byName = array_change_key_case($params);
        $param = function (array $names, int $max) use ($byName): ?string {
            foreach ($names as $name) {
                if (is_string($byName[$name] ?? null) && trim($byName[$name]) !== '') {
                    return mb_substr(trim($byName[$name]), 0, $max);
                }
            }

            return null;
        };
        $reference = $param(['referencenumber', 'ticketnumber', 'pnr', 'ref'], 120);
        $type = $param(['searchtype'], 60) ?? match (true) {
            isset($byName['ticketnumber']) => 'TicketNumber',
            isset($byName['pnr']) => 'PNR',
            default => null,
        };
        $ip = filter_var($text('ip', 45), FILTER_VALIDATE_IP) ?: null;
        $status = $number('status') === null ? null : (int) $number('status');
        $method = strtoupper($text('method', 20) ?? '');
        $agent = $text('user_agent');
        $device = DeviceInfo::from($agent, [
            'mobile' => $text('ch_mobile') ?? '', 'platform' => $text('ch_platform') ?? '',
            'platform_version' => $text('ch_platform_version') ?? '', 'model' => $text('ch_model') ?? '',
        ]);
        $language = trim(explode(',', explode(';', $text('accept_language') ?? '')[0])[0]);

        return [
            'visit_key' => mb_substr($key, 0, 64),
            'source' => $source,
            'visited_at' => Js::dbTime(CarbonImmutable::parse($text('time') ?? throw new RuntimeException('the line has no time'))),
            'kind' => self::kind($method, $uri, $status),
            'lookup_type' => $type,
            'reference' => $reference,
            'surname' => $param(['travelersurname', 'travellersurname', 'surname', 'lastname'], 120),
            'params' => Js::encode(Js::map($params)),
            'url' => $uri,
            'host' => $text('host', 255),
            'scheme' => $text('scheme', 10),
            'method' => $method ?: null,
            'status' => $status,
            'bytes_sent' => $number('bytes') === null ? null : (int) $number('bytes'),
            'duration_ms' => $number('duration') === null ? null : (int) round($number('duration') * 1000),
            'ip' => $ip,
            'port' => $number('port') === null ? null : (int) $number('port'),
            'forwarded_for' => $text('x_forwarded_for'),
            'user_agent' => $agent,
            'device_type' => $device['type'],
            'device_brand' => $device['brand'],
            'device_model' => $device['model'],
            'os' => $device['os'],
            'os_version' => $device['os_version'],
            'browser' => $device['browser'],
            'browser_version' => $device['browser_version'],
            'language' => mb_substr($language, 0, 40) ?: null,
            'referer' => $text('referer'),
            'protocol' => $text('protocol', 20),
            'tls' => $text('tls', 20),
            'visitor_key' => substr(hash('sha256', $ip.'|'.$agent.'|'.$text('accept_language')), 0, 32),
            'location_id' => $this->locations->id($ip),
            'booking_id' => $reference === null ? null : $this->bookingId($reference),
            'details' => Js::encode(Js::map($entry)),
            'raw' => $raw,
            'imported_at' => Js::dbTime(),
        ];
    }

    private static function kind(string $method, string $uri, ?int $status): string
    {
        $path = explode('?', $uri, 2)[0];

        return match (true) {
            preg_match('#/__next|\.txt$#', $path) === 1 || preg_match('/[?&]_rsc=/', $uri) === 1 => 'data',
            in_array($status, [301, 302, 303, 307, 308], true) => 'redirect',
            $status >= 400 => 'error',
            $method === 'HEAD' => 'head',
            $method === 'GET' && in_array($status, [200, 206, 304], true) => 'page',
            default => 'other',
        };
    }

    /** The booking the reference names, when we hold it. */
    private function bookingId(string $reference): ?string
    {
        $reference = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $reference));
        if ($reference === '') {
            return null;
        }

        return DB::table('bookings')->where('pnr', $reference)
            ->when(preg_match('/^\d{13,14}$/', $reference) === 1, fn ($q) => $q->orWhereJsonContains('ticket_numbers', $reference))
            ->value('id');
    }

    /** Valid UTF-8 without NUL, which PostgreSQL cannot store. */
    private static function clean(string $value): string
    {
        return str_replace("\0", '', mb_scrub($value, 'UTF-8'));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function cleanAll(array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $out[is_string($key) ? self::clean($key) : $key] = match (true) {
                is_array($value) => self::cleanAll($value),
                is_string($value) => self::clean($value),
                default => $value,
            };
        }

        return $out;
    }
}
