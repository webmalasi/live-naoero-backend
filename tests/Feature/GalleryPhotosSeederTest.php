<?php

namespace Tests\Feature;

use App\Models\DropdownOption;
use App\Models\GalleryItem;
use Database\Seeders\GalleryPhotosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GalleryPhotosSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_photo_is_stored_on_our_disk_and_listed_by_place(): void
    {
        Storage::fake('public');

        $this->seed(GalleryPhotosSeeder::class);

        $data = json_decode((string) file_get_contents(database_path('seeders/content/gallery.json')), true);
        $this->assertCount(count($data['photos']), GalleryItem::all());
        foreach (GalleryItem::all() as $item) {
            Storage::disk('public')->assertExists($item->image);
            $this->assertNull($item->image_url);
            $this->assertStringStartsWith(GalleryPhotosSeeder::FOLDER.'/', $item->image);
            $this->assertSame($item->destination, $item->category);
        }
        $this->assertSame(0, GalleryItem::where('destination', 'Palau')->where('is_active', true)->count());
        $this->assertSame(
            ['Naoero', 'Brisbane', 'Tarawa', 'Majuro', 'Pohnpei', 'Palau'],
            DropdownOption::where('group', 'gallery_categories')->orderBy('sort_order')->pluck('value')->all(),
        );

        $this->getJson('/api/gallery')->assertOk()->assertJsonFragment(['destination' => 'Brisbane']);
    }

    public function test_running_it_again_keeps_admin_changes_and_puts_back_a_lost_file(): void
    {
        Storage::fake('public');
        $this->seed(GalleryPhotosSeeder::class);

        $item = GalleryItem::where('destination', 'Brisbane')->firstOrFail();
        $item->update(['title' => 'Story Bridge', 'is_active' => false]);
        Storage::disk('public')->delete($item->image);
        $count = GalleryItem::count();

        $this->seed(GalleryPhotosSeeder::class);

        $this->assertSame($count, GalleryItem::count());
        $item->refresh();
        $this->assertSame('Story Bridge', $item->title);
        $this->assertFalse($item->is_active);
        Storage::disk('public')->assertExists($item->image);
    }
}
