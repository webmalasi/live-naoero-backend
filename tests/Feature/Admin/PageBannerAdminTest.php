<?php

namespace Tests\Feature\Admin;

use App\Models\PageBanner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PageBannerAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $this->admin = User::create([
            'name' => 'Test Super Admin',
            'email' => 'admin@test.com',
            'password' => bcrypt('Password123!'),
            'status' => 'active',
        ]);
        $this->admin->assignRole($role);
    }

    public function test_admin_can_view_banners_index_page(): void
    {
        PageBanner::create([
            'page_key' => 'destinations',
            'page_name' => 'Destinations Hub',
            'page_route' => '/destinations',
            'banner_image' => 'https://images.unsplash.com/photo-destinations.jpg',
            'banner_heading' => 'Explore Our Pacific Destinations',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/banners');
        $response->assertStatus(200)
            ->assertSee('Frontend Page Banners')
            ->assertSee('Destinations Hub')
            ->assertSee('Explore Our Pacific Destinations');
    }

    public function test_admin_can_create_new_page_banner_with_upload(): void
    {
        Storage::fake('public');
        $image = UploadedFile::fake()->image('banner_hero.jpg', 1920, 800);

        $payload = [
            'page_key' => 'custom-charters',
            'page_name' => 'Custom VIP Charters',
            'page_route' => '/charter',
            'banner_badge_text' => 'VIP Airline Charter',
            'banner_image_file' => $image,
            'banner_heading' => 'Fly On Your Own Schedule Across The Pacific',
            'banner_description' => 'Dedicated Boeing 737 aircraft charter tailored to your exact mission requirements.',
            'banner_button_text' => 'Request VIP Quote',
            'banner_button_link' => '/charter',
            'sort_order' => 5,
            'is_active' => '1',
        ];

        $response = $this->actingAs($this->admin)->post('/admin/banners', $payload);
        $response->assertRedirect('/admin/banners')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('page_banners', [
            'page_key' => 'custom-charters',
            'page_name' => 'Custom VIP Charters',
            'banner_heading' => 'Fly On Your Own Schedule Across The Pacific',
            'banner_button_text' => 'Request VIP Quote',
        ]);

        $banner = PageBanner::where('page_key', 'custom-charters')->first();
        $this->assertStringStartsWith('/storage/banners/', $banner->banner_image);
    }

    public function test_admin_can_update_existing_page_banner(): void
    {
        $banner = PageBanner::create([
            'page_key' => 'blog',
            'page_name' => 'Blog Articles',
            'page_route' => '/blog',
            'banner_image' => 'https://images.unsplash.com/photo-blog.jpg',
            'banner_heading' => 'Original Blog Heading',
            'banner_description' => 'Original description',
            'banner_button_text' => 'Read',
            'banner_button_link' => '/blog',
            'is_active' => true,
        ]);

        $payload = [
            'page_key' => 'blog',
            'page_name' => 'Updated Blog & Travel Hub',
            'page_route' => '/blog',
            'banner_heading' => 'Stories from Nauru and the Pacific Atolls',
            'banner_description' => 'Updated travel insights and cultural spotlights.',
            'banner_button_text' => 'Explore All Stories',
            'banner_button_link' => '/blog',
            'is_active' => '1',
        ];

        $response = $this->actingAs($this->admin)->put("/admin/banners/{$banner->id}", $payload);
        $response->assertRedirect('/admin/banners')
            ->assertSessionHas('success');

        $banner->refresh();
        $this->assertEquals('Updated Blog & Travel Hub', $banner->page_name);
        $this->assertEquals('Stories from Nauru and the Pacific Atolls', $banner->banner_heading);
        $this->assertEquals('Explore All Stories', $banner->banner_button_text);
    }

    public function test_a_banner_has_a_tablet_and_a_mobile_picture(): void
    {
        Storage::fake('public');
        $banner = PageBanner::create(['page_key' => 'home', 'page_name' => 'Home', 'banner_image' => '/storage/banners/desk.jpg', 'banner_heading' => 'Fly', 'is_active' => true]);
        $form = ['page_key' => 'home', 'page_name' => 'Home', 'banner_heading' => 'Fly', 'banner_image' => '/storage/banners/desk.jpg', 'is_active' => '1'];

        $this->actingAs($this->admin)->get("/admin/banners/{$banner->id}/edit")->assertOk()
            ->assertSee('name="banner_image_tablet_file"', false)->assertSee('name="banner_image_mobile_file"', false)->assertSee('1080 × 810');

        $this->actingAs($this->admin)->put("/admin/banners/{$banner->id}", $form + [
            'banner_image_tablet_file' => UploadedFile::fake()->image('tablet.jpg', 1600, 800),
            'banner_image_mobile' => 'https://cdn.example.test/phone.jpg',
        ])->assertRedirect('/admin/banners');

        $banner->refresh();
        $this->assertStringStartsWith('/storage/banners/', $banner->banner_image_tablet);
        Storage::disk('public')->assertExists(substr($banner->banner_image_tablet, strlen('/storage/')));
        $this->getJson('/api/banners')->assertOk()
            ->assertJsonPath('data.0.banner_image_tablet', url($banner->banner_image_tablet))
            ->assertJsonPath('data.0.banner_image_mobile', 'https://cdn.example.test/phone.jpg');

        // Saved again untouched: both kept. "Remove": that screen goes back to the desktop picture.
        $this->actingAs($this->admin)->put("/admin/banners/{$banner->id}", $form + ['banner_image_tablet' => $banner->banner_image_tablet, 'banner_image_mobile' => $banner->banner_image_mobile]);
        $this->assertNotNull($banner->fresh()->banner_image_tablet);
        $this->actingAs($this->admin)->put("/admin/banners/{$banner->id}", $form + ['banner_image_tablet' => $banner->banner_image_tablet, 'remove_banner_image_mobile' => '1', 'banner_image_mobile' => 'https://cdn.example.test/phone.jpg']);
        $this->assertNull($banner->fresh()->banner_image_mobile);
        $this->getJson('/api/banners')->assertJsonPath('data.0.banner_image_mobile', null);

        $this->actingAs($this->admin)->put("/admin/banners/{$banner->id}", $form + ['banner_image_mobile_file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('banner_image_mobile_file');
    }

    public function test_admin_can_toggle_banner_active_status(): void
    {
        $banner = PageBanner::create([
            'page_key' => 'faq',
            'page_name' => 'FAQs Page',
            'banner_image' => 'https://images.unsplash.com/faq.jpg',
            'banner_heading' => 'FAQ Heading',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->patch("/admin/banners/{$banner->id}/toggle-active");
        $response->assertRedirect()->assertSessionHas('success');

        $banner->refresh();
        $this->assertFalse($banner->is_active);
    }
}
