<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArticlePlacement;
use App\Enums\ArticleStatus;
use App\Enums\Permission;
use App\Exceptions\ArticleConflictException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticleDeskPresenter;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Requests\ArticleRequest;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticlePlacementRow;
use App\Models\ArticleReport;
use App\Models\MediaFile;
use App\Models\Province;
use App\Models\Therapist;
use App\Services\Articles\ArticleCache;
use App\Services\Articles\ArticleChecks;
use App\Services\Articles\ArticleWorkflow;
use App\Services\Articles\ArticleWriter;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The editors' desk: the review queue, every article, and what may be done with each. */
class ArticleController extends Controller
{
    public function __construct(private readonly ArticleDeskPresenter $desk, private readonly ArticleWorkflow $workflow, private readonly ArticleCache $cache)
    {
        Gate::authorize(Permission::ManageContent->value);
    }

    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'view' => ['nullable', 'in:queue,all,deleted'], 'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'integer'], 'author' => ['nullable', 'integer'],
            'province' => ['nullable', 'integer'], 'status' => ['nullable', Rule::enum(ArticleStatus::class)],
        ]);
        $view = $filter['view'] ?? 'queue';
        $articles = Article::with(['category', 'therapist.disciplines', 'therapist.locations.province'])
            ->when($view === 'queue', fn (Builder $query) => $query->inQueue()->orderByDesc('is_urgent')->orderBy('submitted_at'))
            ->when($view === 'all', fn (Builder $query) => $query->latest('updated_at'))
            ->when($view === 'deleted', fn (Builder $query) => $query->onlyTrashed()->latest('deleted_at'))
            ->when($filter['q'] ?? null, function (Builder $query, string $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $either) => $either->whereLike('title', $like)->orWhereHas('therapist', fn (Builder $author) => $author->whereLike('display_name', $like)));
            })
            ->when($filter['category'] ?? null, fn (Builder $query, int|string $id) => $query->where(fn (Builder $either) => $either->where('category_id', $id)->orWhere('subcategory_id', $id)))
            ->when($filter['author'] ?? null, fn (Builder $query, int|string $id) => $query->where('therapist_id', $id))
            ->when($filter['province'] ?? null, fn (Builder $query, int|string $id) => $query->whereHas('therapist.locations', fn (Builder $place) => $place->where('province_id', $id)))
            ->when($filter['status'] ?? null, fn (Builder $query, string $status) => $query->where(fn (Builder $either) => $either->where('status', $status)->orWhere('pending_status', $status)))
            ->paginate(25)->withQueryString()->through(fn (Article $article) => [
                ...$this->desk->row($article),
                'author' => $article->therapist->display_name,
                'profession' => $article->therapist->primaryDiscipline()?->name,
                'province' => $article->therapist->locations->first()?->province?->name,
                'is_urgent' => $article->is_urgent,
                'waiting' => $view === 'queue' ? $article->submitted_at?->diffForHumans() : null,
            ]);

        return Inertia::render('admin/articles/Index', [
            'view' => $view,
            'filter' => (object) $filter,
            'articles' => $articles,
            'queued' => Article::inQueue()->count(),
            'statuses' => ArticleStatus::options(),
            'categories' => ArticleCategory::whereNull('parent_id')->orderBy('sort_order')->get()->map(fn (ArticleCategory $row) => ['value' => $row->id, 'label' => $row->name]),
            'authors' => Therapist::has('articles')->orderBy('display_name')->get(['id', 'display_name'])->map(fn (Therapist $row) => ['value' => $row->id, 'label' => $row->display_name]),
            'provinces' => Province::orderBy('sort_order')->get(['id', 'name'])->map(fn (Province $row) => ['value' => $row->id, 'label' => $row->name]),
        ]);
    }

    public function show(Request $request, ArticleWriter $writer, KnowledgePresenter $presenter, ArticleChecks $checks, Article $article): Response
    {
        $status = $article->workingStatus();
        $canManage = $request->user()->can('manage', $article);

        return Inertia::render('admin/articles/Show', [
            'article' => [
                ...$this->desk->row($article), 'is_urgent' => $article->is_urgent, 'is_pinned' => $article->is_pinned, 'is_deleted' => $article->trashed(),
                'preferred' => $this->desk->date($article->preferred_publish_at, 'j M Y, H:i'), 'live_url' => $article->isLive() ? "/articles/{$article->slug}" : null,
                'scheduled_input' => ($article->scheduled_at ?? $article->preferred_publish_at)?->setTimezone(config('therapista.timezone'))->format('Y-m-d\TH:i'),
            ],
            'page' => $presenter->page($writer->preview($article), isPreview: true),
            'author' => [...$presenter->author($article->therapist), 'id' => $article->therapist_id],
            'search' => ['title' => $writer->document($article)['seo_title'], 'description' => $writer->document($article)['seo_description'], 'slug' => $writer->document($article)['slug']],
            'changed' => $this->changed($writer, $article),
            'warnings' => $checks->warnings($article),
            'missing' => array_values($checks->missing($article)),
            'canManage' => $canManage,
            'actions' => $canManage ? $this->actions($article, $status) : [],
            'feedback' => $this->desk->feedback($article),
            'history' => $this->desk->history($article),
            'versions' => $this->desk->versions($article),
            'placements' => ArticlePlacement::options(),
            'placed' => $article->placements()->pluck('placement'),
            'reports' => $article->reports()->latest()->limit(20)->get()->map(fn (ArticleReport $row) => ['id' => $row->id, 'reason' => $row->reason->label(), 'description' => $row->description, 'status' => $row->status, 'date' => $this->desk->date($row->created_at)]),
            'counts' => $article->only(['views_count', 'bookmarks_count', 'shares_count', 'helpful_count', 'not_helpful_count']),
        ]);
    }

    /** One address for every decision. The workflow checks whether the article is ready for it. */
    public function act(Request $request, Article $article, string $action): RedirectResponse
    {
        Gate::authorize('manage', $article);
        $editor = $request->user();
        $needsReason = in_array($action, ['reject', 'request-changes', 'comment', 'unpublish'], true);
        $data = $request->validate([
            'comments' => [$needsReason ? 'required' : 'nullable', 'string', 'min:5', 'max:5000'],
            'at' => [$action === 'schedule' ? 'required' : 'nullable', 'date'],
            'publish' => ['boolean'], 'needs_changes' => ['boolean'],
        ], ['comments.required' => 'Tell the author why.']);
        $comments = $data['comments'] ?? null;

        match ($action) {
            'start' => $this->workflow->startReview($article, $editor),
            'approve' => $this->approve($request, $article, $comments),
            'reject' => $this->workflow->reject($article, $editor, (string) $comments),
            'request-changes' => $this->workflow->requestChanges($article, $editor, (string) $comments),
            'comment' => $this->workflow->comment($article, $editor, (string) $comments),
            'publish' => $this->workflow->publish($article, $editor),
            'schedule' => $this->workflow->schedule($article, $editor, CarbonImmutable::parse($data['at'], config('therapista.timezone'))->utc()),
            'cancel-schedule' => $this->workflow->cancelSchedule($article, $editor),
            'unpublish' => $this->workflow->unpublish($article, $editor, (string) $comments, $request->boolean('needs_changes')),
            'archive' => $this->allowed('archive', $article, fn () => $this->workflow->archive($article, $editor)),
            'restore' => $this->allowed('restore', $article, fn () => $this->workflow->restore($article, $editor)),
            'urgent' => $article->update(['is_urgent' => ! $article->is_urgent]),
            'pin' => $this->pin($article),
            default => abort(404),
        };

        return $this->done(match ($action) {
            'start' => 'The review has started.', 'approve' => $request->boolean('publish') ? 'Approved and published.' : 'Approved.', 'reject' => 'The author has been told.',
            'request-changes' => 'Sent back to the author.', 'comment' => 'The author can see your comment.', 'publish' => 'Published.', 'schedule' => 'Scheduled.',
            'cancel-schedule' => 'The schedule is cancelled.', 'unpublish' => 'The article is offline.', 'archive' => 'Archived.', 'restore' => 'Restored.', default => 'Saved.',
        });
    }

    public function edit(Article $article): Response
    {
        Gate::authorize('manage', $article);

        return Inertia::render('admin/articles/Edit', $this->desk->editor($article));
    }

    public function update(ArticleRequest $request, ArticleWriter $writer, ArticleChecks $checks, Article $article): JsonResponse
    {
        Gate::authorize('manage', $article);

        try {
            $article = $writer->save($article, $request->validated(), (int) $request->validated('version'), $request->user(), 'editor');
        } catch (ArticleConflictException) {
            return response()->json(['version' => $article->refresh()->lock_version], 409);
        }

        return response()->json([
            'version' => $article->lock_version, 'saved_at' => $this->desk->date(now(), 'H:i'), 'slug' => $writer->document($article)['slug'],
            'missing' => (object) $checks->missing($article), 'warnings' => $checks->warnings($article),
        ]);
    }

    /** Pictures an editor may put in this article: the author's own and Therapista's. */
    public function media(Request $request, Article $article): JsonResponse
    {
        $term = $request->string('q')->trim()->toString();

        return response()->json(MediaFile::where('kind', 'image')->where(fn (Builder $query) => $query->whereNull('therapist_id')->orWhere('therapist_id', $article->therapist_id))
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either->whereLike('name', "%{$term}%")->orWhereLike('alt', "%{$term}%")))
            ->orderByRaw('therapist_id IS NULL')->latest('id')->paginate(24)->through(fn (MediaFile $file) => $file->toListItem()));
    }

    public function place(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('manage', $article);
        $data = $request->validate(['placements' => ['array'], 'placements.*' => [Rule::enum(ArticlePlacement::class)]]);
        $wanted = $data['placements'] ?? [];
        $article->placements()->whereNotIn('placement', $wanted)->delete();

        foreach (array_diff($wanted, $article->placements()->toBase()->pluck('placement')->all()) as $placement) {
            $article->placements()->create(['placement' => $placement, 'sort_order' => (int) ArticlePlacementRow::where('placement', $placement)->max('sort_order') + 1]);
        }

        $this->cache->flush();
        app(AuditLogger::class)->record('article.placed', $article, $article->name(), $wanted);

        return $this->done('Saved.');
    }

    public function destroy(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('manage', $article);
        $this->workflow->delete($article, $request->user());

        return $this->done('Deleted. You can still find it under Deleted.', to_route('admin.articles.index', ['view' => 'all']));
    }

    /** Brings back a deleted article, never straight to the public. */
    public function undelete(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('manage', $article);
        abort_unless($article->trashed(), 404);
        $this->workflow->undelete($article, $request->user());

        return $this->done('Restored.', to_route('admin.articles.show', $article));
    }

    private function approve(Request $request, Article $article, ?string $comments): void
    {
        $isUpdate = $article->pending !== null;
        $this->workflow->approve($article, $request->user(), $comments);

        if ($request->boolean('publish') && ! $isUpdate) {
            $this->workflow->publish($article, $request->user());
        }
    }

    private function pin(Article $article): void
    {
        $article->update(['is_pinned' => ! $article->is_pinned]);
        $this->cache->flush();
    }

    private function allowed(string $ability, Article $article, Closure $do): void
    {
        Gate::authorize($ability, $article);
        $do();
    }

    /** @return list<string> */
    private function actions(Article $article, ArticleStatus $status): array
    {
        if ($article->trashed()) {
            return ['undelete'];
        }

        return array_keys(array_filter([
            'start' => in_array($status, [ArticleStatus::Submitted, ArticleStatus::Resubmitted], true),
            'approve' => $status->isInQueue(), 'request-changes' => $status->isInQueue(), 'reject' => $status->isInQueue(), 'urgent' => $status->isInQueue(),
            'publish' => in_array($article->status, [ArticleStatus::Approved, ArticleStatus::Scheduled], true) && $article->approved_at !== null,
            'schedule' => in_array($article->status, [ArticleStatus::Approved, ArticleStatus::Scheduled], true) && $article->approved_at !== null,
            'cancel-schedule' => $article->status === ArticleStatus::Scheduled,
            'unpublish' => $article->status === ArticleStatus::Published, 'pin' => $article->status === ArticleStatus::Published, 'place' => $article->status === ArticleStatus::Published,
            'edit' => $article->status !== ArticleStatus::Archived, 'comment' => true,
            'archive' => $article->status !== ArticleStatus::Archived && ! $status->isInQueue(), 'restore' => $article->status === ArticleStatus::Archived, 'delete' => true,
        ]));
    }

    /** @return list<string>|null What the waiting changes touch, or null for a new article. */
    private function changed(ArticleWriter $writer, Article $article): ?array
    {
        if ($article->pending === null) {
            return null;
        }

        $labels = [
            'title' => 'Title', 'subtitle' => 'Subtitle', 'excerpt' => 'Introduction', 'content' => 'Text', 'category_id' => 'Category', 'subcategory_id' => 'Subcategory', 'tags' => 'Tags',
            'featured_image' => 'Main picture', 'image_caption' => 'Picture caption', 'service_ids' => 'Services', 'specialisation_ids' => 'Specialisations', 'suggested_reading' => 'Suggested reading',
            'references' => 'Sources', 'seo_title' => 'Search engine title', 'seo_description' => 'Search engine description', 'slug' => 'Web address', 'ai_use' => 'Use of AI',
        ];
        $now = $writer->current($article);

        // JSON columns hand their keys back in another order, so this compares loosely on purpose.
        return array_values(array_filter($labels, fn (string $key) => ($now[$key] ?? null) != ($article->pending[$key] ?? null), ARRAY_FILTER_USE_KEY));
    }

    private function done(string $message, ?RedirectResponse $to = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $to ?? back();
    }
}
