<?php

namespace Database\Seeders;

use App\Models\Post;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * The news of the old site (nauruair.com/about-us/news-hub): articles, media
 * releases with their PDFs, and links to press coverage. Pictures and PDFs are
 * kept in the repository (database/seeders/content/files/news) and copied to
 * the public disk at posts/news/, so they are served from our own address.
 * News already on the site is never changed: a post whose address or title is
 * taken (in any capitals) is left out. A missing file is put back.
 */
class NewsArchiveSeeder extends Seeder
{
    public const FOLDER = 'posts/news';

    public function run(): void
    {
        $data = json_decode((string) file_get_contents(database_path('seeders/content/news-archive.json')), true);
        $disk = Storage::disk('public');

        foreach ($data['posts'] as $item) {
            foreach (array_filter(array_merge($item['files'], [$item['image'], $item['attachment']])) as $file) {
                $path = self::FOLDER.'/'.$file;
                if (! $disk->exists($path)) {
                    $disk->put($path, (string) file_get_contents(database_path('seeders/content/files/news/'.$file)));
                }
            }

            $taken = Post::where('slug', $item['slug'])
                ->orWhereRaw('lower(title) = ?', [mb_strtolower($item['title'])])
                ->exists();
            if ($taken) {
                continue;
            }

            Post::create([
                'title' => $item['title'],
                'slug' => $item['slug'],
                'type' => 'news',
                'category' => $item['category'],
                'excerpt' => $item['excerpt'],
                'content' => preg_replace_callback(
                    '/FILE:([^"\']+)/',
                    fn (array $m): string => asset('storage/'.self::FOLDER.'/'.$m[1]),
                    $item['content'],
                ),
                'image' => $item['image'] ? self::FOLDER.'/'.$item['image'] : null,
                'attachment' => $item['attachment'] ? self::FOLDER.'/'.$item['attachment'] : null,
                'attachment_label' => $item['attachment_label'],
                'author' => 'Naoero Airlines',
                'published_at' => $item['published_at'],
                'is_featured' => false,
                'is_published' => true,
            ]);
        }
    }
}
