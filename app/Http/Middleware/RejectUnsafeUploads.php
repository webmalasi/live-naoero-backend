<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses an uploaded SVG that carries script (script tags, on… handlers,
 * javascript: links, embedded HTML), wherever it is uploaded in the admin
 * panel. Each controller still checks the file type and size itself.
 */
class RejectUnsafeUploads
{
    private const UNSAFE_SVG = '/<\s*script|<\s*foreignObject|<\s*iframe|<\s*embed|<\s*object|\bon[a-z]+\s*=|javascript\s*:|<!ENTITY|xlink:href\s*=\s*["\']\s*data:text\/html/i';

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->allFiles() as $field => $files) {
            foreach ($this->flatten($files) as $file) {
                if ($this->isUnsafeSvg($file)) {
                    throw ValidationException::withMessages([
                        $field => 'This SVG contains scripts or embedded content and cannot be uploaded. Please export it again as a plain SVG, or upload a PNG or WebP.',
                    ]);
                }
            }
        }

        return $next($request);
    }

    /** @return list<UploadedFile> */
    private function flatten(mixed $files): array
    {
        $found = [];
        $files = is_array($files) ? $files : [$files];
        array_walk_recursive($files, function ($file) use (&$found) {
            if ($file instanceof UploadedFile) {
                $found[] = $file;
            }
        });

        return $found;
    }

    private function isUnsafeSvg(UploadedFile $file): bool
    {
        if (! $file->isValid()) {
            return false;
        }
        $looksSvg = str_ends_with(strtolower($file->getClientOriginalName()), '.svg')
            || str_contains((string) $file->getMimeType(), 'svg');
        if (! $looksSvg) {
            return false;
        }

        return (bool) preg_match(self::UNSAFE_SVG, (string) file_get_contents($file->getRealPath()));
    }
}
