<?php

namespace Tests\Feature\Admin;

use App\Models\SpecialOffer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Specials are posts with several pictures in order, a formatted caption,
 * hashtags and dates, all managed from one admin form.
 */
class SpecialPostsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['email' => 'admin@naoero-airlines.com', 'status' => 'active']);
        $this->admin->assignRole('Super Admin');
        Storage::fake('public');
    }

    private function upload(string $name): string
    {
        return $this->actingAs($this->admin)
            ->postJson(route('admin.specials.upload-image'), ['file' => UploadedFile::fake()->image($name, 1080, 1350)])
            ->assertOk()->json('path');
    }

    public function test_a_post_with_several_pictures_is_created_shown_and_reordered(): void
    {
        $this->actingAs($this->admin)->get(route('admin.specials.create'))->assertOk()->assertSee('Add pictures');
        $cover = $this->upload('cover.jpg');
        $fares = $this->upload('fares.jpg');
        Storage::disk('public')->assertExists([$cover, $fares]);

        $this->actingAs($this->admin)->post(route('admin.specials.store'), [
            'title' => 'The Pohnpei Reconnect Sale is back!',
            'location' => 'Pohnpei, Micronesia',
            'posted_at' => '2027-01-06',
            'caption' => "**Your people. Your paradise.**\n\n- Brisbane\n- Naoero\n\n[Book now](/)",
            'terms' => "- Fares are one way\n- Seats are limited",
            'hashtags' => 'PohnpeiReconnectSale, #NaoeroAirlines #pohnpeireconnectsale',
            'valid_until' => '2027-01-31',
            'button_label' => 'Book now',
            'button_url' => '/',
            'gallery_json' => json_encode([$cover, $fares]),
            'is_active' => '1',
        ])->assertRedirect(route('admin.specials.index'));

        $post = SpecialOffer::firstOrFail();
        $this->assertSame([$cover, $fares], $post->gallery);
        $this->assertSame($cover, $post->image);
        $this->assertSame('#PohnpeiReconnectSale #NaoeroAirlines', $post->hashtags);
        $this->assertStringContainsString('**Your people. Your paradise.**', $post->caption);
        $this->assertStringContainsString("- Fares are one way\n- Seats are limited", $post->terms);

        $this->getJson('/api/specials')->assertOk()
            ->assertJsonPath('data.0.images.0', asset('storage/'.$cover))
            ->assertJsonPath('data.0.images.1', asset('storage/'.$fares))
            ->assertJsonPath('data.0.location', 'Pohnpei, Micronesia');

        // The fares picture becomes the cover; the old cover is taken out and deleted.
        $this->actingAs($this->admin)->put(route('admin.specials.update', $post), [
            'title' => $post->title, 'gallery_json' => json_encode([$fares]), 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame([$fares], $post->fresh()->gallery);
        Storage::disk('public')->assertMissing($cover);
        Storage::disk('public')->assertExists($fares);
        $this->actingAs($this->admin)->get(route('admin.specials.edit', $post))->assertOk()->assertSee(basename($fares));
    }

    public function test_only_pictures_of_this_site_or_web_addresses_are_accepted(): void
    {
        $this->actingAs($this->admin)->post(route('admin.specials.store'), [
            'title' => 'Bad', 'gallery_json' => json_encode(['../../.env']),
        ])->assertSessionHasErrors('gallery_json');
        $this->assertSame(0, SpecialOffer::count());

        $this->actingAs($this->admin)->post(route('admin.specials.store'), [
            'title' => 'Fiji', 'gallery_json' => json_encode(['https://example.com/fiji.jpg']), 'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame(['https://example.com/fiji.jpg'], SpecialOffer::firstOrFail()->images);
    }

    public function test_an_older_offer_with_one_picture_still_shows_it(): void
    {
        $offer = SpecialOffer::create(['title' => 'Old', 'image' => 'specials/old.jpg', 'is_active' => true]);
        $this->assertSame([asset('storage/specials/old.jpg')], $offer->images);

        // Saving without the pictures field keeps the picture.
        $this->actingAs($this->admin)->put(route('admin.specials.update', $offer), ['title' => 'Old', 'is_active' => '1'])->assertRedirect();
        $this->assertSame(['specials/old.jpg'], $offer->fresh()->gallery);
    }
}
