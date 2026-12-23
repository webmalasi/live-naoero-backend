<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostThumbnailsTest extends TestCase
{
    use RefreshDatabase;

    private function picture(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 60, 120));
        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    public function test_news_cards_get_a_small_webp_copy_of_the_cover(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/news/big.jpg', $this->picture(2400, 1600));
        Post::create(['title' => 'Big cover', 'type' => 'news', 'content' => 'x', 'image' => 'posts/news/big.jpg', 'is_published' => true, 'published_at' => now()->subDay()]);
        Post::create(['title' => 'Outside cover', 'type' => 'news', 'content' => 'x', 'image' => 'https://example.com/a.jpg', 'is_published' => true, 'published_at' => now()->subDays(2)]);
        Post::create(['title' => 'Missing cover', 'type' => 'news', 'content' => 'x', 'image' => 'posts/news/gone.jpg', 'is_published' => true, 'published_at' => now()->subDays(3)]);

        $data = collect($this->getJson('/api/news')->assertOk()->json('data'))->keyBy('title');

        $this->assertSame(asset('storage/thumbs/640/posts/news/big.webp'), $data['Big cover']['thumbnail_url']);
        $thumb = Storage::disk('public')->get('thumbs/640/posts/news/big.webp');
        [$width, $height, $type] = getimagesizefromstring($thumb);
        $this->assertSame([640, 426, IMAGETYPE_WEBP], [$width, $height, $type]);
        $this->assertLessThan(strlen(Storage::disk('public')->get('posts/news/big.jpg')), strlen($thumb));

        $this->assertNull($data['Outside cover']['thumbnail_url']);
        $this->assertNull($data['Missing cover']['thumbnail_url']);
    }

    public function test_the_card_picture_is_made_again_when_the_cover_changes(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->put('posts/a.jpg', $this->picture(1000, 1000));
        $this->artisan('images:thumbnails')->assertSuccessful();
        Post::create(['title' => 'A', 'type' => 'news', 'content' => 'x', 'image' => 'posts/a.jpg']);
        $this->artisan('images:thumbnails')->expectsOutputToContain('Card pictures ready: 1.')->assertSuccessful();
        $this->assertSame(640, getimagesizefromstring($disk->get('thumbs/640/posts/a.webp'))[0]);

        $disk->put('posts/a.jpg', $this->picture(300, 200));
        touch($disk->path('posts/a.jpg'), time() + 10);
        $this->artisan('images:thumbnails')->assertSuccessful();
        $this->assertSame(300, getimagesizefromstring($disk->get('thumbs/640/posts/a.webp'))[0], 'a small cover is not enlarged');
    }
}
