<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Database\Seeders\NewsArchiveSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NewsArchiveSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_news_is_added_with_its_pictures_and_pdfs_on_our_disk(): void
    {
        Storage::fake('public');

        $this->seed(NewsArchiveSeeder::class);

        $data = json_decode((string) file_get_contents(database_path('seeders/content/news-archive.json')), true);
        $this->assertSame(count($data['posts']), Post::where('type', 'news')->count());
        foreach (Post::all() as $post) {
            $this->assertStringNotContainsString('FILE:', (string) $post->content);
            $this->assertStringNotContainsString('nauruair.com/library', (string) $post->content);
            if ($post->image) {
                Storage::disk('public')->assertExists($post->image);
            }
            if ($post->attachment) {
                Storage::disk('public')->assertExists($post->attachment);
                $this->assertStringEndsWith('.pdf', $post->attachment);
            }
            preg_match_all('~/storage/(posts/news/[^"\']+)~', (string) $post->content, $m);
            foreach ($m[1] as $path) {
                Storage::disk('public')->assertExists(urldecode($path));
            }
        }
        $this->assertGreaterThan(0, Post::whereNotNull('attachment')->count());

        $release = Post::whereNotNull('attachment')->firstOrFail();
        $this->getJson("/api/news/{$release->slug}")->assertOk()
            ->assertJsonPath('data.attachment_url', asset('storage/'.$release->attachment));
    }

    public function test_news_already_on_the_site_is_left_as_it_is(): void
    {
        Storage::fake('public');
        $data = json_decode((string) file_get_contents(database_path('seeders/content/news-archive.json')), true);
        $first = $data['posts'][0];
        $mine = Post::create(['title' => mb_strtoupper($first['title']), 'slug' => 'my-own', 'type' => 'news', 'category' => 'Company News', 'content' => 'Mine.']);

        $this->seed(NewsArchiveSeeder::class);
        $this->seed(NewsArchiveSeeder::class);

        $this->assertSame('Mine.', $mine->fresh()->content);
        $this->assertSame(1, Post::whereRaw('lower(title) = ?', [mb_strtolower($first['title'])])->count());
        $this->assertSame(count($data['posts']), Post::count());
    }

    public function test_a_pdf_is_uploaded_replaced_and_removed_in_the_admin_panel(): void
    {
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin User', 'email' => 'admin@naoeroairlines.com', 'password' => bcrypt('password123'), 'status' => 'active']);
        $admin->assignRole(Role::create(['name' => 'Super Admin', 'guard_name' => 'web']));
        $this->actingAs($admin);
        $post = Post::create(['title' => 'Notice', 'type' => 'news', 'category' => 'Company News']);
        $form = ['title' => 'Notice', 'type' => 'news', 'category' => 'Company News', 'is_published' => 1];

        $this->put(route('admin.posts.update', $post), $form + [
            'attachment_file' => UploadedFile::fake()->create('notice.pdf', 120, 'application/pdf'),
            'attachment_label' => 'View Notice',
        ])->assertRedirect();
        $post->refresh();
        Storage::disk('public')->assertExists($post->attachment);
        $this->assertSame('View Notice', $post->attachment_label);
        $first = $post->attachment;

        $this->put(route('admin.posts.update', $post), $form + [
            'attachment_file' => UploadedFile::fake()->create('notice-2.pdf', 120, 'application/pdf'),
        ])->assertRedirect();
        Storage::disk('public')->assertMissing($first);

        $this->put(route('admin.posts.update', $post->fresh()), $form + ['remove_attachment' => 1])->assertRedirect();
        $this->assertNull($post->fresh()->attachment);

        $this->put(route('admin.posts.update', $post), $form + [
            'attachment_file' => UploadedFile::fake()->create('photo.jpg', 50, 'image/jpeg'),
        ])->assertSessionHasErrors('attachment_file');
    }
}
