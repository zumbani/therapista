<?php

namespace Tests\Feature;

use App\Enums\ArticleStatus;
use App\Enums\Role;
use App\Models\Article;
use App\Models\MediaFile;
use App\Models\SubscriptionFeature;
use App\Models\Therapist;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Services\Articles\ArticleWorkflow;
use App\Services\MediaLibrary;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\WritesArticles;
use Tests\TestCase;

/** Writing an article, sending it in, and what editors do with it. */
class ArticleDeskTest extends TestCase
{
    use WritesArticles;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_a_practitioner_starts_a_draft_and_it_saves_by_itself(): void
    {
        $author = Therapist::factory()->listed()->create();
        $this->actingAs($author->user)->post('/practice/articles')->assertRedirect();
        $article = Article::firstOrFail();
        // Opening the editor again without writing anything does not leave empty drafts behind.
        $this->post('/practice/articles');
        $this->assertSame(1, Article::count());

        $this->saveAs($author->user, $article, ['title' => 'First words', 'content' => '<p>Hello</p>', 'autosave' => true])->assertOk()->assertJsonPath('version', 2);
        $this->saveAs($author->user, $article, ['title' => 'First words', 'content' => '<p>Hello again</p>', 'autosave' => true])->assertOk();
        $this->assertSame('<p>Hello again</p>', $article->refresh()->content);
        $this->assertSame(ArticleStatus::Draft, $article->status);
        $this->assertSame(1, $article->revisions()->count(), 'Automatic saves in a short time are one version.');
    }

    public function test_two_windows_cannot_overwrite_each_other(): void
    {
        $article = $this->draft();
        $author = $article->therapist->user;
        $opened = $article->lock_version;
        $this->saveAs($author, $article, ['title' => 'From the first window'], $opened)->assertOk();
        $this->saveAs($author, $article, ['title' => 'From the second window'], $opened)->assertStatus(409)->assertJsonPath('version', $opened + 1);
        $this->assertSame('From the first window', $article->refresh()->title);
    }

    public function test_an_earlier_version_can_be_restored(): void
    {
        $article = $this->draft();
        $author = $article->therapist->user;
        $first = $article->revisions()->firstOrFail();
        $this->saveAs($author, $article, ['title' => 'Something quite different'])->assertOk();
        $this->actingAs($author)->post("/practice/articles/{$article->id}/versions/{$first->id}")->assertRedirect();
        $this->assertSame('Sleeping better when you worry', $article->refresh()->title);

        $other = $this->draft($article->therapist);
        $this->post("/practice/articles/{$other->id}/versions/{$first->id}")->assertNotFound();
    }

    public function test_an_unfinished_article_or_one_without_the_declarations_is_not_sent(): void
    {
        $article = $this->draft(with: ['content' => '<p>Too short.</p>', 'tags' => []]);
        $this->actingAs($article->therapist->user);
        $this->post("/practice/articles/{$article->id}/submit", self::DECLARATIONS)->assertSessionHasErrors(['content', 'tags']);
        $this->post("/practice/articles/{$article->id}/submit", [...self::DECLARATIONS, 'licence' => false])->assertSessionHasErrors('licence');
        $this->assertSame(ArticleStatus::Draft, $article->refresh()->status);
    }

