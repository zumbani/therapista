<?php

namespace Database\Seeders;

use App\Enums\PostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\Faq;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** First versions of the pages, questions and guides. Existing rows are never overwritten. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (glob(__DIR__.'/content/pages/*.md') ?: [] as $file) {
            [$meta, $body] = $this->read($file);
            CmsPage::firstOrCreate(['slug' => basename($file, '.md')], [
                'title' => $meta['title'], 'seo_title' => "{$meta['title']} | Therapista", 'seo_description' => $meta['description'], 'body' => $body, 'is_system' => true,
            ]);
        }

        foreach (glob(__DIR__.'/content/guides/*.md') ?: [] as $file) {
            [$meta, $body] = $this->read($file);
            $slug = Str::after(basename($file, '.md'), '-');
            $category = BlogCategory::firstOrCreate(['name' => $meta['category']]);
            BlogPost::withTrashed()->firstOrCreate(['slug' => $slug], [
                'title' => $meta['title'], 'excerpt' => $meta['description'], 'seo_description' => $meta['description'], 'body' => $body, 'blog_category_id' => $category->id,
                'author_name' => 'Therapista editorial team', 'status' => PostStatus::Published, 'published_at' => now()->subDays(count(glob(__DIR__.'/content/guides/*.md') ?: []) - (int) basename($file)),
            ]);
        }

        /** @var array<string, list<array{0: string, 1: string}>> $faqs */
        $faqs = require __DIR__.'/content/faqs.php';

        foreach ($faqs as $audience => $questions) {
            foreach ($questions as $order => [$question, $answer]) {
                Faq::firstOrCreate(['audience' => $audience, 'question' => $question], ['answer' => $answer, 'sort_order' => $order + 1]);
            }
        }
    }

    /** @return array{0: array<string, string>, 1: string} "key: value" lines, a line of dashes, then Markdown. */
    private function read(string $file): array
    {
        [$head, $body] = explode("\n---\n", (string) file_get_contents($file), 2);
        $meta = [];

        foreach (explode("\n", trim($head)) as $line) {
            [$key, $value] = explode(': ', $line, 2);
            $meta[$key] = $value;
        }

        return [$meta, trim($body)];
    }
}
