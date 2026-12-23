<?php

namespace App\Services\Guests;

use App\Services\Support\Js;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The nearest city, region and country of an IP address and its internet
 * provider, from databases kept on this server (DB-IP Lite, CC BY 4.0): no
 * guest's address is sent anywhere. Approximate by nature.
 */
final class IpLocations
{
    private const FILES = ['city', 'asn'];

    /** @var array<string, ?MmdbReader> */
    private array $readers = [];

    /** @var array<string, int> */
    private array $known = [];

    /** The row for this address in the current database; null when it can't be looked up. */
    public function id(?string $ip): ?int
    {
        try {
            if ($ip === null || ($city = $this->reader('city')) === null) {
                return null;
            }
            $build = gmdate('Y-m-d', (int) $city->metadata['build_epoch']);

            // A savepoint: a failure here never costs the visit.
            return $this->known["{$ip}|{$build}"] ??= DB::transaction(function () use ($ip, $build): int {
                $find = fn () => DB::table('guest_ip_locations')->where(['ip' => $ip, 'build' => $build])->value('id');
                if ($id = $find()) {
                    return (int) $id;
                }
                DB::table('guest_ip_locations')->insertOrIgnore(['ip' => $ip, 'build' => $build, 'located_at' => Js::dbTime()] + $this->lookup($ip));

                return (int) $find();
            });
        } catch (Throwable $e) {
            Log::warning('guest IP not located: '.$e->getMessage());

            return null;
        }
    }

    /** Locates the addresses of visits stored without a location. */
    public function locateMissing(): int
    {
        $ips = DB::table('guest_visits as v')->whereNull('v.location_id')->whereNotNull('v.ip')
            ->whereNotExists(fn ($q) => $q->from('guest_ip_locations as l')->whereColumn('l.ip', 'v.ip'))
            ->distinct()->limit(1000)->pluck('v.ip');

        return $ips->filter(fn (string $ip) => $this->id($ip) !== null)->count();
    }

    /** Whether visits can be located. */
    public function available(): bool
    {
        return is_readable($this->path('city'));
    }

    /** "Brisbane, Queensland, Australia" from a row with these columns; null when nothing is known. */
    public static function label(object $row): ?string
    {
        $parts = array_unique(array_filter([$row->city ?? null, $row->region ?? null, $row->country ?? null]));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** Downloads this month's databases (or last month's, early in the month). */
    public function update(): string
    {
        File::ensureDirectoryExists($this->directory());
        $done = [];
        foreach (self::FILES as $name) {
            $temp = $this->path($name).'.'.getmypid();
            try {
                $done[] = "{$name} {$this->download($name, $temp)}";
                // Checked before it replaces the one in use.
                $country = (new MmdbReader($temp))->get('8.8.8.8');
                if ($country === null) {
                    throw new RuntimeException("the {$name} database does not know 8.8.8.8");
                }
                rename($temp, $this->path($name));
                chmod($this->path($name), 0644);
            } finally {
                File::delete([$temp, "{$temp}.gz"]);
            }
        }
        $this->readers = [];

        return implode(', ', $done);
    }

    private function download(string $name, string $to): string
    {
        foreach ([now()->startOfMonth(), now()->startOfMonth()->subMonth()] as $month) {
            $response = Http::timeout(600)->sink("{$to}.gz")->get("https://download.db-ip.com/free/dbip-{$name}-lite-{$month->format('Y-m')}.mmdb.gz");
            if (! $response->successful()) {
                continue;
            }
            $in = gzopen("{$to}.gz", 'rb');
            $out = fopen($to, 'wb');
            while (! gzeof($in)) {
                $chunk = gzread($in, 1_048_576);
                if ($chunk === false || fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException("the {$name} database could not be unpacked");
                }
            }
            gzclose($in);
            fclose($out);

            return $month->format('Y-m');
        }
        throw new RuntimeException("the {$name} database could not be downloaded");
    }

    /** @return array<string, mixed> */
    private function lookup(string $ip): array
    {
        $city = $this->reader('city')?->get($ip) ?? [];
        $asn = $this->reader('asn')?->get($ip) ?? [];
        $text = fn (mixed $v, int $max): ?string => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(mb_scrub(trim((string) $v), 'UTF-8'), 0, $max) : null;
        $code = $text($city['country']['iso_code'] ?? null, 2);

        return [
            'city' => $text($city['city']['names']['en'] ?? null, 120),
            'region' => $text($city['subdivisions'][0]['names']['en'] ?? null, 120),
            // ZZ: private or unassigned addresses.
            'country' => $code === 'ZZ' ? null : $text($city['country']['names']['en'] ?? $code, 120),
            'country_code' => $code === 'ZZ' ? null : $code,
            'latitude' => is_numeric($city['location']['latitude'] ?? null) && $code !== 'ZZ' ? round((float) $city['location']['latitude'], 5) : null,
            'longitude' => is_numeric($city['location']['longitude'] ?? null) && $code !== 'ZZ' ? round((float) $city['location']['longitude'], 5) : null,
            'isp' => $text($asn['autonomous_system_organization'] ?? null, 200),
            'asn' => isset($asn['autonomous_system_number']) ? 'AS'.$asn['autonomous_system_number'] : null,
        ];
    }

    private function reader(string $name): ?MmdbReader
    {
        return $this->readers[$name] ??= is_readable($this->path($name)) ? new MmdbReader($this->path($name)) : null;
    }

    private function directory(): string
    {
        return (string) config('naoero.guest_visits.geoip');
    }

    private function path(string $name): string
    {
        return "{$this->directory()}/{$name}.mmdb";
    }
}
