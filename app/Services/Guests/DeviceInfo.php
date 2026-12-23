<?php

namespace App\Services\Guests;

/** What a browser's user agent and client hints say about the device. */
final class DeviceInfo
{
    /** The first that matches wins: browsers built on Chrome or Safari come before them. */
    private const BROWSERS = [
        'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/',
        'Edge' => '/(?:Edg|EdgA|EdgiOS|Edge)\/([\d.]+)/',
        'Opera' => '/(?:OPR|OPT|Opera)\/([\d.]+)/',
        'UC Browser' => '/UCBrowser\/([\d.]+)/',
        'Yandex' => '/YaBrowser\/([\d.]+)/',
        'Vivaldi' => '/Vivaldi\/([\d.]+)/',
        'DuckDuckGo' => '/(?:DuckDuckGo|Ddg)\/([\d.]+)/',
        'MIUI Browser' => '/MiuiBrowser\/([\d.]+)/',
        'Facebook in-app' => '/FBAV\/([\d.]+)/',
        'Instagram in-app' => '/Instagram ([\d.]+)/',
        'WeChat' => '/MicroMessenger\/([\d.]+)/',
        'Google app' => '/GSA\/([\d.]+)/',
        'Firefox' => '/(?:Firefox|FxiOS)\/([\d.]+)/',
        'Chrome' => '/(?:Chrome|CriOS)\/([\d.]+)/',
        'Safari' => '/Version\/([\d.]+).*Safari/',
        'Internet Explorer' => '/(?:MSIE |Trident.*rv:)([\d.]+)/',
        'iOS web view' => '/(?:iPhone|iPad|iPod).*AppleWebKit\/([\d.]+)/',
    ];

    private const BRANDS = [
        'Samsung' => '/^(?:SM-|GT-|SAMSUNG)/i', 'Google' => '/^(?:Pixel|Nexus)/i', 'Xiaomi' => '/^(?:Mi |Redmi|POCO)/i',
        'Huawei' => '/^(?:HUAWEI|ANE-|ELE-|VOG-|LYA-|MAR-)/i', 'OPPO' => '/^(?:OPPO|CPH)/i', 'vivo' => '/^vivo/i',
        'OnePlus' => '/^ONEPLUS/i', 'realme' => '/^RMX/i', 'Motorola' => '/^(?:moto|XT\d)/i', 'Nokia' => '/^Nokia/i',
        'LG' => '/^(?:LG-|LM-)/i', 'Sony' => '/^(?:Sony|SO-|XQ-)/i', 'Lenovo' => '/^Lenovo/i', 'Amazon' => '/^KF[A-Z]{2,}/',
    ];

