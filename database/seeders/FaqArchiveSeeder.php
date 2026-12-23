<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * The questions of the old site (nauruair.com/travel-info/faqs), added after
 * the FAQs already on the site. A question that is already there is left as
 * it is. "FILE:path" in an answer becomes the address of that file on our
 * public disk; the file comes from database/seeders/content/files/news.
 */
class FaqArchiveSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode((string) file_get_contents(database_path('seeders/content/faqs.json')), true);
        $disk = Storage::disk('public');
        $sortOrder = (int) Faq::max('sort_order');

        foreach ($data['faqs'] as $item) {
            $answer = preg_replace_callback('/FILE:([^)\s]+)/', function (array $m) use ($disk): string {
                if (! $disk->exists($m[1])) {
                    $disk->put($m[1], (string) file_get_contents(database_path('seeders/content/files/news/'.basename($m[1]))));
                }

                return asset('storage/'.$m[1]);
            }, $item['answer']);

            if (Faq::whereRaw('lower(question) = ?', [mb_strtolower($item['question'])])->exists()) {
                continue;
            }

            Faq::create([
                'category' => $item['category'],
                'question' => $item['question'],
                'answer' => $answer,
                'is_active' => true,
                'sort_order' => ++$sortOrder,
            ]);
        }
    }
}
