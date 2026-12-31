<?php

namespace App\Http\Middleware;

use App\Services\Content\OwnAddresses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pages and API answers carry this server's own addresses: links and images
 * saved with another of our addresses (the live one on a test server, an
 * earlier one on live) are rewritten on the way out. Files, downloads and
 * redirects are left alone.
 */
class LocaliseOwnUrls
{
    private const TEXT_TYPES = ['text/html', 'application/json', 'text/plain', 'application/javascript', 'text/javascript', 'application/xml', 'text/xml'];

    public function __construct(private OwnAddresses $addresses) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse || $response instanceof RedirectResponse) {
            return $response;
        }

        $type = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type', 'text/html'))[0]));
        if (! in_array($type, self::TEXT_TYPES, true) && ! str_ends_with($type, '+json')) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || $content === '') {
            return $response;
        }

        $localised = $this->addresses->localise($content);
        if ($localised !== $content) {
            $response->setContent($localised);
            if ($response->headers->has('Content-Length')) {
                $response->headers->set('Content-Length', (string) strlen($localised));
            }
        }

        return $response;
    }
}