    /**
     * @param  array<string, string>  $hints  the Sec-CH-UA headers: mobile, platform, platform_version, model
     * @return array{type: string, brand: ?string, model: ?string, os: ?string, os_version: ?string, browser: ?string, browser_version: ?string}
     */
    public static function from(?string $agent, array $hints = []): array
    {
        $ua = trim((string) $agent);
        $out = ['type' => 'unknown', 'brand' => null, 'model' => null, 'os' => null, 'os_version' => null, 'browser' => null, 'browser_version' => null];
        $hint = fn (string $k) => trim($hints[$k] ?? '', " \"\t") ?: null;

        if (preg_match('/([\w.\-]*(?:bot\b|crawler|spider|slurp|facebookexternalhit|bingpreview|monitor|scanner|lighthouse|headless)[\w.\-]*)(?:\/([\w.]+))?/i', $ua, $m)) {
            return ['type' => 'bot', 'browser' => self::cut($m[1], 60), 'browser_version' => self::cut($m[2] ?? null, 40)] + $out;
        }
        if (preg_match('/^(curl|wget|python[\w\-]*|go-http-client|okhttp|java|node(?:-fetch)?|axios|postmanruntime|libwww-perl|ruby|php|guzzlehttp|httpie|insomnia|dart|undici|aiohttp)\b[\/ ]?([\w.]*)/i', $ua, $m)) {
            return ['type' => 'tool', 'browser' => self::cut($m[1], 60), 'browser_version' => self::cut($m[2], 40)] + $out;
        }

        [$out['os'], $out['os_version']] = match (true) {
            preg_match('/Windows NT ([\d.]+)/', $ua, $m) === 1 => ['Windows', ['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7'][$m[1]] ?? $m[1]],
            preg_match('/(?:iPhone|iPad|iPod).*? OS ([\d_]+)/', $ua, $m) === 1 => [str_contains($ua, 'iPad') ? 'iPadOS' : 'iOS', strtr($m[1], '_', '.')],
            preg_match('/Android ?([\d.]*)/', $ua, $m) === 1 => ['Android', $m[1]],
            preg_match('/CrOS \S+ ([\d.]+)/', $ua, $m) === 1 => ['ChromeOS', $m[1]],
            preg_match('/Mac OS X ([\d_.]+)/', $ua, $m) === 1 => ['macOS', strtr($m[1], '_', '.')],
            str_contains($ua, 'Linux') => ['Linux', null],
            default => [null, null],
        };
        foreach (self::BROWSERS as $name => $pattern) {
            if (preg_match($pattern, $ua, $m)) {
                [$out['browser'], $out['browser_version']] = [$name, $m[1]];
                break;
            }
        }
        if (preg_match('/(iPhone|iPad|iPod)/', $ua, $m)) {
            [$out['brand'], $out['model']] = ['Apple', $m[1]];
        } elseif ($out['os'] === 'macOS') {
            [$out['brand'], $out['model']] = ['Apple', 'Mac'];
        } elseif (preg_match('/Android[^;)]*; (?:[a-z]{2}[-_][A-Za-z]{2}; )?([^;)]+?)(?: Build\/[^;)]*)?(?:; wv)?\)/', $ua, $m)
            && ! in_array($m[1], ['K', 'Mobile', 'Tablet'], true) && ! str_starts_with($m[1], 'rv:')) {
            $out['model'] = $m[1];
        }
        // Client hints are exact where the user agent is frozen ("Android 10; K").
        $out['model'] = $hint('model') ?? $out['model'];
        $out['os'] = $hint('platform') ?? $out['os'];
        $out['os_version'] = $hint('platform_version') ?? $out['os_version'];
        if ($out['brand'] === null && $out['model'] !== null) {
            foreach (self::BRANDS as $brand => $pattern) {
                if (preg_match($pattern, $out['model'])) {
                    $out['brand'] = $brand;
                    break;
                }
            }
        }
        $out['type'] = match (true) {
            $ua === '' => 'unknown',
            preg_match('/SmartTV|SMART-TV|AppleTV|GoogleTV|BRAVIA|Tizen.*TV|Web0S/i', $ua) === 1 => 'tv',
            preg_match('/iPad|Tablet|Silk|KF[A-Z]{2,}/', $ua) === 1 || ($out['os'] === 'Android' && ! str_contains($ua, 'Mobile')) => 'tablet',
            ($hints['mobile'] ?? '') === '?1' || preg_match('/Mobi|iPhone|iPod/', $ua) === 1 => 'mobile',
            in_array($out['os'], ['Windows', 'macOS', 'Linux', 'ChromeOS', 'Chrome OS', 'Chromium OS'], true) => 'desktop',
            default => 'unknown',
        };
        foreach (['brand' => 60, 'model' => 120, 'os' => 40, 'os_version' => 40, 'browser' => 60, 'browser_version' => 40] as $key => $max) {
            $out[$key] = self::cut($out[$key], $max);
        }

        return $out;
    }

    private static function cut(?string $value, int $max): ?string
    {
        return $value === null || $value === '' ? null : mb_substr($value, 0, $max);
    }
}
