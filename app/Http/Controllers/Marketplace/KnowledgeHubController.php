<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\ArticlePlacement;
use App\Enums\ArticleReportReason;
use App\Enums\TherapistStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Jobs\RecordArticleEvent;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleReport;
use App\Models\ArticleTag;
use App\Models\Category;
use App\Models\Discipline;
use App\Models\MediaFile;
use App\Models\Therapist;
use App\Services\Articles\ArticleCache;
use App\Services\Articles\ArticleLibrary;
use App\Services\Articles\ArticleStats;
use App\Services\BotCheck;
use App\Services\NotificationCentre;
use App\Services\SeoService;
use App\Services\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PlainResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The public Knowledge Hub at /articles. */
class KnowledgeHubController extends Controller
{
    /** What the article page may report, apart from views and reading time. */
    private const CLICKS = ['share' => 'shares', 'profile' => 'profile_clicks', 'booking' => 'booking_clicks', 'service' => 'service_clicks', 'other_profile' => 'other_profile_clicks'];

    public function __construct(
        private readonly ArticleLibrary $library,
        private readonly KnowledgePresenter $present,
        private readonly SeoService $seo,
        private readonly SiteContent $content,
        private readonly ArticleCache $cache,
    ) {}

    public function index(): Response
    {
        $content = $this->content->for('articles');
        $hub = $this->cache->remember('hub', function (): array {
            $featured = $this->library->placed(ArticlePlacement::Featured, 5);
            $hero = $this->library->placed(ArticlePlacement::Hero, 1)->first() ?? $featured->first() ?? $this->library->query()->latest('published_at')->first();

            return [
                'hero' => $hero === null ? null : $this->present->cards([$hero])[0],
                'featured' => $this->present->cards($featured->whereNotIn('id', [$hero?->id])->take(4)),
                'latest' => $this->present->cards($this->library->query()->when($hero, fn ($query) => $query->whereKeyNot($hero?->id))->orderByDesc('is_pinned')->latest('published_at')->limit(6)->get()),
                'popular' => $this->present->cards($this->library->placed(ArticlePlacement::Popular, 5)),
                'trending' => $this->present->cards($this->library->placed(ArticlePlacement::Trending, 3)),
                'editorsPicks' => $this->present->cards($this->library->placed(ArticlePlacement::EditorsPick, 3)),
                'seasonal' => $this->present->cards($this->library->placed(ArticlePlacement::Seasonal, 3)),
                'categories' => $this->categories(),
                'professions' => $this->library->professions()->map(fn (Discipline $row) => ['name' => $row->plural_name, 'slug' => $row->slug])->all(),
                'contributors' => $this->present->contributors($this->library->contributors()->limit(6)->get()),
            ];
        });

        return Inertia::render('marketplace/articles/Hub', [
            'content' => $content,
            ...$hub,
            'seo' => $this->seo->edited($content, route('articles.index'), breadcrumbs: $this->crumbs(), schema: [$this->organisation()]),
        ]);
    }

