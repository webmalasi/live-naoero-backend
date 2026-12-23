<?php

namespace App\Services\Content;

use App\Models\Destination;
use App\Models\PageBanner;
use Illuminate\Support\Str;

/**
 * Each destination's own page (/destinations/{slug}) has a page banner like every other page,
 * listed and edited under Banners & Hero Images. The website and the app read the banner from
 * the destination, so the two are kept the same both ways:
 * banner heading = destination name, banner description = banner text, banner picture = banner image.
 */
class DestinationBanners
{
    /** Set while one side is copied to the other, so the copy does not echo back. */
    private static bool $copying = false;

    public const SORT_FROM = 40;

    public static function keyFor(Destination $destination): string
    {
        return 'destination-'.$destination->slug;
    }

    public static function bannerFor(Destination $destination): ?PageBanner
    {
        $banners = PageBanner::query()->where('page_key', 'like', 'destination-%')->get();

        return $banners->first(fn (PageBanner $b) => (int) ($b->metadata['destination_id'] ?? 0) === $destination->id)
            ?? $banners->firstWhere('page_key', self::keyFor($destination));
    }

    /** Destination saved in its own editor → its page banner. */
    public static function fromDestination(Destination $destination): void
    {
        if (self::$copying) {
            return;
        }

        $banner = self::bannerFor($destination) ?? new PageBanner([
            'is_active' => (bool) $destination->is_active,
            // Straight after the Destinations page's own banner.
            'sort_order' => PageBanner::query()->where('page_key', 'destinations')->value('sort_order') ?? self::SORT_FROM,
        ]);

        $banner->fill([
            'page_key' => self::keyFor($destination),
            'page_name' => 'Destinations › '.$destination->name,
            'page_route' => '/destinations/'.$destination->slug,
            'banner_heading' => $destination->name,
            'banner_description' => $destination->banner_text,
            'banner_image' => self::bannerPath($destination->banner_image) ?? '',
            'metadata' => array_merge($banner->metadata ?? [], ['destination_id' => $destination->id]),
        ]);

        if ($banner->isDirty()) {
            self::copying(fn () => $banner->save());
        }
    }

    /** Page banner saved under Banners & Hero Images → its destination. */
    public static function fromBanner(PageBanner $banner): void
    {
        $id = $banner->metadata['destination_id'] ?? null;
        if (self::$copying || ! $id || ! ($destination = Destination::find($id))) {
            return;
        }

        $destination->fill([
            'name' => $banner->banner_heading ?: $destination->name,
            'banner_text' => $banner->banner_description,
            'banner_image' => $banner->banner_image ?: $destination->banner_image,
        ]);

        if ($destination->isDirty()) {
            self::copying(fn () => $destination->save());
        }

        // The page address and key follow the destination, whatever was typed on the banner.
        $fixed = ['page_key' => self::keyFor($destination), 'page_route' => '/destinations/'.$destination->slug];
        // (Written straight to the table: this runs while the banner's own save is finishing.)
        if (array_diff_assoc($fixed, $banner->only(array_keys($fixed)))) {
            PageBanner::query()->whereKey($banner->getKey())->update($fixed);
            $banner->forceFill($fixed);
        }
    }

    public static function forget(Destination $destination): void
    {
        self::bannerFor($destination)?->delete();
    }

    /** A destination keeps uploads as "destinations/banners/x.jpg"; a page banner as "/storage/…" or a full address. */
    private static function bannerPath(?string $path): ?string
    {
        if ($path === null || $path === '' || Str::startsWith($path, ['http://', 'https://', '//', '/'])) {
            return $path ?: null;
        }

        return Str::startsWith($path, ['storage/', 'assets/']) ? '/'.$path : '/storage/'.$path;
    }

    private static function copying(callable $save): void
    {
        self::$copying = true;
        try {
            $save();
        } finally {
            self::$copying = false;
        }
    }
}
