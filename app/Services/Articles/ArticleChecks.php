<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\MediaFile;
use Illuminate\Support\Str;

/** What an article needs before it can be submitted, and what an editor should look at twice. */
class ArticleChecks
{
    public const MIN_WORDS = 150;

    /** @var array<string, string> Pattern => what to say about it. */
    private const PHRASES = [
        '/\b(guarantee[sd]?|100\s?% (effective|success)|miracle|cures\b|permanent (fix|cure))/i' => 'It may promise an outcome (“:match”). Treatment results cannot be guaranteed.',
        '/\byou (have|are suffering from|suffer from) (depression|anxiety|ptsd|adhd|bipolar|autism|a disorder|an addiction)/i' => 'It may diagnose the reader (“:match”).',
        '/\b(stop|quit) taking (your|the) (medication|medicine|pills|tablets)/i' => 'It may tell readers to change their medication (“:match”).',
        '/\b(my|a) (client|patient),? (called|named) \w+/i' => 'It may identify a client (“:match”). Leave out names and details, even with permission.',
    ];

    private const NEEDS_SOURCE = '/\b(\d+([.,]\d+)?\s?(%|per ?cent)|research (shows|suggests|has)|studies (show|suggest|have)|according to (a )?(study|research)|statistics)/i';

    public function __construct(private readonly ArticleWriter $writer) {}

    /** @return array<string, string> Field => message. Empty when the article can be submitted. */
    public function missing(Article $article): array
    {
        $document = $this->writer->document($article);
        $words = ArticleHtml::count(ArticleHtml::words($document['content']));
        $category = $document['category_id'] === null ? null : ArticleCategory::active()->find($document['category_id']);
        $needsSubcategory = $document['subcategory_id'] === null && $category?->children()->where('is_active', true)->exists() === true;

        return array_filter([
            'title' => mb_strlen($document['title']) < 10 ? 'Give the article a title of at least 10 characters.' : null,
            'excerpt' => mb_strlen(trim((string) $document['excerpt'])) < 40 ? 'Write an introduction of one or two sentences.' : null,
            'content' => $words < self::MIN_WORDS ? 'Write at least '.self::MIN_WORDS." words. There are {$words} so far." : null,
            'category_id' => $category === null ? 'Choose a category.' : null,
            'subcategory_id' => $needsSubcategory ? 'Choose a subcategory.' : null,
            'tags' => $document['tags'] === [] ? 'Add at least one tag.' : null,
            'featured_image' => match (true) {
                $document['featured_image'] === null => 'Add a main picture.',
                MediaFile::altFor($document['featured_image']) === '' => 'Describe the main picture, for people who cannot see it.',
                default => null,
            },
            'seo_title' => $this->isRepeated($article, 'seo_title', $document['seo_title']) ? 'Another article already uses this title for search engines.' : null,
            'seo_description' => $this->isRepeated($article, 'seo_description', $document['seo_description']) ? 'Another article already uses this description for search engines.' : null,
        ]);
    }

    /** @return list<string> None of these stops an article. A person decides. */
    public function warnings(Article $article): array
    {
        $document = $this->writer->document($article);
        $words = ArticleHtml::words($document['content']);
        $text = "{$document['title']}. {$document['subtitle']} {$document['excerpt']} {$words}";
        $warnings = [];

        foreach (self::PHRASES as $pattern => $message) {
            if (preg_match($pattern, $text, $match) === 1) {
                $warnings[] = str_replace(':match', $match[0], $message);
            }
        }

        if ($document['references'] === [] && preg_match(self::NEEDS_SOURCE, $text, $match) === 1) {
            $warnings[] = "It mentions figures or research (“{$match[0]}”) but lists no sources.";
        }

        foreach ($document['references'] as $index => $reference) {
            if (! str_contains($document['content'], "data-ref=\"{$reference['key']}\"")) {
                $warnings[] = 'Source '.($index + 1).' is listed but not cited in the text.';
            }
        }

        if (preg_match('/<img(?![^>]*alt="[^"]+")[^>]*>/', $document['content']) === 1) {
            $warnings[] = 'A picture in the text has no description for people who cannot see it.';
        }

        if ($document['ai_use'] !== 'none') {
            $warnings[] = 'The author used AI tools. Check facts and sources with extra care.';
        }

        $passage = Str::substr($words, 100, 120);

        if (Str::length($passage) === 120 && Article::whereKeyNot($article->id)->where('content_text', 'like', '%'.addcslashes($passage, '%_\\').'%')->exists()) {
            $warnings[] = 'Part of the text is the same as another article on Therapista.';
        }

        return $warnings;
    }

    private function isRepeated(Article $article, string $column, ?string $value): bool
    {
        return filled($value) && Article::whereKeyNot($article->id)->where($column, $value)->whereNotNull('published_at')->exists();
    }
}
