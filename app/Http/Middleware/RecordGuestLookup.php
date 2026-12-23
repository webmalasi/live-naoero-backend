<?php

namespace App\Http\Middleware;

use App\Services\Auth\RequestMeta;
use App\Services\Guests\DeviceInfo;
use App\Services\Guests\IpLocations;
use App\Services\Logging\ServerLog;
use App\Services\Support\Js;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Saves every guest booking lookup in guest_lookups, refused ones included:
 * who asked, for what, and what came of it. Never the booking itself. Saved
 * after the answer has gone out.
 */
class RecordGuestLookup
{
    private const SECRET_HEADERS = ['cookie', 'authorization', 'proxy-authorization', 'x-xsrf-token', 'x-csrf-token', 'x-app-token'];

    public function __construct(private readonly ServerLog $log, private readonly IpLocations $locations) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('guest.started', hrtime(true));
        // As sent, before validation trims or replaces it.
        $sent = json_decode(substr((string) $request->getContent(), 0, 65_536), true);
        $request->attributes->set('guest.sent', is_array($sent) ? $sent : []);

        $response = $next($request);
        $request->attributes->set('guest.ms', (int) round((hrtime(true) - $request->attributes->get('guest.started')) / 1e6));

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $this->record($request, $response);
        } catch (Throwable $e) {
            Log::error('guest lookup not recorded: '.$e->getMessage());
        }
    }

    private function record(Request $request, Response $response): void
    {
        $sent = $request->attributes->get('guest.sent', []);
        $text = fn (string $key, int $max): ?string => is_scalar($sent[$key] ?? null) && trim((string) $sent[$key]) !== '' ? mb_substr(self::clean(trim((string) $sent[$key])), 0, $max) : null;
        $header = fn (string $name, int $max): ?string => $request->headers->get($name) === null ? null : mb_substr(self::clean($request->headers->get($name)), 0, $max);
        $ip = filter_var(RequestMeta::clientKey($request), FILTER_VALIDATE_IP) ?: null;
        $client = [];
        foreach (array_slice(is_array($sent['client'] ?? null) ? $sent['client'] : [], 0, 30, true) as $key => $value) {
            if (is_scalar($value)) {
                $client[mb_substr(self::clean((string) $key), 0, 40)] = is_string($value) ? mb_substr(self::clean($value), 0, 500) : $value;
            }
        }
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            if (! in_array($name, self::SECRET_HEADERS, true)) {
                $headers[$name] = mb_substr(self::clean(implode(', ', (array) $values)), 0, 1000);
            }
        }
        ksort($headers);
        $device = DeviceInfo::from($header('User-Agent', 4000), [
            'mobile' => $header('Sec-CH-UA-Mobile', 10) ?? '', 'platform' => $header('Sec-CH-UA-Platform', 40) ?? '',
            'platform_version' => is_string($client['platformVersion'] ?? null) ? $client['platformVersion'] : '', 'model' => is_string($client['model'] ?? null) ? $client['model'] : '',
        ]);
        $code = json_decode((string) $response->getContent(), true)['error']['code'] ?? null;
        // A wrong surname and an unknown reference are told apart only in the reason.
        $outcome = match (true) {
            $response->getStatusCode() === 200 => 'found',
            $code === 'booking_not_found' => 'wrong_or_unknown',
            $code === 'too_many_attempts' => 'limited',
            $code === 'booking_expired' => 'expired',
            $code === 'invalid_request' => 'invalid',
            $code === 'busy' => 'busy',
            $code === 'unavailable' => 'unavailable',
            default => 'error',
        };

        DB::table('guest_lookups')->insert([
            'request_id' => $this->log->requestId ?: null,
            'looked_up_at' => Js::dbTime(),
            'outcome' => $outcome,
            'reason' => $request->attributes->get('guest.reason') === null ? null : mb_substr(self::clean($request->attributes->get('guest.reason')), 0, 120),
            'search_type' => $text('searchType', 20),
            'reference' => $text('referenceNumber', 120),
            'surname' => $text('travelerSurname', 120),
            'pnr' => $request->attributes->get('guest.pnr') === null ? null : mb_substr((string) $request->attributes->get('guest.pnr'), 0, 12),
            'status' => $response->getStatusCode(),
            'duration_ms' => $request->attributes->get('guest.ms', 0),
            'ip' => $ip,
            'location_id' => $this->locations->id($ip),
            'user_agent' => $header('User-Agent', 4000),
            'device_type' => $device['type'],
            'device_brand' => $device['brand'],
            'device_model' => $device['model'],
            'os' => $device['os'],
            'os_version' => $device['os_version'],
            'browser' => $device['browser'],
            'browser_version' => $device['browser_version'],
            'language' => mb_substr(trim(explode(',', explode(';', $header('Accept-Language', 200) ?? '')[0])[0]), 0, 40) ?: null,
            'origin' => $header('Origin', 500),
            'referer' => $header('Referer', 4000),
            'client' => Js::encode(Js::map($client)),
            'headers' => Js::encode(Js::map($headers)),
        ]);
    }

    /** Valid UTF-8 without NUL, which PostgreSQL cannot store. */
    private static function clean(string $value): string
    {
        return str_replace("\0", '', mb_scrub($value, 'UTF-8'));
    }
}
