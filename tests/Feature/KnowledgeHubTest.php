<?php

namespace Tests\Feature;

use App\Enums\TherapistStatus;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleReport;
use App\Models\Therapist;
use App\Models\User;
use App\Services\Articles\ArticleStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsForms;
use Tests\Support\WritesArticles;
use Tests\TestCase;

/** What readers see at /articles, and what is counted. */
class KnowledgeHubTest extends TestCase
{
    use BuildsForms, WritesArticles;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
    }

    public function test_the_hub_shows_published_articles_and_only_claims_real_readers(): void
    {
        $this->draft(with: ['title' => 'Still a secret draft']);
        $this->get('/articles')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('hero', null)->has('categories', 10)->has('contributors', 0));
        $article = $this->published();
        $this->actingAs($this->editor())->put('/admin/articles/placements/popular', ['articles' => [['article_id' => $article->id]]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/articles')->assertDontSee('Still a secret draft')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hero.id', $article->id)->has('popular', 0)->where('contributors.0.name', $article->therapist->display_name)->has('professions', 1));

        app(ArticleStats::class)->view($article->id, 'somebody', 'direct');
        Cache::flush();
        $this->get('/articles')->assertInertia(fn (AssertableInertia $page) => $page->where('popular.0.id', $article->id));
    }

    public function test_an_article_shows_who_wrote_it_from_the_checked_profile(): void
    {
        $author = Therapist::factory()->listed()->create();
        $article = $this->published($author, ['specialisation_ids' => $author->categories()->pluck('categories.id')->all(), 'service_ids' => [$author->services()->value('id')]]);
        $other = Therapist::factory()->listed()->create();
        $this->get("/articles/{$article->slug}")->assertOk()->assertSee('Articles published on Therapista are intended for general educational and informational purposes.')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('marketplace/articles/Article')->where('author.name', $author->display_name)->where('author.title', 'Counselling Psychologist')->where('author.verified', true)
            ->has('author.credentials', 1)->where('author.can_book', true)->where('article.services.0.bookable', true)->where('practitioners.0.id', $other->id)->has('practitioners', 1));

        // A lapsed check takes the credentials away, and a suspended practitioner has no articles.
        $author->update(['verification_status' => 'expired']);
        $this->get("/articles/{$article->slug}")->assertInertia(fn (AssertableInertia $page) => $page->where('author.verified', false)->has('author.credentials', 0));
        $author->update(['status' => TherapistStatus::Suspended]);
        $this->get("/articles/{$article->slug}")->assertNotFound();
        $this->get("/articles/authors/{$author->slug}")->assertNotFound();
    }

    public function test_the_profile_and_the_author_page_list_their_articles(): void
    {
        $article = $this->published();
        $slug = $article->therapist->slug;
        $this->get("/therapists/{$slug}")->assertInertia(fn (AssertableInertia $page) => $page->where('articles.0.id', $article->id));
        $this->get("/articles/authors/{$slug}")->assertInertia(fn (AssertableInertia $page) => $page->where('articles.data.0.id', $article->id));
        $this->get('/articles/authors/'.Therapist::factory()->listed()->create()->slug)->assertNotFound();
    }

    public function test_readers_find_articles_by_words_category_profession_and_tag(): void
    {
        $article = $this->published();
        $this->published(Therapist::factory()->listed('premium', 'clinical-psychologists')->create(), ['title' => 'Talking to teenagers', 'excerpt' => 'Teenagers talk more when we ask less. A few ways to begin.', 'tags' => ['Teens'], ...$this->category('parenting')]);
        $found = fn (string $query) => $this->get("/articles/search?{$query}")->assertOk()->viewData('page')['props']['articles']['total'];

        foreach (['q=worry', 'q='.urlencode($article->therapist->display_name), 'q=anxiety', 'category=mental-health', 'category=anxiety', 'profession=counselling-psychologists', 'tag=sleep'] as $query) {
            $this->assertSame(1, $found($query), $query);
        }

        $this->assertSame(2, $found(''));
        $this->assertSame(0, $found('q=nothing-like-this'));
        $this->get('/articles/mental-health')->assertInertia(fn (AssertableInertia $page) => $page->component('marketplace/articles/Category')->where('articles.total', 1)->has('topics', 11));
        $this->get('/articles/depression')->assertInertia(fn (AssertableInertia $page) => $page->where('articles.total', 0)->where('category.parent.slug', 'mental-health'));
    }

    public function test_search_engines_get_complete_information(): void
    {
        $article = $this->published(with: ['seo_title' => 'Sleep and worry', 'seo_description' => 'What helps when worry keeps you awake.']);
        $url = url("/articles/{$article->slug}");
        $this->get("/articles/{$article->slug}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('seo.title', 'Sleep and worry')->where('seo.description', 'What helps when worry keeps you awake.')->where('seo.canonical', $url)->where('seo.article.author', $article->therapist->display_name)
            ->where('seo.schema', function ($schema) use ($url, $article) {
                $types = collect($schema)->map(fn (string $row) => json_decode($row, true))->keyBy('@type');
                $json = collect($schema)->implode(' ');

                return $types['Article']['mainEntityOfPage'] === $url && $types['Article']['author']['name'] === $article->therapist->display_name && $types['Article']['publisher']['name'] === 'Therapista'
                    && $types->has('BreadcrumbList') && ! str_contains($json, 'Rating') && ! str_contains($json, 'Review') && ! str_contains($json, 'Medical');
            }));
        $draft = $this->draft();
        $this->get('/sitemap.xml')->assertOk()->assertSee($url)->assertSee(url('/articles/mental-health'))->assertSee(url('/contribute'))->assertDontSee($draft->slug)->assertDontSee(url('/articles/depression').'<', false);
        $this->get('/articles/depression')->assertInertia(fn (AssertableInertia $page) => $page->where('seo.index', false));
    }

    public function test_saved_articles_are_private_to_a_signed_in_reader(): void
    {
        $article = $this->published();
        $this->post("/articles/{$article->id}/save")->assertRedirect('/login');
        $reader = User::factory()->create();
        $this->actingAs($reader)->post("/articles/{$article->id}/save")->assertRedirect();
        $this->get('/account/articles')->assertInertia(fn (AssertableInertia $page) => $page->where('articles.data.0.id', $article->id));
        $this->assertSame(1, $article->refresh()->bookmarks_count);
        $this->actingAs(User::factory()->create())->get('/account/articles')->assertInertia(fn (AssertableInertia $page) => $page->has('articles.data', 0));
        $this->actingAs($reader)->post("/articles/{$article->id}/save");
        $this->assertSame(0, $article->refresh()->bookmarks_count);
        $this->post('/articles/'.$this->draft()->id.'/save')->assertNotFound();
    }

    public function test_visits_are_counted_once_and_never_for_the_author_or_staff(): void
    {
        $article = $this->published();
        // One reader keeps one session cookie.
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
        $send = fn (array $data) => $this->postJson("/articles/{$article->id}/events", $data);
        $send(['event' => 'view', 'referrer' => 'https://www.google.co.za/'])->assertNoContent();
        $send(['event' => 'view']);
        $send(['event' => 'engagement', 'seconds' => 90]);
        $send(['event' => 'share']);
        $send(['event' => 'helpful']);
        $send(['event' => 'not_helpful']);
        $send(['event' => 'profile']);
        $send(['event' => 'views_count'])->assertUnprocessable();
        $this->actingAs($article->therapist->user);
        $send(['event' => 'view']);
        $this->actingAs($this->editor());
        $send(['event' => 'view']);

        $article->refresh();
        $this->assertSame([1, 1, 1, 0], [$article->views_count, $article->shares_count, $article->helpful_count, $article->not_helpful_count]);
        $this->assertDatabaseHas('article_daily_stats', ['article_id' => $article->id, 'visitors' => 1, 'from_search' => 1, 'engaged_seconds' => 90, 'profile_clicks' => 1]);

        // An author sees totals, never people or what readers did with other practitioners.
        $props = $this->actingAs($article->therapist->user)->get('/practice/articles/statistics')->assertOk()->viewData('page')['props'];
        $this->assertSame(1, $props['totals']['views']);
        $this->assertStringNotContainsString('visitor"', (string) json_encode($props['totals']));
        $this->assertStringNotContainsString('other_', (string) json_encode([$props['totals'], $props['best']]));
    }

    public function test_an_enquiry_after_reading_is_credited_to_the_article(): void
    {
        $article = $this->published();
        $stats = app(ArticleStats::class);
        $request = Request::create('/');
        $request->setLaravelSession(app('session.store'));
        $stats->credit($request, $article->therapist, 'enquiries');
        $this->assertSame(0, (int) $article->dailyStats()->sum('enquiries'));

        $stats->remember($request, $article);
        $stats->credit($request, $article->therapist, 'enquiries');
        $stats->credit($request, $article->therapist, 'bookings');
        $stats->credit($request, Therapist::factory()->listed()->create(), 'bookings');
        $this->assertDatabaseHas('article_daily_stats', ['article_id' => $article->id, 'enquiries' => 1, 'bookings' => 1, 'other_bookings' => 1]);
    }

    public function test_a_report_reaches_the_editors_and_nobody_else(): void
    {
        $article = $this->published();
        $this->post("/articles/{$article->id}/report", ['reason' => 'nonsense'])->assertSessionHasErrors('reason');
        $this->post("/articles/{$article->id}/report", $this->human(['reason' => 'harmful', 'description' => 'It tells people to stop their medicine.']))->assertSessionHasNoErrors();
        $report = ArticleReport::firstOrFail();
        $this->get("/articles/{$article->slug}")->assertDontSee('stop their medicine');
        $this->actingAs($article->therapist->user)->get("/practice/articles/{$article->id}")->assertOk()->assertDontSee('stop their medicine');
        $this->actingAs($this->editor())->get('/admin/articles/reports')->assertInertia(fn (AssertableInertia $page) => $page->where('reports.data.0.is_urgent', true));
        $this->post("/admin/articles/reports/{$report->id}", ['outcome' => 'We asked the author to correct it.'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $report->refresh()->status);
    }

    public function test_citations_are_numbered_and_the_contribute_page_explains_ownership(): void
    {
        $article = $this->published(with: ['references' => [['key' => 'abcd', 'title' => 'A real book', 'doi' => '10.1000/xyz123']], 'content' => '<p>'.str_repeat('Rest comes easier when the day has a gentle end. ', 20).'<sup data-ref="abcd"></sup></p>']);
        $this->get("/articles/{$article->slug}")->assertInertia(fn (AssertableInertia $page) => $page->where('article.html', fn (string $html) => str_contains($html, '#reference-1'))->where('article.references.0.url', 'https://doi.org/10.1000/xyz123'));
        $this->get('/contribute')->assertOk()->assertSee('You own your article.')->assertInertia(fn (AssertableInertia $page) => $page->where('start', '/join'));
        $this->actingAs($article->therapist->user)->get('/contribute')->assertInertia(fn (AssertableInertia $page) => $page->where('start', '/practice/articles'));
    }

    public function test_lists_do_not_ask_the_database_again_for_every_article(): void
    {
        $author = Therapist::factory()->listed()->create();
        $count = function (): int {
            Cache::flush();
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });
            $this->get('/articles/search')->assertOk();

            return $queries;
        };
        $this->published($author);
        $one = $count();
        $this->published($author, ['title' => 'Another article about rest']);
        $this->published($author, ['title' => 'A third article about rest']);
        $this->assertSame(3, Article::live()->count());
        $this->assertLessThanOrEqual($one, $count());
    }

    /** @return array{category_id: int, subcategory_id: int} */
    private function category(string $slug): array
    {
        $category = ArticleCategory::where('slug', $slug)->firstOrFail();

        return ['category_id' => (int) $category->parent_id, 'subcategory_id' => $category->id];
    }
}
