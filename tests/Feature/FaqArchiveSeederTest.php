<?php

namespace Tests\Feature;

use App\Models\Faq;
use Database\Seeders\FaqArchiveSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaqArchiveSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_questions_are_added_after_ours_and_link_pdfs_on_our_disk(): void
    {
        Storage::fake('public');
        $data = json_decode((string) file_get_contents(database_path('seeders/content/faqs.json')), true);
        $first = $data['faqs'][0];
        $mine = Faq::create(['category' => 'Baggage', 'question' => $first['question'], 'answer' => 'Mine.', 'is_active' => true, 'sort_order' => 4]);

        $this->seed(FaqArchiveSeeder::class);
        $this->seed(FaqArchiveSeeder::class);

        $this->assertSame('Mine.', $mine->fresh()->answer);
        $this->assertSame(count($data['faqs']), Faq::count());
        $this->assertSame(5, Faq::where('id', '!=', $mine->id)->min('sort_order'));

        $majuro = Faq::where('question', 'like', '%Majuro%')->firstOrFail();
        $this->assertStringNotContainsString('FILE:', $majuro->answer);
        $this->assertStringContainsString(asset('storage/posts/news/rmi-form.pdf'), $majuro->answer);
        Storage::disk('public')->assertExists(['posts/news/rmi-form.pdf', 'posts/news/measlesinternationaltraveladvisory1.pdf']);

        $this->getJson('/api/faqs')->assertOk()->assertSee('Is it necessary to purchase travel insurance?');
    }
}
