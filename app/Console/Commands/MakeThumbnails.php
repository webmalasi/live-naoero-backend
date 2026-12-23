<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\Images\Thumbnails;
use Illuminate\Console\Command;

/**
 * Makes the small card pictures of the news and blog posts ahead of time, so
 * the first visitor to a list does not wait for them.
 */
class MakeThumbnails extends Command
{
    protected $signature = 'images:thumbnails';

    protected $description = 'Make the small card pictures of the news and blog posts';

    public function handle(Thumbnails $thumbnails): int
    {
        $made = 0;
        foreach (Post::query()->whereNotNull('image')->pluck('image') as $image) {
            if ($thumbnails->url($image) !== null) {
                $made++;
            }
        }
        $this->info("Card pictures ready: {$made}.");

        return self::SUCCESS;
    }
}
