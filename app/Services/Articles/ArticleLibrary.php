<?php

namespace App\Services\Articles;

use App\Enums\ArticlePlacement;
use App\Enums\Recognition;
use App\Enums\TherapistStatus;
use App\Http\Presenters\KnowledgePresenter;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticlePlacementRow;
use App\Models\Discipline;
use App\Models\Therapist;
use App\Services\Search\SearchFilters;
use App\Services\Search\TherapistSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Finds published articles, and the practitioners that go with them. */
class ArticleLibrary
{
    public function __construct(private readonly ArticleStats $stats, private readonly TherapistSearchService $therapists) {}

    /** @return Builder<Article> Without the long text, which lists never show. */
    public function query(): Builder
    {
        return Article::live()->with(KnowledgePresenter::CARD_RELATIONS)
            ->select(['articles.id', 'therapist_id', 'category_id', 'subcategory_id', 'title', 'slug', 'excerpt', 'featured_image', 'published_at', 'reading_minutes', 'views_count', 'is_pinned'])
            ->selectRaw('LEFT(content_text, 200) AS content_text');
    }

    /**
     * @param  array{q?: string|null, category?: string|null, tag?: string|null, profession?: string|null, specialisation?: string|null, author?: string|null, sort?: string|null}  $filters
     * @return Builder<Article>
     */
    public function search(array $filters): Builder
    {
        $query = $this->query();
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $this->matching($query, $term);
        }

        return $query
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->where(fn (Builder $either) => $either
                ->whereHas('category', fn (Builder $c) => $c->where('slug', $slug))->orWhereHas('subcategory', fn (Builder $c) => $c->where('slug', $slug))))
            ->when($filters['tag'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('tags', fn (Builder $t) => $t->where('slug', $slug)))
            ->when($filters['specialisation'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('specialisations', fn (Builder $s) => $s->where('slug', $slug)))
            ->when($filters['profession'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('therapist.disciplines', fn (Builder $d) => $d->where('slug', $slug)))
            ->when($filters['author'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('therapist', fn (Builder $t) => $t->where('slug', $slug)))
            ->when(($filters['sort'] ?? null) === 'read', fn (Builder $q) => $q->orderByDesc('views_count'))
            ->orderByDesc('published_at')->orderByDesc('articles.id');
    }

    /** @param Builder<Article> $query */
    private function matching(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        // Signs such as + and " mean something in a full-text search.
        $words = array_filter(explode(' ', (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $term)), fn (string $word) => mb_strlen($word) >= 3);
        $match = implode(' ', array_map(fn (string $word) => "+{$word}*", $words));

        $query->where(fn (Builder $any) => $any
            // The sub-select lets the database use the full-text index next to the other conditions.
            ->when($match !== '', fn (Builder $q) => $q->whereIn('articles.id', fn ($ids) => $ids->from('articles as found')->select('found.id')->whereFullText(['found.title', 'found.subtitle', 'found.excerpt', 'found.content_text'], $match, ['mode' => 'boolean'])))
            ->orWhereLike('articles.title', $like)->orWhereLike('articles.excerpt', $like)
            ->orWhereHas('tags', fn (Builder $q) => $q->whereLike('name', $like))
            ->orWhereHas('category', fn (Builder $q) => $q->whereLike('name', $like))
            ->orWhereHas('subcategory', fn (Builder $q) => $q->whereLike('name', $like))
            ->orWhereHas('specialisations', fn (Builder $q) => $q->whereLike('name', $like))
            ->orWhereHas('therapist', fn (Builder $q) => $q->whereLike('display_name', $like)));
    }

    /** @return Collection<int, Article> What an administrator placed, topped up from real reading figures where that applies. */
    public function placed(ArticlePlacement $placement, int $limit): Collection
    {
        $ids = ArticlePlacementRow::current()->where('placement', $placement)->orderBy('sort_order')->orderBy('id')->pluck('article_id')->all();

        if ($placement->needsReaders()) {
            $read = $this->stats->mostRead($placement === ArticlePlacement::Popular ? 90 : 14);
            $ids = array_values(array_unique([...array_intersect($ids, Article::whereKey($ids)->where('views_count', '>', 0)->pluck('id')->all()), ...$read]));
        }

        if ($ids === []) {
            return new Collection;
        }

        return $this->query()->whereKey($ids)->orderByRaw('FIELD(articles.id'.str_repeat(', ?', count($ids)).')', $ids)->limit($limit)->get();
    }

    /** @return Collection<int, Article> The closest first: same topic, shared tags, shared specialisations, same category. */
    public function related(Article $article, int $limit = 3): Collection
    {
        $tags = $article->tags->pluck('id')->all();
        $specialisations = $article->specialisations->pluck('id')->all();

        return $this->query()->whereKeyNot($article->id)
            ->selectRaw('(3 * (subcategory_id <=> ?) + (category_id <=> ?)
                + 2 * (SELECT COUNT(*) FROM article_tag_assignments t WHERE t.article_id = articles.id AND t.article_tag_id IN (0'.str_repeat(', ?', count($tags)).'))
                + 2 * (SELECT COUNT(*) FROM article_specialisations s WHERE s.article_id = articles.id AND s.category_id IN (0'.str_repeat(', ?', count($specialisations)).'))) AS closeness', [$article->subcategory_id, $article->category_id, ...$tags, ...$specialisations])
            ->having('closeness', '>', 0)->orderByDesc('closeness')->orderByDesc('published_at')->limit($limit)->get();
    }

    /**
     * Practitioners whose own profile lists a specialisation the author linked. Nobody
     * is suggested because an article happens to mention a condition.
     *
     * @return Collection<int, Therapist>
     */
    public function practitioners(Article $article, int $limit = 3): Collection
    {
        if ($article->specialisations->isEmpty()) {
            return new Collection;
        }

        $filters = new SearchFilters;
        $filters->categories = collect($article->specialisations->all());

        return $this->therapists->query($filters)->with(TherapistSearchService::CARD_RELATIONS)->where('therapists.id', '!=', $article->therapist_id)
            ->orderByDesc('profile_score')->orderByRaw('CRC32(CONCAT(therapists.id, ?))', [now()->format('Ymd')])->limit($limit)->get();
    }

    /** @return Collection<int, ArticleCategory> Main categories with how many articles each has. */
    public function categories(): Collection
    {
        return ArticleCategory::active()->whereNull('parent_id')->withCount(['articles as articles_count' => fn ($query) => $query->live()])
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    /** @return Collection<int, Discipline> Professions with at least one published article. */
    public function professions(): Collection
    {
        $authors = Article::live()->select('therapist_id');

        return Discipline::where('is_active', true)->whereHas('therapists', fn (Builder $query) => $query->whereIn('therapists.id', $authors))
            ->orderBy('sort_order')->get(['disciplines.id', 'name', 'plural_name', 'slug']);
    }

    /** @return Builder<Therapist> People with published articles, featured contributors first. */
    public function contributors(): Builder
    {
        return Therapist::where('therapists.status', '!=', TherapistStatus::Suspended)->whereNotNull('slug')->with(['disciplines', 'recognitions'])
            ->whereHas('articles', fn ($query) => $query->live())->withCount(['articles as live_articles_count' => fn ($query) => $query->live()])
            ->withExists(['recognitions as is_featured' => fn (Builder $query) => $query->where('type', Recognition::Featured)])
            ->orderByDesc('is_featured')->orderByDesc('live_articles_count')->orderBy('display_name');
    }
}
