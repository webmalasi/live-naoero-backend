<?php

namespace Database\Seeders;

use App\Models\DropdownOption;
use App\Models\GalleryItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * The photos of the old site's gallery, kept in the repository
 * (database/seeders/content/images/gallery) and copied to the public disk at
 * gallery/nauruair/. A photo already in the gallery is left as the admin
 * panel has it; a missing file is put back. Each place gets a filter tab.
 */
class GalleryPhotosSeeder extends Seeder
{
    public const FOLDER = 'gallery/nauruair';

    public function run(): void
    {
        $data = json_decode((string) file_get_contents(database_path('seeders/content/gallery.json')), true);
        $disk = Storage::disk('public');

        foreach ($data['categories'] as $i => $place) {
            DropdownOption::firstOrCreate(
                ['group' => 'gallery_categories', 'value' => $place],
                ['name' => $place, 'sort_order' => $i, 'is_active' => $place !== 'Palau'],
            );
        }

        $next = (int) GalleryItem::max('sort_order');
        foreach ($data['photos'] as $photo) {
            $path = self::FOLDER.'/'.$photo['file'];
            if (! $disk->exists($path)) {
                $disk->put($path, (string) file_get_contents(database_path('seeders/content/images/gallery/'.$photo['file'])));
            }

            GalleryItem::firstOrCreate(['image' => $path], [
                'title' => $photo['title'],
                'destination' => $photo['destination'],
                'category' => $photo['category'],
                'image_url' => null,
                'is_active' => $photo['is_active'],
                'sort_order' => ++$next,
            ]);
        }
    }
}
