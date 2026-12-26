<?php

namespace App\Http\Presenters;

use App\Models\Article;
use App\Models\ArticleReference;
use App\Models\ArticleTag;
use App\Models\Category;
use App\Models\ContributorRecognition;
use App\Models\MediaFile;
use App\Models\Therapist;
use App\Models\TherapistService;
use App\Services\Articles\ArticleCache;
use App\Services\Articles\ArticleHtml;
use App\Services\SiteContent;
use App\Support\RichText;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The only route from an article to a public page. */
class KnowledgePresenter
{
    public const CARD_RELATIONS = ['category', 'subcategory', 'therapist.disciplines'];

    public function __construct(private readonly ArticleHtml $html, private readonly ArticleCache $cache, private readonly SiteContent $content) {}

    /**
     * Cards for a list, with one query for all their pictures.
     *
     * @param  iterable<Article>  $articles
     * @return list<array<string, mixed>>
     */
    public function cards(iterable $articles): array
    {
        $articles = collect($articles);
        $pictures = MediaFile::whereIn('path', $articles->pluck('featured_image')->filter())->get()->keyBy('path');

        return array_values($articles->map(fn (Article $article) => $this->card($article, $pictures->get($article->featured_image)))->all());
    }

    /** @return array<string, mixed> */
    public function card(Article $article, ?MediaFile $picture): array
    {
        $author = $article->therapist;

        return [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'excerpt' => filled($article->excerpt) ? RichText::plain($article->excerpt) : Str::limit($article->content_text, 180),
            'category' => $article->category?->only(['name', 'slug']),
            'topic' => $article->subcategory?->name,
            'image' => $picture === null ? null : ['src' => MediaFile::url($picture->path), 'srcset' => $picture->srcset(), 'alt' => (string) $picture->alt, 'width' => $picture->width, 'height' => $picture->height],
            'author' => ['name' => $author->display_name, 'title' => $this->professionalTitle($author), 'photo' => $author->photoUrl(), 'slug' => $author->slug],
            'date' => $this->date($article->published_at),
            'minutes' => $article->reading_minutes,
        ];
    }

    /** @return array<string, mixed> Everything on the article's own page. */
    public function page(Article $article, bool $isPreview = false): array
    {
        $article->loadMissing([...self::CARD_RELATIONS, 'tags', 'references', 'specialisations', 'services']);
        $build = fn () => $this->html->render($article);
        $picture = $article->featured_image === null ? null : MediaFile::where('path', $article->featured_image)->first();
        $author = $article->therapist;
        $changed = $article->content_updated_at;

        return [
            ...$this->card($article, $picture),
            ...($isPreview ? $build() : $this->cache->remember("text:{$article->id}:{$article->lock_version}", $build)),
            'subtitle' => $article->subtitle,
            'subcategory' => $article->subcategory?->only(['name', 'slug']),
            'caption' => trim(($article->image_caption ?? '').(filled($picture?->credit) ? " Credit: {$picture->credit}" : '')) ?: null,
            'updated' => $changed !== null && $article->published_at?->diffInHours($changed) > 24 ? $this->date($changed) : null,
            'tags' => $article->tags->map(fn (ArticleTag $tag) => $tag->only(['name', 'slug']))->values()->all(),
            'references' => $article->references->map($this->reference(...))->values()->all(),
            'suggested_reading' => $article->suggested_reading ?? [],
            'specialisations' => $article->specialisations->map(fn (Category $row) => $row->only(['name', 'slug']))->values()->all(),
            // Only what the author offers on their own profile today.
            'services' => ! $author->is_listed ? [] : $article->services->where('is_active', true)->map(fn (TherapistService $service) => [
                'id' => $service->id, 'name' => $service->name, 'bookable' => $author->can_book && $service->is_bookable,
            ])->values()->all(),
            'ai_note' => match ($article->ai_use) {
                'editing' => 'The author wrote this article and used an AI tool to improve the language.',
                'drafting' => 'The author used an AI tool to help draft this article, then checked and edited it.',
                default => null,
            },
            'url' => $article->url(),
        ];
    }

    /** @return array<string, mixed> Who wrote it, with only what Therapista has checked. */
    public function author(Therapist $therapist): array
    {
        $therapist->loadMissing(['disciplines', 'categories', 'registrations.authority', 'locations.city', 'locations.province', 'recognitions']);
        $place = $therapist->locations->where('is_active', true)->first();

        return [
            'name' => $therapist->display_name,
            'title' => $this->professionalTitle($therapist),
            'photo' => $therapist->photoUrl(),
            'verified' => $therapist->isVerified(),
            'credentials' => ! $therapist->isVerified() ? [] : $therapist->registrations->whereNotNull('verified_at')->map(fn ($row) => [
                'authority' => $row->authority->name, 'abbreviation' => $row->authority->abbreviation, 'number' => $row->registration_number,
            ])->values()->all(),
            'specialities' => $therapist->categories->sortByDesc('pivot.is_primary')->take(4)->pluck('name')->values()->all(),
            'city' => $place?->city?->name,
            'province' => $place?->province?->name,
            'bio' => RichText::plain($therapist->short_intro),
            'slug' => $therapist->slug,
            'is_listed' => $therapist->is_listed,
            'can_book' => $therapist->is_listed && $therapist->can_book,
            'recognitions' => $therapist->recognitions->map(fn (ContributorRecognition $row) => $row->type->label())->values()->all(),
        ];
    }

    /** What someone really is, taken from their checked profile and never typed into an article. */
    public function professionalTitle(Therapist $therapist): ?string
    {
        return $therapist->professional_title ?: $therapist->primaryDiscipline()?->name;
    }

    public function disclaimer(): string
    {
        return $this->content->text('articles', 'disclaimer', 'text');
    }

    public function date(?CarbonInterface $date): ?string
    {
        return $date?->setTimezone(config('therapista.timezone'))->format('j F Y');
    }

    /** @return array<string, mixed> */
    private function reference(ArticleReference $row): array
    {
        $doi = filled($row->doi) ? (string) preg_replace('#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', $row->doi) : null;

        return [...$row->only(['title', 'author', 'publication', 'published_on', 'notes']), 'doi' => $doi, 'url' => $doi !== null ? "https://doi.org/{$doi}" : $row->url];
    }

    /**
     * @param  Collection<int, Therapist>  $therapists
     * @return list<array<string, mixed>>
     */
    public function contributors(Collection $therapists): array
    {
        return array_values($therapists->map(fn (Therapist $row) => [
            'name' => $row->display_name, 'title' => $this->professionalTitle($row), 'photo' => $row->photoUrl(), 'slug' => $row->slug,
            'articles' => (int) $row->getAttribute('live_articles_count'),
            'recognitions' => $row->recognitions->map(fn (ContributorRecognition $award) => $award->type->label())->values()->all(),
        ])->all());
    }
}