    public function test_the_whole_way_from_submission_to_publication(): void
    {
        Notification::fake();
        $article = $this->draft();
        $author = $article->therapist->user;
        $editor = $this->editor();

        $this->actingAs($author)->post("/practice/articles/{$article->id}/submit", self::DECLARATIONS)->assertSessionHasNoErrors();
        $this->assertSame(ArticleStatus::Submitted, $article->refresh()->status);
        $this->assertDatabaseHas('consent_records', ['purpose' => 'article_licence', 'user_id' => $author->id]);
        $this->saveAs($author, $article, ['title' => 'Changed behind your back'])->assertForbidden();
        $this->get('/articles/sleeping-better-when-you-worry')->assertNotFound();

        $this->actingAs($editor)->get('/admin/articles')->assertInertia(fn (AssertableInertia $page) => $page->where('queued', 1)->where('articles.data.0.id', $article->id));
        $this->act($article, 'start');
        $this->assertSame(ArticleStatus::UnderReview, $article->refresh()->status);
        $this->post("/admin/articles/{$article->id}/request-changes", ['comments' => ''])->assertSessionHasErrors('comments');
        $this->act($article, 'request-changes', ['comments' => 'Please say where the figures come from.']);
        $this->assertSame(ArticleStatus::ChangesRequested, $article->refresh()->status);

        $this->actingAs($author)->get("/practice/articles/{$article->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->where('feedback.0.comments', fn (string $text) => str_contains($text, 'where the figures come from')));
        $this->saveAs($author, $article, ['excerpt' => 'A better introduction that says what the article is about.'])->assertOk();
        $this->post("/practice/articles/{$article->id}/submit", self::DECLARATIONS)->assertSessionHasNoErrors();
        $this->assertSame(ArticleStatus::Resubmitted, $article->refresh()->status);

        $this->actingAs($editor);
        $this->act($article, 'approve');
        $this->assertSame(ArticleStatus::Approved, $article->refresh()->status);
        $this->get('/articles/sleeping-better-when-you-worry')->assertNotFound();
        $this->act($article, 'publish');
        $this->assertSame(ArticleStatus::Published, $article->refresh()->status);
        auth()->logout();
        $this->get('/articles/sleeping-better-when-you-worry')->assertOk()->assertDontSee('where the figures come from');

        $this->assertSame(['submitted', 'under_review', 'changes_requested', 'resubmitted', 'approved', 'published'], $article->statusChanges()->oldest('id')->get()->map(fn ($row) => $row->to_status->value)->all());
        $titles = Notification::sent($author, PlatformNotification::class)->map(fn (PlatformNotification $row) => $row->subject)->all();

        foreach (['We received your article', 'Your article is being reviewed', 'Your article needs changes', 'Your article is approved', 'Your article is published'] as $title) {
            $this->assertContains($title, $titles);
        }

        $this->assertContains('Article submitted', Notification::sent($editor, PlatformNotification::class)->map(fn (PlatformNotification $row) => $row->subject)->all());
    }

    public function test_an_article_can_be_rejected_with_a_reason(): void
    {
        $article = $this->draft();
        app(ArticleWorkflow::class)->submit($article, $article->therapist->user);
        $this->actingAs($this->editor())->post("/admin/articles/{$article->id}/reject")->assertSessionHasErrors('comments');
        $this->act($article, 'reject', ['comments' => 'This is an advertisement.']);
        $this->assertSame(ArticleStatus::Rejected, $article->refresh()->status);
        $this->assertDatabaseMissing('article_reviews', ['comments' => 'This is an advertisement.']);
        $this->post("/admin/articles/{$article->id}/publish")->assertSessionHasErrors('form');
    }

    public function test_a_scheduled_article_appears_at_its_time_in_south_africa(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $article = $this->draft();
        app(ArticleWorkflow::class)->submit($article, $article->therapist->user);
        $this->actingAs($this->editor());
        $this->act($article, 'approve');
        $this->post("/admin/articles/{$article->id}/schedule", ['at' => '2027-02-01T09:00'])->assertSessionHasErrors('scheduled_at');
        $this->act($article, 'schedule', ['at' => '2027-03-02T09:00']);
        $this->assertSame('2027-03-02 07:00:00', $article->refresh()->scheduled_at->toDateTimeString());

        $this->travelTo('2027-03-02 06:59:00');
        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertSame(ArticleStatus::Scheduled, $article->refresh()->status);
        $this->travelTo('2027-03-02 07:00:30');
        $this->artisan('articles:publish-scheduled')->assertSuccessful();
        $this->assertSame(ArticleStatus::Published, $article->refresh()->status);
        $this->get('/articles/sleeping-better-when-you-worry')->assertOk();
    }

    public function test_readers_keep_the_approved_text_while_changes_wait(): void
    {
        $article = $this->published();
        $author = $article->therapist->user;
        $this->saveAs($author, $article, ['title' => 'A new title for this article', 'slug' => 'a-new-title'])->assertOk();
        $this->assertSame('Sleeping better when you worry', $article->refresh()->title);
        $this->assertSame(ArticleStatus::Published, $article->status);
        $this->post("/practice/articles/{$article->id}/submit", self::DECLARATIONS)->assertSessionHasNoErrors();
        $this->get('/articles/sleeping-better-when-you-worry')->assertOk()->assertDontSee('A new title for this article');

        $this->actingAs($this->editor());
        $this->act($article, 'approve');
        $this->get('/articles/sleeping-better-when-you-worry')->assertRedirect('/articles/a-new-title');
        $this->get('/articles/a-new-title')->assertOk()->assertSee('A new title for this article');

        // Rejected changes leave the article as it was.
        $this->saveAs($author, $article, ['title' => 'Worse than before, sorry'])->assertOk();
        app(ArticleWorkflow::class)->submit($article->refresh(), $author);
        $this->actingAs($this->editor());
        $this->act($article, 'reject', ['comments' => 'The old title is better.']);
        $this->assertSame([ArticleStatus::Published, null, 'A new title for this article'], [$article->refresh()->status, $article->pending, $article->title]);
    }

    public function test_an_article_can_be_unpublished_archived_and_restored(): void
    {
        $article = $this->published();
        $url = "/articles/{$article->slug}";
        $this->actingAs($this->editor());
        $this->act($article, 'unpublish', ['comments' => 'We are checking a complaint.']);
        $this->get($url)->assertNotFound();
        $this->act($article, 'publish');
        $this->get($url)->assertOk();
        $this->act($article, 'archive');
        $this->assertSame(ArticleStatus::Archived, $article->refresh()->status);
        $this->get($url)->assertNotFound();
        $this->act($article, 'restore');
        $this->assertSame(ArticleStatus::Approved, $article->refresh()->status);

        $this->delete("/admin/articles/{$article->id}")->assertRedirect();
        $this->assertSoftDeleted($article);
        $this->post("/admin/articles/{$article->id}/undelete")->assertRedirect();
        $this->assertSame(ArticleStatus::Archived, $article->refresh()->status);
    }

    public function test_only_the_author_and_editors_can_reach_an_unpublished_article(): void
    {
        $article = $this->draft();
        $other = Therapist::factory()->listed()->create();
        $base = "/practice/articles/{$article->id}";

        foreach ([$base, "{$base}/preview"] as $url) {
            $this->actingAs($article->therapist->user)->get($url)->assertOk();
            $this->actingAs($other->user)->get($url)->assertForbidden();
        }

        $this->saveAs($other->user, $article, ['title' => 'Taken over'])->assertForbidden();
        $this->post("{$base}/submit", self::DECLARATIONS)->assertForbidden();
        $this->delete($base)->assertForbidden();
        $this->post("{$base}/duplicate")->assertForbidden();
        $this->get("/practice/articles/statistics?article={$article->id}")->assertNotFound();
        $this->get('/admin/articles')->assertForbidden();
        $this->post("/admin/articles/{$article->id}/approve")->assertForbidden();
        $this->actingAs(User::factory()->staff(Role::SupportAdministrator)->create())->get("/admin/articles/{$article->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/practice/articles')->assertForbidden();
        $this->assertSame(1, Article::count());
    }

    public function test_the_package_verification_and_a_pause_decide_who_may_write(): void
    {
        $basic = Therapist::factory()->listed('basic')->create();
        $this->actingAs($basic->user)->post('/practice/articles')->assertRedirect();
        $basic->subscription->plan->features()->updateExistingPivot(SubscriptionFeature::where('key', 'articles')->value('id'), ['is_enabled' => false]);
        app(SubscriptionEntitlementService::class)->flush();
        $this->actingAs($basic->user)->post('/practice/articles')->assertForbidden();

        $article = $this->draft();
        $author = $article->therapist;
        $author->update(['verification_status' => 'pending']);
        $this->saveAs($author->user->fresh(), $article, ['title' => 'Still allowed to write this'])->assertOk();
        $this->post("/practice/articles/{$article->id}/submit", self::DECLARATIONS)->assertForbidden();

        $this->actingAs($this->editor())->put("/admin/articles/contributors/{$author->id}", ['is_paused' => true, 'pause_reason' => 'Copied work'])->assertSessionHasNoErrors();
        $this->actingAs($author->user->fresh())->post('/practice/articles')->assertForbidden();
    }

    public function test_nobody_decides_about_their_own_article(): void
    {
        $article = $this->draft();
        $author = $article->therapist->user;
        $author->forceFill(User::factory()->withTwoFactor()->raw(['email' => $author->email]))->save();
        $author->assignRole(Role::Administrator->value);
        app(ArticleWorkflow::class)->submit($article, $author);
        $this->actingAs($author->fresh())->post("/admin/articles/{$article->id}/approve")->assertForbidden();
    }

    public function test_an_author_cannot_set_anything_that_is_not_theirs_to_decide(): void
    {
        $article = $this->draft();
        $other = Therapist::factory()->listed()->create();
        $this->saveAs($article->therapist->user, $article, [
            'status' => 'published', 'published_at' => now()->toDateTimeString(), 'therapist_id' => $other->id, 'is_pinned' => true, 'views_count' => 5000,
            'service_ids' => [$other->services()->value('id')],
        ])->assertOk();
        $article->refresh();
        $this->assertSame([ArticleStatus::Draft, null, false, 0], [$article->status, $article->published_at, $article->is_pinned, $article->views_count]);
        $this->assertNotSame($other->id, $article->therapist_id);
        $this->assertSame(0, $article->services()->count());
    }

    public function test_dangerous_html_and_other_peoples_pictures_are_removed(): void
    {
        $article = $this->draft();
        $theirs = app(MediaLibrary::class)->add(UploadedFile::fake()->image('theirs.jpg', 400, 300), Therapist::factory()->listed()->create());
        $own = MediaFile::where('therapist_id', $article->therapist_id)->firstOrFail();
        $this->saveAs($article->therapist->user, $article, ['featured_image' => $theirs->path, 'content' => '<p onclick="steal()">Safe <a href="javascript:alert(1)">words</a></p><script>alert(1)</script>'
            .'<img src="https://tracker.example/p.gif"><iframe src="https://evil.example"></iframe><figure><img src="/storage/'.$theirs->path.'"></figure><figure><img src="/storage/'.$own->path.'" alt="Mine"></figure>'
            .'<div data-video="youtube:dQw4w9WgXcQ"></div><div data-video="evil:1">text</div>'])->assertOk();
        $html = $article->refresh()->content;

        foreach (['onclick', 'javascript', 'script', 'tracker', 'iframe', $theirs->path, 'evil'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }

        $this->assertStringContainsString($own->path, $html);
        $this->assertStringContainsString('youtube:dQw4w9WgXcQ', $html);
        $this->assertNull($article->featured_image);
    }

    public function test_pictures_need_a_description_and_a_licence_and_belong_to_one_practitioner(): void
    {
        $article = $this->draft();
        $this->actingAs($article->therapist->user);
        $file = fn () => UploadedFile::fake()->image('new.png', 600, 400);
        $this->postJson('/practice/articles/pictures', ['file' => $file()])->assertUnprocessable()->assertJsonValidationErrors(['alt', 'licence']);
        $this->postJson('/practice/articles/pictures', ['file' => UploadedFile::fake()->create('shell.php', 5, 'text/x-php'), 'alt' => 'x', 'licence' => true])->assertUnprocessable();
        $id = $this->postJson('/practice/articles/pictures', ['file' => $file(), 'alt' => 'A quiet street', 'licence' => true])->assertCreated()->json('id');
        $this->getJson('/practice/articles/pictures')->assertJsonPath('total', 2);

        $this->actingAs(Therapist::factory()->listed()->create()->user);
        $this->getJson('/practice/articles/pictures')->assertJsonPath('total', 0);
        $this->deleteJson("/practice/articles/pictures/{$id}")->assertNotFound();
    }

    public function test_two_articles_never_share_an_address(): void
    {
        $first = $this->published();
        $second = $this->published();
        $this->assertSame(['sleeping-better-when-you-worry', 'sleeping-better-when-you-worry-2'], [$first->slug, $second->slug]);
        $draft = $this->draft();

        foreach ([$first->slug, 'anxiety', 'search'] as $taken) {
            $this->saveAs($draft->therapist->user, $draft, ['slug' => $taken])->assertUnprocessable()->assertJsonValidationErrors('slug');
        }
    }

    public function test_authors_delete_only_drafts_they_never_sent(): void
    {
        $draft = $this->draft();
        $this->actingAs($draft->therapist->user)->delete("/practice/articles/{$draft->id}")->assertRedirect();
        $this->assertSoftDeleted($draft);
        $article = $this->published($draft->therapist);
        $this->delete("/practice/articles/{$article->id}")->assertForbidden();
    }

    /** @param array<string, mixed> $data */
    private function act(Article $article, string $action, array $data = []): void
    {
        $this->post("/admin/articles/{$article->id}/{$action}", $data)->assertRedirect()->assertSessionHasNoErrors();
    }
}
