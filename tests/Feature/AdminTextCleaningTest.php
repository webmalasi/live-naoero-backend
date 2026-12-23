<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Faq;
use App\Models\LegalDocument;
use App\Models\PageBanner;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * HTML from the admin panel's editor never reaches a field the website and
 * the app show as plain words or marked text.
 */
class AdminTextCleaningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_banner_description_is_saved_as_plain_words(): void
    {
        $banner = PageBanner::create([
            'page_key' => 'freight-packaging',
            'page_name' => 'Freight Packaging',
            'banner_image' => '/storage/banners/a.jpg',
            'banner_heading' => 'Freight Packaging',
            'banner_description' => '<p>Everything you need to know about packing your cargo.</p>',
        ]);

        $this->assertSame('Everything you need to know about packing your cargo.', $banner->fresh()->banner_description);

        $banner->update(['banner_description' => '<p>Naoero Airlines offers <strong>charters</strong>.</p>']);

        $this->assertSame('Naoero Airlines offers charters.', $banner->fresh()->banner_description);
    }

    public function test_legal_sections_are_saved_as_marks_and_the_page_text_keeps_its_html(): void
    {
        $document = LegalDocument::create([
            'slug' => 'terms-of-use',
            'title' => 'Terms of Use',
            'summary' => '<p>Terms governing the use of the website.</p>',
            'content' => '<h2>1. Accuracy</h2><p>Text</p>',
            'sections' => [
                ['heading' => '1. Accuracy', 'content' => '<p>We make every effort.</p><ol><li data-list="bullet">Errors</li><li data-list="bullet">Omissions</li></ol>'],
                ['heading' => '2. Security', 'content' => 'Already **marked** text.'],
            ],
        ]);

        $document = $document->fresh();
        $this->assertSame('Terms governing the use of the website.', $document->summary);
        $this->assertSame("We make every effort.\n\n- Errors\n- Omissions", $document->sections[0]['content']);
        $this->assertSame('1. Accuracy', $document->sections[0]['heading']);
        $this->assertSame('Already **marked** text.', $document->sections[1]['content']);
        $this->assertSame('<h2>1. Accuracy</h2><p>Text</p>', $document->content);
    }

    public function test_destination_lists_are_cleaned_and_the_intro_keeps_its_html(): void
    {
        $destination = Destination::create([
            'name' => 'Majuro',
            'slug' => 'majuro',
            'country' => 'Marshall Islands',
            'short_description' => '<p>Snorkelling and island culture.</p>',
            'intro' => '<p><strong>Majuro</strong> is the capital.</p>',
            'why_visit' => [['title' => 'Beaches', 'description' => '<p>Clear lagoons.</p>']],
            'stays' => [['title' => 'Hotel', 'description' => 'Plain words already.']],
        ]);

        $destination = $destination->fresh();
        $this->assertSame('Snorkelling and island culture.', $destination->short_description);
        $this->assertSame('<p><strong>Majuro</strong> is the capital.</p>', $destination->intro);
        $this->assertSame('Clear lagoons.', $destination->why_visit[0]['description']);
        $this->assertSame('Plain words already.', $destination->stays[0]['description']);
    }

    public function test_a_faq_answer_keeps_its_formatting_as_marks(): void
    {
        $faq = Faq::create([
            'question' => 'How do I book?',
            'answer' => '<p>Use our <a href="/contact-us">contact form</a>.</p>',
        ]);

        $this->assertSame('Use our [contact form](/contact-us).', $faq->fresh()->answer);
    }

    public function test_the_agency_resources_intro_is_saved_as_plain_words(): void
    {
        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $admin = User::create([
            'name' => 'Test Super Admin',
            'email' => 'admin@test.com',
            'password' => bcrypt('Password123!'),
            'status' => 'active',
        ]);
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->post(route('admin.agency-resources.update-headings'), [
                'agency_resources_heading' => 'Agency Resources',
                'agency_resources_intro' => '<p>Naoero Airlines partners with travel agents.</p>',
            ])
            ->assertRedirect();

        $this->assertSame(
            'Naoero Airlines partners with travel agents.',
            SiteSetting::where('key', 'agency_resources_intro')->value('value'),
        );
    }
}
