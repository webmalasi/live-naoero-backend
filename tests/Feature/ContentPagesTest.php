<?php

namespace Tests\Feature;

use App\Models\AirlineService;
use App\Models\Career;
use App\Models\ContentPage;
use App\Models\ContentPageRevision;
use App\Models\Destination;
use App\Models\LegalDocument;
use App\Models\OurJourneyMilestone;
use App\Models\PageBanner;
use App\Models\Post;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\WhyFlyFeature;
use App\Services\Content\ContentPages;
use App\Services\Content\FeedEntries;
use App\Services\Content\PageUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pages edited in the admin panel and read by the website and the app:
 * the original text is added once and never overwritten, edits show at
 * once (new version, new ETag), and every save can be undone.
 */
class ContentPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $this->admin = User::create(['name' => 'Admin User', 'email' => 'admin@naoeroairlines.com', 'password' => bcrypt('password123'), 'status' => 'active']);
        $this->admin->assignRole($role);
    }

    public function test_every_seed_file_is_a_valid_page(): void
    {
        $files = File::glob(database_path('seeders/content/pages/*.json'));
        $this->assertNotEmpty($files);
        $pages = app(ContentPages::class);
        foreach ($files as $file) {
            $data = json_decode(File::get($file), true);
            $this->assertIsArray($data, basename($file).' is not valid JSON');
            $this->assertSame(basename($file, '.json'), $data['slug'], 'file name and slug');
            $clean = $pages->clean($data);
            $this->assertNotEmpty($clean['sections'], $data['slug']);
            $keys = array_column($data['sections'], 'key');
            $this->assertSame($keys, array_column($clean['sections'], 'key'), "{$data['slug']}: keys are kept as written and unique");
            foreach ($data['sections'] as $section) {
                $this->assertArrayHasKey($section['type'], ContentPages::TYPES, "{$data['slug']}.{$section['key']}");
            }
        }
    }

    public function test_the_original_pages_are_added_once_and_edits_are_kept(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $count = ContentPage::count();
        $this->assertGreaterThan(0, $count);
        $charter = ContentPage::where('slug', 'charter')->firstOrFail();
        $this->assertSame(1, $charter->version);

        $data = app(ContentPages::class)->export($charter);
        $data['sections'][0]['heading'] = 'Charter with us';
        app(ContentPages::class)->save($charter, $data, $this->admin->id);

        // Running it again (every deploy) keeps the edit.
        $this->artisan('content:pages')->assertSuccessful();
        $this->assertSame($count, ContentPage::count());
        $this->assertSame('Charter with us', $charter->fresh()->sections()->first()->heading);

        // --reset puts the original back, and the edit stays in the history.
        $this->artisan('content:pages', ['--reset' => ['charter']])->assertSuccessful();
        $this->assertSame('Charter', $charter->fresh()->sections()->first()->heading);
        $this->assertSame(3, $charter->fresh()->version);
        $this->assertSame(2, ContentPageRevision::where('content_page_id', $charter->id)->where('version', '>', 0)->count());
    }

    public function test_a_new_original_page_is_added_but_an_edited_one_only_gets_what_is_missing(): void
    {
        Storage::fake('public');
        $this->artisan('content:pages')->assertSuccessful();
        $pages = app(ContentPages::class);

        // Pretend the pages were seeded by an older version of the original text.
        ContentPageRevision::query()->update(['note' => 'Original text']);

        // "baggage" was never edited but lacks a section that the original text now has.
        ContentPage::where('slug', 'baggage')->firstOrFail()->sections()->where('key', 'tsa')->delete();

        // "acmi" was edited: its heading is the client's, a section and a picture are missing.
        $acmi = ContentPage::where('slug', 'acmi')->firstOrFail();
        $data = $pages->export($acmi);
        $data['sections'][0]['heading'] = 'ACMI by the client';
        $pages->save($acmi, $data, $this->admin->id, 'Client edit');
        ContentPageRevision::query()->where('content_page_id', $acmi->id)->update(['note' => 'Client edit']);
        $acmi->fresh()->sections()->where('key', 'quick-links')->delete();
        $acmi->fresh()->sections()->where('key', 'benefits')->update(['image' => null]);

        $this->artisan('content:pages')->assertSuccessful();

        $this->assertTrue(ContentPage::where('slug', 'baggage')->first()->sections()->where('key', 'tsa')->exists());
        $acmi = $acmi->fresh();
        $this->assertSame('ACMI by the client', $acmi->sections()->first()->heading);
        $this->assertTrue($acmi->sections()->where('key', 'quick-links')->exists());
        $this->assertNotEmpty($acmi->sections()->where('key', 'benefits')->first()->image);
        Storage::disk('public')->assertExists($acmi->sections()->where('key', 'benefits')->first()->image);

        // Once per original text: the client can remove a picture again and it stays removed.
        $acmi->sections()->where('key', 'benefits')->update(['image' => null]);
        $this->artisan('content:pages')->assertSuccessful();
        $this->assertEmpty($acmi->fresh()->sections()->where('key', 'benefits')->first()->image);
    }

    public function test_the_conditions_of_carriage_definitions_are_put_back_as_text(): void
    {
        $junk = "Intro. Terms Meaning Agreed Stopping Places Those places.\", ], [ 'Airline Designator Code', \"The two letters.\", ],";
        $doc = LegalDocument::create([
            'slug' => 'conditions-of-carriage', 'title' => 'Conditions of Carriage', 'is_active' => true,
            'sections' => [['heading' => 'Section 1. One', 'content' => 'Fine.'], ['heading' => 'Section 19. Terms Used In These Conditions', 'content' => $junk]],
            'content' => '<h2>Section 1. One</h2><p>Fine.</p><h2>Section 19. Terms Used In These Conditions</h2><table>'.$junk.'</table>',
        ]);

        $this->artisan('content:pages')->assertSuccessful();

        $doc = $doc->fresh();
        $this->assertSame('Fine.', $doc->sections[0]['content']);
        $this->assertStringNotContainsString('], [', $doc->sections[1]['content']);
        $this->assertStringContainsString('Agreed Stopping Places - Those places, except the place of departure', $doc->sections[1]['content']);
        $this->assertStringNotContainsString('], [', $doc->content);
        $this->assertStringContainsString('<td class="border border-slate-200 p-2 font-semibold">Stopover</td>', $doc->content);
        $this->assertStringContainsString('<h2>Section 1. One</h2>', $doc->content);

        // Clean text is left alone the next time.
        $before = $doc->content;
        $this->artisan('content:pages')->assertSuccessful();
        $this->assertSame($before, $doc->fresh()->content);
    }

    public function test_the_api_serves_the_page_with_its_version(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        PageBanner::create(['page_key' => 'charter', 'page_name' => 'Charter', 'banner_heading' => 'Charter', 'banner_description' => 'Fly with us', 'banner_image' => 'banners/charter.jpg', 'is_active' => true]);

        $res = $this->getJson('/api/pages/charter')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'charter')
            ->assertJsonPath('data.banner.description', 'Fly with us')
            ->assertJsonPath('data.sections.0.key', 'intro');
        $etag = $res->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('no-cache', $res->headers->get('Cache-Control'));
        $this->assertSame(trim($etag, '"'), $res->json('data.version'));

        // The same version again: an empty 304.
        $this->getJson('/api/pages/charter', ['If-None-Match' => $etag])->assertStatus(304);

        // Each design gets its own sections.
        $app = collect($this->getJson('/api/pages/charter?channel=app')->json('data.sections'))->pluck('show_on')->unique()->values()->all();
        $this->assertContains('app', $app);
        $this->assertNotContains('website', $app);
        $web = collect($this->getJson('/api/pages/charter?channel=website')->json('data.sections'))->pluck('show_on')->all();
        $this->assertNotContains('app', $web);

        // A hidden page is not served (the clients show their built-in text).
        ContentPage::where('slug', 'charter')->update(['is_published' => false]);
        $this->getJson('/api/pages/charter')->assertNotFound();
        $this->getJson('/api/pages/no-such-page')->assertNotFound();
    }

    public function test_the_news_and_destination_text_from_the_website_are_added_once(): void
    {
        Storage::fake('public');
        Destination::create([
            'name' => 'Nadi', 'slug' => 'nadi', 'country' => 'Fiji', 'is_active' => true,
            'why_visit' => [['title' => 'Beaches'], ['sectionBreak' => 'More'], ['title' => 'Food', 'image' => 'https://example.test/own.jpg']],
        ]);
        $this->artisan('content:pages')->assertSuccessful();

        $post = Post::where('slug', 'wellness-walk')->firstOrFail();
        $this->assertSame(['news', 'Media Release', true], [$post->type, $post->category, $post->is_published]);
        Storage::disk('public')->assertExists($post->image);
        $this->getJson('/api/news/wellness-walk')->assertOk();
        $this->assertNotEmpty(Destination::where('slug', 'nadi')->first()->info_sections);
        $cards = Destination::where('slug', 'nadi')->first()->why_visit;
        $this->assertNotEmpty($cards[0]['image'] ?? null, 'a Why visit card without a picture gets one');
        $this->assertArrayNotHasKey('image', $cards[1], 'a section break has no picture');
        $this->assertSame('https://example.test/own.jpg', $cards[2]['image'], 'a picture the client set is kept');

        // An edit made in the admin panel is never put back.
        $post->update(['title' => 'Edited']);
        Destination::where('slug', 'nadi')->update(['info_sections' => json_encode([['heading' => 'Mine']])]);
        $this->artisan('content:pages')->assertSuccessful();
        $this->assertSame('Edited', $post->fresh()->title);
        $this->assertSame('Mine', Destination::where('slug', 'nadi')->first()->info_sections[0]['heading']);
        $this->assertSame(1, Post::where('slug', 'wellness-walk')->count());
    }

    public function test_text_marks_become_safe_html(): void
    {
        $pages = app(ContentPages::class);
        $html = $pages->html("Intro with **bold** and [our fleet](/our-fleet).\nSecond line\n\n- one\n- two <script>x</script>\n\n1. first\n2. second\n\nMail info@naoeroairlines.com or see https://napacificbridge.info/charter.");
        $this->assertStringContainsString('<p>Intro with <strong>bold</strong> and <a href="/our-fleet">our fleet</a>.<br>Second line</p>', $html);
        $this->assertStringContainsString('<ul><li>one</li><li>two &lt;script&gt;x&lt;/script&gt;</li></ul>', $html);
        $this->assertStringContainsString('<ol><li>first</li><li>second</li></ol>', $html);
        $this->assertStringContainsString('<a href="mailto:info@naoeroairlines.com">info@naoeroairlines.com</a>', $html);
        $this->assertStringContainsString('<a href="https://napacificbridge.info/charter" target="_blank" rel="noopener">https://napacificbridge.info/charter</a>.', $html);
        $this->assertStringNotContainsString('<script>', $html);
        // Unsafe links are dropped.
        $this->assertStringNotContainsString('javascript', $pages->html('[x](javascript:alert(1))'));
        $this->assertNull($pages->safeUrl('javascript:alert(1)'));
    }

    public function test_versions_change_when_anything_changes(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $first = $this->getJson('/api/content/versions')->assertOk()->json('data');
        $this->assertArrayHasKey('charter', $first['pages']);
        $this->assertContains('/team', $first['collections']['team']['paths']);

        $this->getJson('/api/content/versions', ['If-None-Match' => '"'.$first['version'].'"'])->assertStatus(304);

        // A page edit changes only that page.
        $page = ContentPage::where('slug', 'charter')->first();
        $data = app(ContentPages::class)->export($page);
        $data['sections'][0]['body'] = 'New text';
        app(ContentPages::class)->save($page, $data);
        $second = $this->getJson('/api/content/versions')->json('data');
        $this->assertNotSame($first['pages']['charter'], $second['pages']['charter']);
        $this->assertSame($first['collections']['team'], $second['collections']['team']);
        $this->assertNotSame($first['version'], $second['version']);

        // Another admin list (Our Team) changes its collection.
        TeamMember::create(['name' => 'Ana', 'role' => 'Captain', 'is_active' => true, 'sort_order' => 1]);
        $third = $this->getJson('/api/content/versions')->json('data');
        $this->assertNotSame($second['collections']['team']['version'], $third['collections']['team']['version']);
        $this->assertSame($second['pages']['charter'], $third['pages']['charter']);
    }

    public function test_the_admin_edits_a_page_and_can_undo_it(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $page = ContentPage::where('slug', 'charter')->firstOrFail();

        $this->actingAs($this->admin)->get('/admin/content-pages')->assertOk()->assertSee('Charter');
        $this->actingAs($this->admin)->get("/admin/content-pages/{$page->id}/edit")->assertOk()->assertSee('Personalized Charter Solutions');

        $data = app(ContentPages::class)->export($page);
        $data['sections'][1]['heading'] = 'Tailored Charter Solutions';
        $data['sections'][] = ['key' => 'new-block', 'type' => 'notice', 'heading' => 'Cyclone season', 'body' => 'Check your flight before you leave.', 'show_on' => 'both'];
        $this->actingAs($this->admin)->put("/admin/content-pages/{$page->id}", ['version' => 1, 'page_json' => json_encode($data), 'note' => 'New heading'])
            ->assertRedirect("/admin/content-pages/{$page->id}/edit");
        $this->getJson('/api/pages/charter')->assertJsonPath('data.sections.1.heading', 'Tailored Charter Solutions')
            ->assertJsonFragment(['key' => 'new-block', 'heading' => 'Cyclone season']);

        // A second editor with the old version is stopped (no lost edits).
        $this->actingAs($this->admin)->put("/admin/content-pages/{$page->id}", ['version' => 1, 'page_json' => json_encode($data)])
            ->assertSessionHas('error');
        $this->assertSame(2, $page->fresh()->version);

        // Undo from the history.
        $revision = ContentPageRevision::where('content_page_id', $page->id)->where('version', 1)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/content-pages/{$page->id}/revisions/{$revision->id}/restore")->assertRedirect();
        $this->getJson('/api/pages/charter')->assertJsonPath('data.sections.1.heading', 'Personalized Charter Solutions')
            ->assertJsonMissing(['key' => 'new-block']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'content_pages', 'action' => 'restored']);

        // Hide and publish.
        $this->actingAs($this->admin)->patch("/admin/content-pages/{$page->id}/toggle-published")->assertRedirect();
        $this->getJson('/api/pages/charter')->assertNotFound();
        $this->actingAs($this->admin)->patch("/admin/content-pages/{$page->id}/toggle-published")->assertRedirect();
        $this->getJson('/api/pages/charter')->assertOk();
    }

    public function test_extra_blank_lines_from_the_editor_are_kept_as_space(): void
    {
        $pages = app(ContentPages::class);
        $this->assertSame("<ul><li>a</li></ul>\n<p>b</p>", $pages->html("- a\nb"));
        $this->assertSame("<ul><li>a</li></ul>\n<p>b</p>", $pages->html("- a\n\nb"));
        $this->assertSame("<ul><li>a</li></ul>\n<p><br></p>\n<p>b</p>", $pages->html("- a\n\n\nb"));
        $this->assertSame("<p>a</p>\n<p><br></p><p><br></p>\n<p>b</p>", $pages->html("a\n\n \n\nb"));
    }

    public function test_the_toolbar_formats_become_safe_html(): void
    {
        $pages = app(ContentPages::class);
        $this->assertSame('<p><strong>b</strong> <em>i</em> <u>u</u></p>', $pages->html('**b** *i* __u__'));
        $this->assertSame('<p><strong><em>both</em></strong></p>', $pages->html('***both***'));
        $this->assertSame('<p><u><strong>x</strong></u></p>', $pages->html('__**x**__'));
        // Not formatting: a lone star, a star in a field name, an address with underscores.
        $this->assertSame('<p>First Name *</p>', $pages->html('First Name *'));
        $this->assertSame('<p>2 * 3 * 4</p>', $pages->html('2 * 3 * 4'));
        $this->assertStringContainsString('href="https://a.test/x__y__z"', $pages->html('https://a.test/x__y__z'));
    }

    public function test_the_editor_gives_every_text_a_toolbar_and_pictures_their_place(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        PageBanner::create(['page_key' => 'freight-packaging', 'page_name' => 'Freight Packaging', 'banner_heading' => 'Banner words', 'banner_image' => 'banners/fp.jpg', 'is_active' => true]);
        $page = ContentPage::where('slug', 'freight-packaging')->firstOrFail();

        $html = $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $page))->assertOk()->getContent();

        foreach (['section.body', 'section.note', 'item.text', 'page.summary'] as $field) {
            $this->assertStringContainsString('x-rich="'.$field.'"', $html);
            $this->assertStringNotContainsString('<textarea x-model="'.$field.'"', $html);
        }
        $this->assertStringContainsString('picturesFor(item)', $html);
        $this->assertStringContainsString('Banner words', $html, 'the page says when Page Banners decides the top text');

        // Each tip with pictures keeps them in a section the editor shows on the tip.
        $tips = $page->sections()->where('key', 'tips')->first()->items;
        foreach (['cargo-dimensions', 'sturdy-packing', 'tape-gun', 'dangerous-goods'] as $slug) {
            $this->assertContains($slug, array_column($tips, 'slug'));
            $this->assertNotEmpty($page->sections()->where('key', 'pictures-'.$slug)->first()->items);
        }
    }

    public function test_live_lists_show_their_entries_in_the_page_editor(): void
    {
        Storage::fake('public');
        $this->artisan('content:pages')->assertSuccessful();
        $career = Career::create(['title' => 'Cabin Crew', 'slug' => 'cabin-crew', 'is_active' => true]);
        $feature = WhyFlyFeature::create(['title' => 'Trusted Routes', 'description' => '<p>Safe</p>', 'is_active' => true]);
        $milestone = OurJourneyMilestone::create(['year' => '1970', 'title' => 'First Flight', 'description' => 'x', 'image' => '/assets/j.png', 'is_active' => true]);
        $this->artisan('content:pages')->assertSuccessful();

        // The About photo goes on the entry once, and a picture the client sets stays.
        $this->assertStringStartsWith('/storage/content/seed/about-new/', $feature->fresh()->icon_image);
        $feature->update(['icon_image' => '/storage/why_fly/mine.png']);
        $this->artisan('content:pages')->assertSuccessful();
        $this->assertSame('/storage/why_fly/mine.png', $feature->fresh()->icon_image);

        $feeds = app(FeedEntries::class)->all();
        foreach (ContentPages::FEEDS as $feed => $meta) {
            $this->assertArrayHasKey($feed, $feeds, $feed);
        }
        $this->assertSame('Cabin Crew', $feeds['careers']['rows'][0]['title']);
        $this->assertStringEndsWith('/careers/'.$career->id.'/edit', $feeds['careers']['rows'][0]['edit']);
        $this->assertSame(url('/assets/j.png'), $feeds['our-journey']['rows'][0]['image']);
        $this->assertStringContainsString('/milestones/'.$milestone->id.'/edit', $feeds['our-journey']['rows'][0]['edit']);
        $this->assertSame(url('/storage/why_fly/mine.png'), $feeds['why-fly']['rows'][0]['image']);

        foreach (['about-new', 'career'] as $slug) {
            $html = $this->actingAs($this->admin)->get(route('admin.content-pages.edit', ContentPage::where('slug', $slug)->first()))->assertOk()->getContent();
            $this->assertStringContainsString('feedEntries[section.feed].rows', $html);
            $this->assertStringContainsString('Cabin Crew', $html);
        }
    }

    public function test_a_pdf_for_a_link_is_put_on_our_server_with_its_full_address(): void
    {
        Storage::fake('public');
        $pdf = fn () => ['file' => UploadedFile::fake()->create('poster.pdf', 20, 'application/pdf')];

        $url = $this->actingAs($this->admin)->postJson('/admin/content-pages/upload-pdf', $pdf() + ['folder' => 'files'])->assertOk()->json('url');
        $this->assertStringStartsWith(asset('storage/content/files/'), $url);
        Storage::disk('public')->assertExists(substr($url, strlen(asset('storage/'))));

        $this->assertStringStartsWith('/storage/legal/', $this->actingAs($this->admin)->postJson('/admin/content-pages/upload-pdf', $pdf())->json('url'));
        $this->actingAs($this->admin)->postJson('/admin/content-pages/upload-pdf', $pdf() + ['folder' => '../secret'])->assertStatus(422);
        $this->actingAs($this->admin)->postJson('/admin/content-pages/upload-pdf', ['file' => UploadedFile::fake()->image('x.jpg')] + ['folder' => 'files'])->assertStatus(422);
    }

    public function test_the_admin_uploads_a_picture_and_creates_a_page(): void
    {
        Storage::fake('public');
        $res = $this->actingAs($this->admin)->post('/admin/content-pages/upload-image', ['file' => UploadedFile::fake()->image('lounge.jpg', 800, 400)], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith('content/pages/', $res->json('path'));
        Storage::disk('public')->assertExists($res->json('path'));
        $this->actingAs($this->admin)->post('/admin/content-pages/upload-image', ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);

        $this->actingAs($this->admin)->post('/admin/content-pages', ['title' => 'Cyclone Updates', 'group' => 'pages', 'path' => '/cyclone'])->assertRedirect();
        $page = ContentPage::where('slug', 'cyclone-updates')->firstOrFail();
        $this->assertFalse($page->is_published, 'a new page starts hidden');
        $this->getJson('/api/pages/cyclone-updates')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/content-pages', ['title' => 'Cyclone Updates', 'group' => 'pages'])->assertSessionHasErrors('slug');
    }

    public function test_the_dashboard_shows_the_pages_the_client_can_edit(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        ContentPage::where('slug', 'acmi')->update(['is_published' => false]);

        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()
            ->assertSee('Website & App Pages', false)
            ->assertSee('Manage all pages')
            ->assertSee('Recently edited')
            ->assertSee(route('admin.content-pages.index'), false)
            ->assertSee('Hidden');
    }

    public function test_the_admin_pages_need_a_login(): void
    {
        $this->get('/admin/content-pages')->assertRedirect();
        $this->post('/admin/content-pages/upload-image')->assertRedirect();
    }

    public function test_the_pages_overview_and_each_shared_list_point_at_each_other(): void
    {
        $this->artisan('content:pages');

        $this->actingAs($this->admin)->get('/admin/content-pages')
            ->assertOk()->assertSee('Also shows:')->assertSee('Our Fleet');

        $this->actingAs($this->admin)->get('/admin/team-members')
            ->assertOk()->assertSee('This list is part of the pages')->assertSee('Our Team');
    }

    public function test_each_destination_page_is_listed_under_destinations_with_its_banner_and_content(): void
    {
        $this->artisan('content:pages');
        $majuro = Destination::create(['name' => 'Majuro', 'slug' => 'majuro', 'country' => 'Marshall Islands', 'is_active' => true]);

        $this->actingAs($this->admin)->get('/admin/content-pages')->assertOk()
            ->assertSeeInOrder(['Destinations', 'Each destination', 'Majuro', '/destinations/majuro', 'Freight'])
            ->assertSee(route('admin.banners.destination.edit', $majuro), false);

        $this->actingAs($this->admin)->get(route('admin.destinations.edit', $majuro))->assertOk()
            ->assertSee('id="top-banner"', false)->assertSee('id="banner-text"', false)
            ->assertSee('/destinations/majuro');
    }

    public function test_each_destination_page_has_a_banner_like_every_other_page(): void
    {
        PageBanner::create(['page_key' => 'destinations', 'page_name' => 'Destinations', 'banner_heading' => 'Destinations', 'banner_image' => '/storage/banners/d.jpg', 'sort_order' => 7, 'is_active' => true]);
        $majuro = Destination::create(['name' => 'Majuro', 'slug' => 'majuro', 'country' => 'Marshall Islands', 'is_active' => true,
            'banner_text' => 'Lagoon life', 'banner_image' => 'destinations/banners/majuro.png']);

        $banner = PageBanner::where('page_key', 'destination-majuro')->firstOrFail();
        $this->assertSame(['Destinations › Majuro', '/destinations/majuro', 'Majuro', 'Lagoon life', '/storage/destinations/banners/majuro.png', 7, true],
            [$banner->page_name, $banner->page_route, $banner->banner_heading, $banner->banner_description, $banner->banner_image, $banner->sort_order, $banner->is_active]);

        $this->actingAs($this->admin)->get('/admin/banners')->assertOk()
            ->assertSee('Route: /destinations/majuro')->assertSee(route('admin.banners.edit', $banner), false);
        $this->actingAs($this->admin)->get(route('admin.banners.destination.edit', $majuro))->assertRedirect(route('admin.banners.edit', $banner));

        // Saved under Banners & Hero Images: the destination's page shows it.
        Storage::fake('public');
        $this->actingAs($this->admin)->put(route('admin.banners.update', $banner), [
            'page_key' => 'typed-over', 'page_name' => 'Destinations › Majuro', 'page_route' => '/somewhere',
            'banner_heading' => 'Majuro Atoll', 'banner_description' => '<p>Blue <b>lagoon</b></p>', 'is_active' => 1,
            'banner_image_file' => UploadedFile::fake()->image('plane.jpg', 1920, 600),
        ])->assertRedirect();

        $majuro->refresh();
        $banner->refresh();
        $this->assertSame(['Majuro Atoll', 'majuro', 'Blue lagoon'], [$majuro->name, $majuro->slug, $majuro->banner_text]);
        $this->assertSame($banner->banner_image, $majuro->banner_image);
        $this->assertStringStartsWith('/storage/banners/', $majuro->banner_image);
        $this->assertSame(['destination-majuro', '/destinations/majuro'], [$banner->page_key, $banner->page_route]);
        $this->getJson('/api/destinations/majuro')->assertOk()
            ->assertJsonPath('data.name', 'Majuro Atoll')->assertJsonPath('data.banner_text', 'Blue lagoon')
            ->assertJsonPath('data.banner_image', url($banner->banner_image));

        // Saved in the destination's editor: the banner follows.
        $majuro->update(['banner_text' => 'Reef dives', 'banner_image' => 'https://example.test/new.jpg']);
        $this->assertSame(['Reef dives', 'https://example.test/new.jpg'], [$banner->fresh()->banner_description, $banner->fresh()->banner_image]);
        $this->assertSame(1, PageBanner::where('page_key', 'like', 'destination-%')->count());

        $majuro->delete();
        $this->assertNull(PageBanner::where('page_key', 'destination-majuro')->first());
    }

    public function test_a_lists_screens_open_inside_the_page_editor_and_stay_there_after_saving(): void
    {
        $member = TeamMember::create(['name' => 'Pat', 'role' => 'Pilot', 'is_active' => true, 'sort_order' => 1]);

        $this->actingAs($this->admin)->get('/admin/team-members?embed=1')
            ->assertOk()->assertSee('data-embed-hide', false)->assertDontSee('This list is part of the pages');

        $response = $this->actingAs($this->admin)->patch('/admin/team-members/'.$member->id.'/toggle-active', ['embed' => 1]);
        if ($response->isRedirect()) {
            $this->assertStringContainsString('embed=1', $response->headers->get('Location'));
        }

        $this->actingAs($this->admin)->getJson('/admin/content-pages/feed-entries')
            ->assertOk()->assertJsonPath('team.rows.0.title', 'Pat');
    }

    public function test_a_pages_lists_are_open_below_the_page_settings(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $fleet = ContentPage::where('slug', 'our-fleet')->first();

        $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $fleet))
            ->assertOk()
            ->assertSeeInOrder(['>Page</h2>', 'Lists on this page', 'Aircraft Fleet', 'data-list-frame', 'embed=1', '>Sections '], false)
            ->assertDontSee('Manage Aircraft Fleet');
    }

    public function test_the_page_editor_opens_the_pages_banner_or_creates_it(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $minors = ContentPage::where('slug', 'unaccompanied-minors')->first();

        $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $minors))
            ->assertOk()->assertSee('Create banner')->assertSee('page_key=unaccompanied-minors', false);

        $banner = PageBanner::create([
            'page_key' => 'unaccompanied-minors',
            'page_name' => 'Unaccompanied Minors',
            'banner_image' => '/storage/banners/um.jpg',
            'banner_heading' => 'Unaccompanied Minors',
        ]);

        $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $minors))
            ->assertOk()->assertSee('Edit banner (picture, title, line)')->assertSee(json_encode(route('admin.banners.edit', $banner)), false)
            ->assertDontSee('Create banner');

        $this->actingAs($this->admin)->get(route('admin.banners.create', ['page_key' => 'dangerous-goods', 'page_name' => 'Dangerous Goods']))
            ->assertOk()->assertSee('value="dangerous-goods"', false);
    }

    public function test_everything_a_visitor_reads_is_managed_from_the_pages_overview(): void
    {
        $this->artisan('content:pages');

        $this->actingAs($this->admin)->get('/admin/content-pages')
            ->assertOk()->assertSee('Other pages')->assertSee('Agency Resources')->assertSee('Gallery')
            ->assertDontSee('Page Content Library')->assertSee('News &amp; Blog Posts', false);

        $destinations = ContentPage::where('slug', 'destinations')->first();
        $this->actingAs($this->admin)->get('/admin/content-pages/'.$destinations->id.'/edit')
            ->assertOk()->assertSeeInOrder(['Lists on this page', 'Destinations', 'data-list-frame'], false);

        $this->actingAs($this->admin)->get('/admin/agency-resources')
            ->assertOk()->assertSee('Website &amp; App Pages', false);
    }

    public function test_a_page_made_of_a_list_is_edited_like_any_other_page(): void
    {
        $this->artisan('content:pages');
        $this->actingAs($this->admin)->get('/admin/content-pages')->assertSee('/admin/content-pages/lists/gallery', false);

        foreach (array_keys(PageUsage::LIST_PAGES) as $key) {
            $this->actingAs($this->admin)->get('/admin/content-pages/lists/'.$key)
                ->assertOk()->assertSee('Website &amp; App Pages', false)->assertSee('Manage all')->assertSee('savePanel()', false);
            $html = $this->actingAs($this->admin)->get('/admin/content-pages/lists/'.$key)->getContent();
            $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), 'unbalanced divs on '.$key);
        }
        $this->actingAs($this->admin)->get('/admin/content-pages/lists/nope')->assertNotFound();
    }

    public function test_the_services_page_has_its_banner_service_cards_and_quick_links_to_edit(): void
    {
        $service = AirlineService::create(['title' => 'Cargo & Freight', 'slug' => 'cargo', 'type' => 'cargo', 'description' => 'Freight.', 'image' => 'https://example.com/cargo.jpg', 'is_active' => true, 'sort_order' => 1]);
        $this->artisan('content:pages');
        $page = ContentPage::where('slug', 'services')->firstOrFail();

        $this->actingAs($this->admin)->get('/admin/content-pages')->assertSee('/admin/content-pages/'.$page->id.'/edit', false);
        $this->actingAs($this->admin)->get('/admin/content-pages/lists/services')->assertRedirect('/admin/content-pages/'.$page->id.'/edit');
        $this->actingAs($this->admin)->get('/admin/content-pages/'.$page->id.'/edit')->assertOk()
            ->assertSee('Top banner')->assertSee('Service cards')->assertSee('admin\\/services\\/'.$service->id.'\\/edit', false)->assertSee('Quick Links')->assertSee('Before you fly');

        // The quick links edited on the page are the ones the website and the app get.
        $data = app(ContentPages::class)->export($page);
        foreach ($data['sections'] as &$section) {
            if ($section['key'] === 'quick-links') {
                $section['items'][0]['title'] = 'Check in online';
            }
        }
        app(ContentPages::class)->save($page, $data, $this->admin->id);
        $links = $this->getJson('/api/services')->assertOk()->json('quick_links');
        $this->assertSame('Check in online', $links[0]['title']);
        $this->assertSame('/travel-info/before-you-fly', $links[0]['link']);
        $this->assertStringContainsString('/storage/', $links[0]['image']);
        $this->assertSame('https://example.com/cargo.jpg', $this->getJson('/api/services')->json('data.0.image'));
    }

    public function test_the_overview_is_laid_out_like_the_website_menu(): void
    {
        $this->artisan('content:pages');
        $html = $this->actingAs($this->admin)->get('/admin/content-pages')->assertOk()->getContent();

        foreach (['About Us', 'Agents', 'Destinations', 'Freight', 'Services', 'Travel Info', 'Before You Fly', 'Other pages'] as $heading) {
            $this->assertStringContainsString($heading, $html);
        }
        // every page appears somewhere: in the menu or under "Other pages"
        foreach (ContentPage::pluck('slug') as $slug) {
            $this->assertStringContainsString('/admin/content-pages/'.ContentPage::where('slug', $slug)->value('id').'/edit', $html, $slug);
        }
        $this->assertStringContainsString('lists/testimonials', $html);
        $this->assertSame(substr_count($html, '<tr'), substr_count($html, '</tr>'));
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
        $this->actingAs($this->admin)->get('/admin/content-pages?q=baggage')->assertOk()->assertSee('Baggage')->assertSee('pagesFilter(', false)->assertSee('data-text=', false);
    }

    public function test_a_page_only_opens_the_list_it_shows(): void
    {
        $this->artisan('content:pages');
        $feeds = app(FeedEntries::class)->all();
        $this->assertStringContainsString('only=enhance', $feeds['enhance-journey']['manage']);
        $this->assertStringContainsString('only=milestones', $feeds['our-journey']['manage']);
        $this->assertStringContainsString('only=dangerous-goods', $feeds['dangerous-goods']['manage']);

        $enhance = $this->actingAs($this->admin)->get('/admin/journey?embed=1&only=enhance')->assertOk();
        $enhance->assertSee('Enhance Your Journey Cards')->assertDontSee('Our Journey Timeline Milestones');
        $milestones = $this->actingAs($this->admin)->get('/admin/journey?embed=1&only=milestones')->assertOk();
        $milestones->assertSee('Our Journey Timeline Milestones')->assertDontSee('Enhance Your Journey Cards (');
        $this->actingAs($this->admin)->get('/admin/journey')->assertSee('Our Journey Timeline Milestones')->assertSee('Enhance Your Journey Cards');

        $travel = $this->actingAs($this->admin)->get('/admin/travel-info?only=cards')->assertOk();
        $travel->assertSee('Helpful Information For Your Journey Cards')->assertDontSee('Airport Check-In Times Timetable')->assertDontSee('Dangerous Goods Classifications');
        $this->assertStringNotContainsString('/legal-documents"', $feeds['terms-of-use']['manage']);

        $r = $this->actingAs($this->admin)->from('/admin/journey?embed=1&only=enhance')->post('/admin/journey/update-headings', ['embed' => 1, 'only' => 'enhance', 'our_journey_heading' => 'x', 'enhance_journey_heading' => 'y', 'enhance_journey_subheading' => 'z']);
        $this->assertStringContainsString('only=enhance', (string) $r->headers->get('Location'));
    }

    public function test_pasted_bullet_signs_become_lists(): void
    {
        $html = app(ContentPages::class)->html("Bring:\n• a passport\n◦ a visa\n▪a ticket\n\n-not a list\n1.5 kg is not a number list");
        $this->assertStringContainsString('<ul><li>a passport</li><li>a visa</li><li>a ticket</li></ul>', $html);
        $this->assertStringContainsString('<p>-not a list<br>1.5 kg is not a number list</p>', $html);
    }

    public function test_the_parts_of_a_legal_document_are_edited_and_saved_inside_its_page(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $doc = LegalDocument::create([
            'slug' => 'terms-of-use', 'title' => 'Terms of Use', 'is_active' => true, 'contact_email' => 'old@naoeroairlines.com',
            'sections' => [['heading' => 'Use of this site', 'content' => 'Be kind.'], ['heading' => 'Old part', 'content' => 'Gone soon.']],
        ]);
        $page = ContentPage::where('slug', 'terms-of-use')->firstOrFail();

        $html = $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $page))->assertOk()->getContent();
        $this->assertStringContainsString('Use of this site', $html);
        $this->assertStringContainsString('legal[section.feed].sections', $html);

        $data = app(ContentPages::class)->export($page);
        $legal = ['terms-of-use' => [
            'pdf_url' => '/storage/legal/terms.pdf', 'contact_email' => 'legal@naoeroairlines.com',
            'sections' => [['heading' => 'Use of this site', 'content' => "Be kind.\n- no spam\n- no scraping"], ['heading' => '', 'content' => '']],
        ]];
        $this->actingAs($this->admin)->put("/admin/content-pages/{$page->id}", ['version' => $page->version, 'page_json' => json_encode($data), 'legal_json' => json_encode($legal)])
            ->assertRedirect("/admin/content-pages/{$page->id}/edit")->assertSessionHas('success');

        $doc = $doc->fresh();
        $this->assertSame([['heading' => 'Use of this site', 'content' => "Be kind.\n- no spam\n- no scraping"]], $doc->sections);
        $this->assertSame('/storage/legal/terms.pdf', $doc->pdf_url);
        $this->assertSame('legal@naoeroairlines.com', $doc->contact_email);

        // A wrong email stops the whole save, the page included.
        $page = $page->fresh();
        $legal['terms-of-use']['contact_email'] = 'not-an-email';
        $data['sections'][0]['heading'] = 'Changed';
        $this->actingAs($this->admin)->put("/admin/content-pages/{$page->id}", ['version' => $page->version, 'page_json' => json_encode($data), 'legal_json' => json_encode($legal)])
            ->assertSessionHas('error');
        $this->assertSame('legal@naoeroairlines.com', $doc->fresh()->contact_email);
        $this->assertNotSame('Changed', $page->fresh()->sections->first()->heading);

        // Only legal documents can be changed this way.
        $this->actingAs($this->admin)->put("/admin/content-pages/{$page->id}", ['version' => $page->version, 'page_json' => json_encode($data), 'legal_json' => json_encode(['careers' => ['sections' => []]])])
            ->assertSessionHas('error');
    }

    public function test_the_legal_editor_shows_only_what_the_website_shows(): void
    {
        Storage::fake('public');
        $privacy = LegalDocument::create(['slug' => 'privacy-policy', 'title' => 'Privacy Policy', 'is_active' => true, 'content' => '<h2>1. Intro</h2>', 'sections' => [['heading' => 'Stale', 'content' => 'x']]]);
        $terms = LegalDocument::create(['slug' => 'terms-of-use', 'title' => 'Terms of Use', 'is_active' => true, 'content' => '<p>Unused body</p>', 'sections' => [['heading' => 'Part one', 'content' => 'x']]]);
        $banner = PageBanner::create(['page_key' => 'privacy-policy', 'page_name' => 'Privacy Policy', 'banner_heading' => 'Privacy Policy', 'banner_image' => '/storage/banners/old.jpg', 'is_active' => true]);

        $html = $this->actingAs($this->admin)->get(route('admin.legal-documents.edit', $privacy))->assertOk()->getContent();
        $this->assertStringContainsString('Document text', $html);
        $this->assertStringNotContainsString('Parts of the document', $html);

        $html = $this->actingAs($this->admin)->get(route('admin.legal-documents.edit', $terms))->assertOk()->getContent();
        $this->assertStringContainsString('Parts of the document', $html);
        $this->assertStringNotContainsString('Unused body', $html);

        // The banner picture is changed right here, on the page's banner.
        $this->actingAs($this->admin)->put(route('admin.legal-documents.update', $privacy), [
            'title' => 'Privacy Policy', 'content' => '<h2>1. Intro</h2>', 'is_active' => '1',
            'banner_file' => UploadedFile::fake()->image('new.jpg', 1920, 600),
        ])->assertRedirect();
        $this->assertStringStartsWith('/storage/banners/', $banner->fresh()->banner_image);
        $this->assertNotSame('/storage/banners/old.jpg', $banner->fresh()->banner_image);
        $this->assertSame([['heading' => 'Stale', 'content' => 'x']], $privacy->fresh()->sections, 'parts the editor does not show are kept');

        // Removing every part empties the document.
        $this->actingAs($this->admin)->put(route('admin.legal-documents.update', $terms), ['title' => 'Terms of Use', 'sections_shown' => '1', 'is_active' => '1'])->assertRedirect();
        $this->assertSame([], $terms->fresh()->sections);
        $this->assertSame('<p>Unused body</p>', $terms->fresh()->content);
    }

    public function test_the_header_and_footer_menus_open_in_the_menu_editor(): void
    {
        $this->artisan('content:pages')->assertSuccessful();
        $header = ContentPage::where('slug', 'header')->firstOrFail();
        $footer = ContentPage::where('slug', 'footer')->firstOrFail();

        $html = $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $header))->assertOk()->getContent();
        $this->assertStringContainsString('menuBuilder(true)', $html);
        $this->assertStringContainsString('<datalist id="menu-addresses">', $html);
        $this->assertStringContainsString('value="/acmi"', $html, 'pages can be picked as addresses');
        if (env('DUMP_MENU_EDITOR')) {
            file_put_contents(storage_path('menu-editor.html'), $html);
        }

        $html = $this->actingAs($this->admin)->get(route('admin.content-pages.edit', $footer))->assertOk()->getContent();
        $this->assertStringContainsString('menuBuilder(false)', $html);
        if (env('DUMP_MENU_EDITOR')) {
            file_put_contents(storage_path('footer-editor.html'), $html);
        }
    }
}
