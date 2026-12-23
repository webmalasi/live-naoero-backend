<?php

namespace Tests\Feature\Admin;

use App\Models\AgencyContact;
use App\Models\FlightSchedule;
use App\Models\GalleryItem;
use App\Models\NewsletterSubscriber;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdditionalCmsAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Super Admin']);
        $this->admin = User::create([
            'name' => 'Admin Controller',
            'email' => 'admin@naoeroairlines.com',
            'password' => bcrypt('password'),
            'status' => 'active',
        ]);
        $this->admin->assignRole($role);
    }

    public function test_agency_crud_operations()
    {
        // Index
        $response = $this->actingAs($this->admin)->get(route('admin.agencies.index'));
        $response->assertStatus(200);

        // Store
        $storeRes = $this->actingAs($this->admin)->post(route('admin.agencies.store'), [
            'country' => 'Fiji',
            'flag' => '🇫🇯',
            'name' => 'Suva Ticketing Office',
            'address' => 'Victoria Parade, Suva, Fiji',
            'phones' => "+679 331 2233\n+679 331 2234",
            'emails' => "suva@naoeroairlines.com\nhelp@naoeroairlines.com",
            'website' => 'https://www.naoeroairlines.com',
            'is_active' => '1',
            'sort_order' => 2,
        ]);
        $storeRes->assertRedirect(route('admin.agencies.index'));
        $this->assertDatabaseHas('agency_contacts', ['name' => 'Suva Ticketing Office', 'country' => 'Fiji']);

        $agency = AgencyContact::first();

        // Edit & Update
        $updateRes = $this->actingAs($this->admin)->put(route('admin.agencies.update', $agency), [
            'country' => 'Fiji Islands',
            'name' => 'Suva PSA Main Office',
            'is_active' => '1',
        ]);
        $updateRes->assertRedirect(route('admin.agencies.index'));
        $this->assertDatabaseHas('agency_contacts', ['name' => 'Suva PSA Main Office', 'country' => 'Fiji Islands']);

        // Toggle Active
        $toggleRes = $this->actingAs($this->admin)->patch(route('admin.agencies.toggle-active', $agency));
        $toggleRes->assertRedirect();
        $this->assertEquals(false, $agency->fresh()->is_active);

        // Delete
        $deleteRes = $this->actingAs($this->admin)->delete(route('admin.agencies.destroy', $agency));
        $deleteRes->assertRedirect(route('admin.agencies.index'));
        $this->assertDatabaseMissing('agency_contacts', ['id' => $agency->id]);
    }

    public function test_the_agency_resources_picture_is_set_and_removed_in_the_admin(): void
    {
        Storage::fake('public');
        $this->getJson('/api/agency-resources')->assertOk()->assertJsonPath('image', null);
        $this->actingAs($this->admin)->get(route('admin.agency-resources.index'))->assertOk()->assertSee('Picture Beside the Introduction');

        $this->actingAs($this->admin)->post(route('admin.agency-resources.update-headings'), [
            'agency_resources_heading' => 'Agency Resources', 'agency_resources_intro' => 'For agents.',
            'agency_resources_image_file' => UploadedFile::fake()->image('policies.jpg', 1600, 1000),
        ])->assertRedirect();

        $image = $this->getJson('/api/agency-resources')->assertOk()->assertJsonPath('intro', 'For agents.')->json('image');
        $this->assertStringContainsString('/storage/agency-resources/', $image);
        Storage::disk('public')->assertExists(str($image)->after('/storage/')->toString());

        // Saving the text alone keeps the picture; ticking remove clears it.
        $this->actingAs($this->admin)->post(route('admin.agency-resources.update-headings'), ['agency_resources_heading' => 'Agency Resources']);
        $this->assertSame($image, $this->getJson('/api/agency-resources')->json('image'));
        $this->actingAs($this->admin)->post(route('admin.agency-resources.update-headings'), ['agency_resources_heading' => 'Agency Resources', 'remove_agency_resources_image' => '1']);
        $this->getJson('/api/agency-resources')->assertJsonPath('image', null);
    }

    public function test_flight_network_has_a_page_for_the_current_schedule_and_its_pdf(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin)->get(route('admin.schedules.current'))->assertRedirect(route('admin.schedules.create'));

        FlightSchedule::create(['title' => 'Old season', 'period' => '2025', 'is_active' => false, 'sort_order' => 0]);
        $current = FlightSchedule::create(['title' => 'NS26-27', 'period' => '2026', 'file_url' => 'https://example.com/old.pdf', 'is_active' => true, 'sort_order' => 1]);

        $this->get(route('admin.schedules.current'))->assertOk()
            ->assertSee('Flight Schedule &amp; PDF', false)->assertSee('timetableEditor(', false)
            ->assertSee(route('admin.schedules.update', $current), false);

        $this->put(route('admin.schedules.update', $current), [
            'title' => 'NS26-27', 'period' => '2026', 'is_active' => '1', 'return_to' => 'current',
            'file_url' => 'https://example.com/old.pdf', 'file' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
        ])->assertRedirect(route('admin.schedules.current'));

        $this->assertStringContainsString('/storage/schedules/', $current->fresh()->download_url, 'the uploaded PDF replaces the old link');
    }

    public function test_the_blog_archive_lists_one_months_posts(): void
    {
        foreach (['October post' => '2025-10-14', 'May post' => '2025-05-02'] as $title => $date) {
            Post::create(['title' => $title, 'slug' => str($title)->slug(), 'type' => 'blog', 'content' => 'Text', 'is_published' => true, 'published_at' => $date]);
        }

        $this->getJson('/api/blogs?month='.urlencode('October 2025'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'October post');
        $this->getJson('/api/blogs?month=2025-05')->assertOk()->assertJsonPath('data.0.title', 'May post');
        $this->getJson('/api/blogs?month=nonsense')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_schedule_keeps_its_timetable_and_the_website_gets_it(): void
    {
        $schedule = FlightSchedule::create(['title' => 'NS26-27', 'period' => '02 November 2026 - 01 March 2027', 'is_active' => true]);
        $this->actingAs($this->admin)->get(route('admin.schedules.edit', $schedule))
            ->assertOk()->assertSee('timetableEditor(', false)->assertSee('Weekly additional connections');

        $timetable = [
            'flights' => [
                ['day' => 'thursday', 'flight' => 'on041', 'markers' => ['red', 'pink'], 'from' => 'Brisbane', 'departs' => '2030', 'to' => 'Naoero', 'arrives' => '0425', 'next_day' => true, 'arrival_day' => 'FRIDAY', 'gap' => true, '_id' => 4],
                ['day' => '', 'flight' => '', 'from' => '', 'to' => ''],
            ],
            'notes' => ['NB: ON123 IS AN AIR KIRIBATI SERVICE', '  '],
            'connections' => [['marker' => 'blue', 'flights' => 'ON-020->001', 'route' => 'Suva -> Brisbane (via Naoero)', 'timing' => 'Fri / Weekly', 'note' => 'A Naoero visa may be required.']],
            'published' => '02 NOV 2026',
        ];
        $this->actingAs($this->admin)->put(route('admin.schedules.update', $schedule), [
            'title' => 'NS26-27', 'period' => '02 November 2026 - 01 March 2027', 'is_active' => '1',
            'timetable' => json_encode($timetable),
        ])->assertRedirect(route('admin.schedules.index'));

        $saved = $schedule->fresh()->timetable;
        $this->assertCount(1, $saved['flights'], 'an empty row is dropped');
        $this->assertSame(['day' => 'THURSDAY', 'flight' => 'ON041', 'markers' => ['red'], 'from' => 'Brisbane', 'departs' => '2030', 'to' => 'Naoero', 'arrives' => '0425', 'next_day' => true, 'arrival_day' => 'FRIDAY', 'gap' => true], $saved['flights'][0]);
        $this->assertSame(['NB: ON123 IS AN AIR KIRIBATI SERVICE'], $saved['notes']);
        $this->assertSame('ON-020→001', $saved['connections'][0]['flights']);
        $this->assertSame('Suva → Brisbane (via Naoero)', $saved['connections'][0]['route']);

        // A save from a form without the timetable keeps it.
        $this->actingAs($this->admin)->put(route('admin.schedules.update', $schedule), ['title' => 'NS26-27 v2', 'period' => 'Summer', 'is_active' => '1']);
        $this->assertCount(1, $schedule->fresh()->timetable['flights']);

        $api = $this->getJson('/api/flight-schedules')->assertOk()->json('data.0.timetable');
        $this->assertSame('ON041', $api['flights'][0]['flight']);
        $this->assertSame('02 NOV 2026', $api['published']);
    }

    public function test_schedule_crud_operations()
    {
        Storage::fake('public');

        // Index
        $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertStatus(200);

        $file = UploadedFile::fake()->create('summer_timetable.pdf', 1000, 'application/pdf');

        // Store
        $storeRes = $this->actingAs($this->admin)->post(route('admin.schedules.store'), [
            'title' => 'Island Hopper Timetable',
            'period' => 'Nov 2026 - Mar 2027',
            'route' => 'Brisbane - Nauru - Majuro',
            'file' => $file,
            'is_active' => '1',
            'sort_order' => 1,
        ]);
        $storeRes->assertRedirect(route('admin.schedules.index'));
        $this->assertDatabaseHas('flight_schedules', ['title' => 'Island Hopper Timetable']);

        $schedule = FlightSchedule::first();

        // Update
        $updateRes = $this->actingAs($this->admin)->put(route('admin.schedules.update', $schedule), [
            'title' => 'Island Hopper Timetable Revised',
            'period' => 'Nov 2026 - Apr 2027',
            'is_active' => '1',
        ]);
        $updateRes->assertRedirect(route('admin.schedules.index'));
        $this->assertDatabaseHas('flight_schedules', ['title' => 'Island Hopper Timetable Revised']);

        // Destroy
        $this->actingAs($this->admin)->delete(route('admin.schedules.destroy', $schedule))
            ->assertRedirect(route('admin.schedules.index'));
        $this->assertDatabaseMissing('flight_schedules', ['id' => $schedule->id]);
    }

    public function test_gallery_crud_operations()
    {
        Storage::fake('public');

        // Index
        $this->actingAs($this->admin)->get(route('admin.gallery.index'))->assertStatus(200);

        $image = UploadedFile::fake()->image('cabin_interior.jpg', 800, 600);

        // Store
        $storeRes = $this->actingAs($this->admin)->post(route('admin.gallery.store'), [
            'title' => 'Modern Business Class Cabin',
            'destination' => 'Nauru',
            'category' => 'Onboard',
            'image_file' => $image,
            'is_active' => '1',
            'sort_order' => 1,
        ]);
        $storeRes->assertRedirect(route('admin.gallery.index'));
        $this->assertDatabaseHas('gallery_items', ['title' => 'Modern Business Class Cabin']);

        $item = GalleryItem::first();

        // Update
        $this->actingAs($this->admin)->put(route('admin.gallery.update', $item), [
            'title' => 'Modern Business Class Cabin Deluxe',
            'category' => 'Onboard Experience',
            'is_active' => '1',
        ])->assertRedirect(route('admin.gallery.index'));
        $this->assertDatabaseHas('gallery_items', ['title' => 'Modern Business Class Cabin Deluxe']);

        // Destroy
        $this->actingAs($this->admin)->delete(route('admin.gallery.destroy', $item))
            ->assertRedirect(route('admin.gallery.index'));
        $this->assertDatabaseMissing('gallery_items', ['id' => $item->id]);
    }

    public function test_newsletter_subscriber_management()
    {
        $subscriber = NewsletterSubscriber::create([
            'email' => 'flyer@pacific.com',
            'source' => 'web_popup',
            'is_active' => true,
        ]);

        // Index
        $this->actingAs($this->admin)->get(route('admin.newsletter.index'))->assertStatus(200);

        // Toggle status
        $this->actingAs($this->admin)->patch(route('admin.newsletter.toggle-status', $subscriber))
            ->assertRedirect();
        $this->assertEquals(false, $subscriber->fresh()->is_active);

        // Export CSV
        $export = $this->actingAs($this->admin)->get(route('admin.newsletter.export'));
        $export->assertStatus(200);
        $this->assertStringContainsString('text/csv', $export->headers->get('content-type'));

        // Destroy
        $this->actingAs($this->admin)->delete(route('admin.newsletter.destroy', $subscriber))
            ->assertRedirect(route('admin.newsletter.index'));
        $this->assertDatabaseMissing('newsletter_subscribers', ['id' => $subscriber->id]);
    }
}
