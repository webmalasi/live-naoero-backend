<?php

namespace App\Services\Content;

/**
 * Our own addresses in saved content (links, images and files in posts,
 * pages, FAQs, destinations...) as this server's addresses: any backend host
 * we have used becomes APP_URL and any website host becomes WEBSITE_URL. The
 * data can then carry the live address and still work on a test server (and
 * the other way round), with nothing depending on another server.
 */
class OwnAddresses
{
    /** @var array{0: string, 1: array<string, string>}|null */
    private ?array $compiled = null;

    /** The text with our other addresses replaced; plain and JSON-escaped (https:\/\/) forms. */
    public function localise(string $text): string
    {
        [$pattern, $targets] = $this->compiled ??= $this->compile();
        if ($pattern === '' || $text === '') {
            return $text;
        }

        return preg_replace_callback($pattern, function (array $m) use ($targets): string {
            $base = $targets[strtolower($m['host'])];

            return $m['slash'] === '\\/' ? str_replace('/', '\\/', $base) : $base;
        }, $text) ?? $text;
    }

    /**
     * One pattern for every address to replace, and where each host goes.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function compile(): array
    {
        $groups = [
            [config('naoero.own_hosts.backend', []), (string) config('app.url')],
            [config('naoero.own_hosts.website', []), (string) config('app.website_url')],
        ];

        $targets = [];
        foreach ($groups as [$hosts, $url]) {
            $base = $this->base($url);
            if ($base === null) {
                continue;
            }
            $current = strtolower((string) parse_url($base, PHP_URL_HOST));
            foreach ($hosts as $host) {
                $host = strtolower(trim((string) $host));
                if ($host !== '' && $host !== $current && ! isset($targets[$host])) {
                    $targets[$host] = $base;
                }
            }
        }
        if ($targets === []) {
            return ['', []];
        }

        $hosts = array_keys($targets);
        usort($hosts, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $alternatives = implode('|', array_map(fn (string $h) => preg_quote($h, '~'), $hosts));

        // http(s)://host[:port], not followed by more host name (so ".info.example.com" stays).
        return ['~\bhttps?:(?<slash>\\\\?/)\\\\?/(?<host>'.$alternatives.')(?::\d+)?(?![\w.-])~i', $targets];
    }

    /** The scheme, host and port of an address, without a trailing slash. */
    private function base(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || empty($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