    /** Every article, with search and filters. */
    public function search(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:140'], 'profession' => ['nullable', 'string', 'max:140'],
            'specialisation' => ['nullable', 'string', 'max:140'], 'tag' => ['nullable', 'string', 'max:60'], 'sort' => ['nullable', 'in:read'],
        ]);
        $about = array_filter([
            ArticleTag::where('slug', $filters['tag'] ?? '')->value('name'),
            Category::where('slug', $filters['specialisation'] ?? '')->value('name'),
        ]);
        $articles = $this->library->search($filters)->paginate(12)->withQueryString();

        return Inertia::render('marketplace/articles/Search', [
            'articles' => $articles->setCollection(collect($this->present->cards($articles->items()))),
            'filters' => (object) $filters,
            'about' => implode(', ', $about) ?: null,
            'categories' => $this->categoryOptions(),
            'professions' => $this->library->professions()->map(fn (Discipline $row) => ['value' => $row->slug, 'label' => $row->plural_name])->all(),
            // Search results are endless combinations of pages that are indexed on their own.
            'seo' => $this->seo->page('Search articles | Therapista', 'Search articles by psychologists, counsellors and other practitioners in South Africa.', route('articles.search'), index: false,
                breadcrumbs: $this->crumbs(['name' => 'All articles', 'url' => route('articles.search')])),
        ]);
    }

    /** Categories and articles share one kind of address, so this looks for each in turn. */
    public function show(Request $request, ArticleStats $stats, TherapistPresenter $therapists, BotCheck $botCheck, string $slug): Response|RedirectResponse
    {
        $category = ArticleCategory::active()->where('slug', $slug)->first();

        if ($category !== null) {
            return $this->category($category);
        }

        $article = Article::live()->where('slug', $slug)->first();

        if ($article === null) {
            return ContentController::redirectOr404($request);
        }

        $page = $this->present->page($article);
        $author = $this->present->author($article->therapist);
        $user = $request->user();
        $stats->remember($request, $article);
        $around = $this->cache->remember("around:{$article->id}", fn () => [
            'related' => $this->present->cards($this->library->related($article)),
            'practitioners' => $this->library->practitioners($article)->map(fn (Therapist $row) => $therapists->card($row))->all(),
        ]);

        return Inertia::render('marketplace/articles/Article', [
            'article' => $page,
            'author' => $author,
            'disclaimer' => $this->present->disclaimer(),
            ...$around,
            'isSaved' => $user?->savedArticles()->whereKey($article->id)->exists() === true,
            'isPreview' => false,
            'reasons' => ArticleReportReason::options(),
            'challenge' => $botCheck->challenge(),
            'seo' => $this->articleSeo($article, $page, $author),
        ]);
    }

    private function category(ArticleCategory $category): Response
    {
        $parent = $category->parent;
        $articles = $this->library->search(['category' => $category->slug])->reorder()->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('articles.id')->paginate(12);
        $url = route('articles.show', $category->slug);
        $page = $articles->currentPage();
        $crumbs = [...($parent === null ? [] : [['name' => $parent->name, 'url' => route('articles.show', $parent->slug)]]), ['name' => $category->name, 'url' => $url]];

        return Inertia::render('marketplace/articles/Category', [
            'category' => [
                'name' => $category->name, 'slug' => $category->slug, 'description' => $category->description, 'icon' => $category->icon ?? $parent?->icon,
                'image' => MediaFile::url($category->image_path), 'image_alt' => MediaFile::altFor($category->image_path),
                'parent' => $parent?->only(['name', 'slug']),
            ],
            // On a subcategory this shows its neighbours, so that readers can move sideways.
            'topics' => ($parent ?? $category)->children()->where('is_active', true)->get()->map->only(['name', 'slug'])->all(),
            'articles' => $articles->setCollection(collect($this->present->cards($articles->items()))),
            'seo' => $this->seo->page(
                $category->seo_title ?: "{$category->name} articles".($page > 1 ? ", page {$page}" : '').' | Therapista',
                $category->seo_description ?: ($category->description ?: "Articles about {$category->name} by psychologists, counsellors and other practitioners in South Africa."),
                $page > 1 ? "{$url}?page={$page}" : $url,
                index: $articles->total() > 0, breadcrumbs: $this->crumbs(...$crumbs), image: MediaFile::url($category->image_path),
            ),
        ]);
    }

    /** Everything one practitioner has published. */
    public function author(Therapist $therapist): Response
    {
        $articles = $this->library->search(['author' => $therapist->slug])->paginate(12);
        abort_if($therapist->status === TherapistStatus::Suspended || $articles->total() === 0, 404);
        $author = $this->present->author($therapist);
        $url = route('articles.author', $therapist);

        return Inertia::render('marketplace/articles/Author', [
            'author' => $author,
            'articles' => $articles->setCollection(collect($this->present->cards($articles->items()))),
            'seo' => $this->seo->page("Articles by {$therapist->display_name} | Therapista", "Articles by {$therapist->display_name}".($author['title'] ? ", {$author['title']}" : '').'. '.$author['bio'], $url,
                breadcrumbs: $this->crumbs(['name' => $therapist->display_name, 'url' => $url]),
                schema: [['@context' => 'https://schema.org', '@type' => 'ProfilePage', 'mainEntity' => $this->person($author)]], image: $author['photo']),
        ]);
    }

    public function contribute(Request $request): Response
    {
        $content = $this->content->for('contribute');
        $therapist = $request->user()?->therapist;

        return Inertia::render('marketplace/articles/Contribute', [
            'content' => $content,
            // Practitioners go straight to their articles, everyone else joins first.
            'start' => $therapist === null ? '/join' : route('therapist.articles', absolute: false),
            'seo' => $this->seo->edited($content, route('contribute'), breadcrumbs: $this->crumbs(['name' => 'Contribute', 'url' => route('contribute')])),
        ]);
    }

    // What readers do ----------------------------------------------------------------

    /** Reading figures, sent by the article page once a person has it open. */
    public function event(Request $request, ArticleStats $stats, Article $article): PlainResponse
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['view', 'engagement', 'helpful', 'not_helpful', ...array_keys(self::CLICKS)])],
            'seconds' => ['required_if:event,engagement', 'integer', 'between:1,3600'],
            'referrer' => ['nullable', 'string', 'max:2000'],
        ]);
        $user = $request->user();

        // Authors and staff looking at an article would make it seem more read than it is.
        if ($article->isLive() && $user?->isStaff() !== true && ($user === null || $user->therapist?->id !== $article->therapist_id)) {
            RecordArticleEvent::dispatch($article->id, self::CLICKS[$data['event']] ?? $data['event'], $stats->visitor($request), match ($data['event']) {
                'view' => $stats->source($data['referrer'] ?? null),
                'engagement' => (int) $data['seconds'],
                default => null,
            });
        }

        return response()->noContent();
    }

    public function bookmark(Request $request, ArticleStats $stats, Article $article): RedirectResponse
    {
        $saved = $request->user()->savedArticles();
        abort_unless($article->isLive() || (clone $saved)->whereKey($article->id)->exists(), 404);
        $change = $saved->toggle($article->id);
        $stats->add($article->id, ['bookmarks' => count($change['attached']) - count($change['detached'])]);

        return back();
    }

    public function report(Request $request, BotCheck $botCheck, NotificationCentre $notifications, Article $article): RedirectResponse
    {
        abort_unless($article->isLive(), 404);
        $data = $request->validate(['reason' => ['required', Rule::enum(ArticleReportReason::class)], 'description' => ['nullable', 'string', 'max:2000']]);
        $botCheck->ensureHuman($request);
        $report = ArticleReport::create([...$data, 'article_id' => $article->id, 'reporter_id' => $request->user()?->id]);
        $notifications->articleReported($report);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. Our editors will look at this article.']);

        return back();
    }

    // Helpers ------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function categories(): array
    {
        return array_values($this->library->categories()->map(fn (ArticleCategory $row) => [
            'name' => $row->name, 'slug' => $row->slug, 'icon' => $row->icon, 'image' => MediaFile::url($row->image_path),
            'description' => Str::limit((string) $row->description, 110), 'count' => (int) $row->getAttribute('articles_count'),
        ])->all());
    }

    /** @return list<array{value: string, label: string}> */
    private function categoryOptions(): array
    {
        return array_values($this->library->categories()->map(fn (ArticleCategory $row) => ['value' => $row->slug, 'label' => $row->name])->all());
    }

    /**
     * @param  array{name: string, url: string}  ...$more
     * @return list<array{name: string, url: string}>
     */
    private function crumbs(array ...$more): array
    {
        return [['name' => 'Home', 'url' => route('home')], ['name' => 'Knowledge Hub', 'url' => route('articles.index')], ...array_values($more)];
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>  $author
     * @return array<string, mixed>
     */
    private function articleSeo(Article $article, array $page, array $author): array
    {
        $url = $article->url();
        $category = $page['category'];
        $changed = $article->content_updated_at?->isAfter($article->published_at) === true ? $article->content_updated_at : $article->published_at;
        $crumbs = array_map(fn (array $row) => ['name' => $row['name'], 'url' => route('articles.show', $row['slug'])], array_values(array_filter([$category, $page['subcategory']])));

        return $this->seo->page(
            $article->seo_title ?: "{$article->title} | Therapista", $article->seo_description ?: $page['excerpt'], $url,
            breadcrumbs: $this->crumbs(...[...$crumbs, ['name' => $article->title, 'url' => $url]]),
            schema: [array_filter([
                '@context' => 'https://schema.org', '@type' => 'Article', 'headline' => Str::limit($article->title, 110, ''), 'description' => $page['excerpt'],
                'mainEntityOfPage' => $url, 'inLanguage' => 'en-ZA', 'articleSection' => $category['name'] ?? null, 'keywords' => implode(', ', array_column($page['tags'], 'name')) ?: null,
                'wordCount' => str_word_count($article->content_text), 'datePublished' => $article->published_at?->toIso8601String(), 'dateModified' => $changed?->toIso8601String(),
                'image' => $page['image'] === null ? null : url($page['image']['src']),
                'author' => $this->person($author), 'publisher' => array_diff_key($this->organisation(), ['@context' => '']),
            ])],
            image: $page['image']['src'] ?? null, imageAlt: $page['image']['alt'] ?? null,
            article: ['published' => $article->published_at?->toIso8601String(), 'modified' => $changed?->toIso8601String(), 'section' => $category['name'] ?? null, 'author' => $author['name']],
        );
    }

    /**
     * @param  array<string, mixed>  $author
     * @return array<string, mixed>
     */
    private function person(array $author): array
    {
        return array_filter([
            '@type' => 'Person', 'name' => $author['name'], 'jobTitle' => $author['title'], 'image' => $author['photo'] ? url($author['photo']) : null,
            'url' => $author['is_listed'] ? route('therapists.show', $author['slug']) : route('articles.author', $author['slug']),
        ]);
    }

    /** @return array<string, mixed> */
    private function organisation(): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Therapista', 'url' => route('home'), 'logo' => asset('apple-touch-icon.png')];
    }
}
