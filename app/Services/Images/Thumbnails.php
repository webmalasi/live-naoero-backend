<?php

namespace App\Services\Images;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Small WebP copies of pictures on the public disk, for cards and lists where
 * the full picture (often a megabyte or more) would make the page slow. A copy
 * is made the first time it is asked for, and again when the picture changes;
 * it is kept at thumbs/{width}/{path}.webp.
 */
class Thumbnails
{
    public const CARD_WIDTH = 640;

    /** The address of the small copy, or null when there is none (an outside address, a missing or unreadable file). */
    public function url(?string $path, int $width = self::CARD_WIDTH): ?string
    {
        $path = $this->publicPath($path);
        if ($path === null) {
            return null;
        }

        $target = $this->make($path, $width);

        return $target ? asset('storage/'.$target) : null;
    }

    /** Makes the small copy when it is missing or older than the picture; returns its path on the public disk. */
    public function make(string $path, int $width = self::CARD_WIDTH): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $target = 'thumbs/'.$width.'/'.preg_replace('/\.[A-Za-z0-9]+$/', '', $path).'.webp';
        if ($disk->exists($target) && $disk->lastModified($target) >= $disk->lastModified($path)) {
            return $target;
        }

        try {
            $source = @imagecreatefromstring((string) $disk->get($path));
            if ($source === false) {
                return null;
            }
            $scaled = imagesx($source) > $width ? imagescale($source, $width, -1, IMG_BICUBIC) : $source;
            imagepalettetotruecolor($scaled);
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);

            ob_start();
            imagewebp($scaled, null, 80);
            $disk->put($target, (string) ob_get_clean());
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $target;
    }

    /** A picture's path on the public disk, or null for an outside address. */
    private function publicPath(?string $value): ?string
    {
        if (empty($value) || Str::startsWith($value, ['http://', 'https://', '//', 'data:'])) {
            return null;
        }

        return ltrim((string) preg_replace('#^/?storage/#', '', $value), '/');
    }
}
