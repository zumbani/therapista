<?php

namespace Database\Seeders;

use App\Enums\ArticlePlacement;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\User;
use App\Services\Articles\ArticleWorkflow;
use App\Services\Articles\ArticleWriter;
use App\Services\MediaLibrary;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

/**
 * Example articles for a local copy, to run after DemoSeeder. They go through the same
 * steps as real ones. Nobody has read them, so all their figures start at nothing.
 */
class ArticleDemoSeeder extends Seeder
{
    /** @var list<array{list<int>, list<int>, list<int>}> Sky at the top, sky at the horizon, nearest hill. */
    private const COLOURS = [
        [[250, 226, 205], [255, 244, 232], [140, 62, 30]], [[214, 196, 205], [252, 226, 206], [78, 52, 72]], [[205, 228, 228], [246, 248, 238], [54, 98, 84]],
        [[190, 212, 230], [238, 243, 246], [40, 74, 106]], [[238, 176, 130], [253, 228, 196], [66, 42, 40]], [[232, 226, 196], [253, 248, 230], [128, 108, 48]],
    ];

    public function run(ArticleWriter $writer, ArticleWorkflow $workflow, MediaLibrary $library): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be added to production.');
        }

        Notification::fake();
        Queue::fake();
        $editor = User::where('email', 'admin@example.com')->firstOrFail();
        $published = [];

        foreach (require database_path('seeders/data/demo_articles.php') as $index => [$email, $category, $subcategory, $title, $excerpt, $tags, $alt, $content]) {
            $author = User::where('email', $email)->firstOrFail();
            $therapist = $author->therapist ?? throw new RuntimeException('Run DemoSeeder first.');
            $picture = $library->add($this->landscape(self::COLOURS[$index % count(self::COLOURS)], $index + 1), $therapist);
            $picture->update(['alt' => $alt, 'licence_confirmed_at' => now()]);

            $article = $writer->save($writer->start($therapist), [
                'title' => $title, 'excerpt' => $excerpt, 'content' => $content, 'tags' => $tags, 'featured_image' => $picture->path,
                'category_id' => ArticleCategory::where('slug', $category)->value('id'), 'subcategory_id' => ArticleCategory::where('slug', $subcategory)->value('id'),
                'specialisation_ids' => $therapist->categories()->limit(2)->pluck('categories.id')->all(), 'service_ids' => $therapist->services()->limit(1)->pluck('id')->all(),
            ], null, $author);
            $workflow->submit($article, $author);
            $workflow->approve($article, $editor);
            $workflow->publish($article, $editor);
            $article->update(['published_at' => now()->subDays(3 + $index * 6), 'content_updated_at' => now()->subDays(3 + $index * 6)]);
            $published[] = $article;
        }

        foreach ([[ArticlePlacement::Hero, 0], [ArticlePlacement::EditorsPick, 1], [ArticlePlacement::EditorsPick, 3], [ArticlePlacement::EditorsPick, 5], [ArticlePlacement::Homepage, 0], [ArticlePlacement::Homepage, 2], [ArticlePlacement::Homepage, 4]] as $order => [$placement, $index]) {
            $published[$index]->placements()->create(['placement' => $placement, 'sort_order' => $order]);
        }

        // One in each part of the process, so that every screen has something on it.
        $this->copy($writer, $published[0], 'Sleep and worry: breaking the circle');
        $waiting = $this->copy($writer, $published[1], 'When one of you wants to talk and the other does not');
        $workflow->submit($waiting, $waiting->therapist->user);
        $returned = $this->copy($writer, $published[0], 'Five questions to ask before your first session');
        $workflow->submit($returned, $returned->therapist->user);
        $workflow->requestChanges($returned, $editor, 'A clear and friendly piece. Please add a short paragraph on what a first session costs, or say where readers can find it.');
    }

    private function copy(ArticleWriter $writer, Article $from, string $title): Article
    {
        return $writer->save($writer->start($from->therapist), [...$writer->document($from), 'title' => $title, 'slug' => null], null, $from->therapist->user);
    }

    /**
     * Draws hills, so that no photograph of anybody is needed.
     *
     * @param  array{list<int>, list<int>, list<int>}  $colours
     */
    private function landscape(array $colours, int $seed): UploadedFile
    {
        [$width, $height] = [1600, 1000];
        [$top, $horizon, $near] = $colours;
        $image = imagecreatetruecolor($width, $height);
        $mix = fn (array $a, array $b, float $part) => (int) imagecolorallocate($image, ...array_map(fn (int $x, int $y) => max(0, min(255, (int) round($x + ($y - $x) * $part))), $a, $b));

        for ($y = 0; $y < $height; $y++) {
            imageline($image, 0, $y, $width, $y, $mix($top, $horizon, min(1, $y / ($height * 0.6))));
        }

        imagefilledellipse($image, 300 + ($seed * 370) % 1000, 330, 170, 170, $mix($horizon, [255, 255, 255], 0.7));

        for ($layer = 1; $layer <= 5; $layer++) {
            $colour = $mix($horizon, $near, $layer / 5);

            for ($x = 0; $x < $width; $x++) {
                $wave = sin($x / (330 - $layer * 25) + $seed * $layer) * 60 + sin($x / 140 + $seed + $layer * 2) * 18;
                imageline($image, $x, (int) (400 + $layer * 95 + $wave), $x, $height, $colour);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'hill');
        imagepng($image, $path, 1);

        return new UploadedFile($path, "landscape-{$seed}.png", 'image/png', test: true);
    }
}
