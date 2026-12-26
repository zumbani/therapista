<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\ArticleStatus;
use App\Exceptions\ArticleConflictException;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticleDeskPresenter;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Requests\ArticleRequest;
use App\Models\Article;
use App\Models\ArticleRevision;
use App\Models\MediaFile;
use App\Models\Therapist;
use App\Services\Articles\ArticleChecks;
use App\Services\Articles\ArticleReports;
use App\Services\Articles\ArticleWorkflow;
use App\Services\Articles\ArticleWriter;
use App\Services\MediaLibrary;
use App\Services\SeoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** My Articles: writing, sending in and following one's own articles. */
class ArticleController extends Controller
{
    public function __construct(private readonly ArticleWriter $writer, private readonly ArticleWorkflow $workflow, private readonly ArticleDeskPresenter $desk) {}

    public function index(Request $request, Therapist $therapist, ArticleReports $reports): Response
    {
        $filter = $request->validate(['show' => ['nullable', 'in:'.implode(',', ArticleStatus::values())], 'q' => ['nullable', 'string', 'max:100']]);
        $show = isset($filter['show']) ? ArticleStatus::from($filter['show']) : null;
        $counts = $therapist->articles()->toBase()->selectRaw('COALESCE(pending_status, status) AS stands, COUNT(*) AS total')->groupBy('stands')->pluck('total', 'stands');
        $count = fn (ArticleStatus ...$statuses) => (int) collect($statuses)->sum(fn (ArticleStatus $status) => $counts->get($status->value, 0));

        return Inertia::render('therapist/articles/Index', [
            'canWrite' => $request->user()->can('create', Article::class),
            'isPaused' => $therapist->contributor?->is_paused === true,
            'pauseReason' => $therapist->contributor?->is_paused === true ? $therapist->contributor->pause_reason : null,
            'isVerified' => $therapist->isVerified(),
            'overview' => [
                'total' => (int) $counts->sum(),
                'published' => $therapist->articles()->where('status', ArticleStatus::Published)->count(),
                'draft' => $count(ArticleStatus::Draft),
                'submitted' => $count(ArticleStatus::Submitted, ArticleStatus::Resubmitted, ArticleStatus::UnderReview),
                'changes_requested' => $count(ArticleStatus::ChangesRequested),
                'rejected' => $count(ArticleStatus::Rejected),
            ],
            'totals' => $reports->totals($therapist->articles()->select('id')),
            'statuses' => ArticleStatus::options(),
            'show' => $show?->value,
            'q' => $filter['q'] ?? '',
            'articles' => $therapist->articles()->with('category')
                ->when($show, fn (Builder $query) => $query->where(fn (Builder $either) => $either->where('status', $show)->orWhere('pending_status', $show)))
                ->when($show === null, fn (Builder $query) => $query->where('status', '!=', ArticleStatus::Archived))
                ->when($filter['q'] ?? null, fn (Builder $query, string $term) => $query->whereLike('title', '%'.addcslashes($term, '%_\\').'%'))
                ->latest('updated_at')->paginate(20)->withQueryString()->through(fn (Article $article) => [
                    ...$this->desk->row($article),
                    'can' => collect(['update', 'archive', 'restore', 'delete'])->mapWithKeys(fn (string $ability) => [$ability => $request->user()->can($ability, $article)]),
                ]),
        ]);
    }

    public function store(Therapist $therapist): RedirectResponse
    {
        Gate::authorize('create', Article::class);

        return to_route('therapist.articles.edit', $this->writer->start($therapist));
    }

    public function edit(Request $request, Article $article): Response
    {
        Gate::authorize('view', $article);

        return Inertia::render('therapist/articles/Edit', [
            ...$this->desk->editor($article),
            'canEdit' => $request->user()->can('update', $article),
            'isVerified' => $request->user()->therapist?->isVerified() === true,
        ]);
    }

    /** Called by the editor in the background, so it answers with data instead of a page. */
    public function update(ArticleRequest $request, Article $article): JsonResponse
    {
        Gate::authorize('update', $article);

        try {
            $article = $this->writer->save($article, $request->validated(), (int) $request->validated('version'), $request->user(), $request->boolean('autosave') ? 'autosave' : 'saved');
        } catch (ArticleConflictException) {
            return response()->json(['version' => $article->refresh()->lock_version], 409);
        }

        return response()->json($this->saved($article));
    }

    /** @return array<string, mixed> */
    private function saved(Article $article): array
    {
        return [
            'version' => $article->lock_version, 'saved_at' => $this->desk->date(now(), 'H:i'), 'slug' => $this->writer->document($article)['slug'],
            'missing' => (object) app(ArticleChecks::class)->missing($article), 'warnings' => app(ArticleChecks::class)->warnings($article),
        ];
    }

    public function submit(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('submit', $article);
        $data = $request->validate([
            'accuracy' => ['accepted'], 'confidentiality' => ['accepted'], 'rights' => ['accepted'], 'licence' => ['accepted'],
            'preferred_publish_at' => ['nullable', 'date'],
        ], ['*.accepted' => 'Please confirm this before you send the article.']);

        // A date that has passed by the time an editor reads it does no harm.
        $article->update(['preferred_publish_at' => filled($data['preferred_publish_at'] ?? null) ? now()->parse($data['preferred_publish_at'], config('therapista.timezone'))->utc() : null]);
        $this->workflow->submit($article, $request->user(), $request->ip());

        return $this->done('Sent to our editors. We will let you know what they decide.', to_route('therapist.articles'));
    }

    public function preview(Article $article, KnowledgePresenter $presenter, SeoService $seo): Response
    {
        Gate::authorize('view', $article);
        $preview = $this->writer->preview($article);

        return Inertia::render('marketplace/articles/Article', [
            'article' => $presenter->page($preview, isPreview: true), 'author' => $presenter->author($article->therapist), 'disclaimer' => $presenter->disclaimer(),
            'related' => [], 'practitioners' => null, 'isSaved' => false, 'isPreview' => true, 'reasons' => [], 'challenge' => null,
            'seo' => $seo->page($preview->name(), (string) $preview->excerpt, index: false),
        ]);
    }

    public function duplicate(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('view', $article);
        Gate::authorize('create', Article::class);
        $document = $this->writer->document($article);
        $copy = $article->therapist->articles()->create(['slug' => Article::placeholderAddress(), 'suggested_reading' => []]);
        $this->writer->save($copy, [...$document, 'title' => mb_substr("Copy of {$document['title']}", 0, 200), 'slug' => null, 'seo_title' => null, 'seo_description' => null], null, $request->user());

        return $this->done('Copied. This is the new draft.', to_route('therapist.articles.edit', $copy));
    }

    public function restoreVersion(Request $request, Article $article, ArticleRevision $revision): RedirectResponse
    {
        Gate::authorize('update', $article);
        abort_unless($revision->article_id === $article->id, 404);
        $this->writer->save($article, $revision->revision_content, null, $request->user(), 'restored');

        return $this->done("Version {$revision->revision_number} is back in the editor.", to_route('therapist.articles.edit', $article));
    }

    public function discard(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('update', $article);
        $this->workflow->discardChanges($article, $request->user());

        return $this->done('Your changes are gone. The published article stays as it was.', to_route('therapist.articles'));
    }

    public function archive(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('archive', $article);
        $this->workflow->archive($article, $request->user());

        return $this->done('Archived.');
    }

    public function restore(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('restore', $article);
        $this->workflow->restore($article, $request->user());

        return $this->done('Restored.');
    }

    public function destroy(Request $request, Article $article): RedirectResponse
    {
        Gate::authorize('delete', $article);
        $this->workflow->delete($article, $request->user());

        return $this->done('Draft deleted.', to_route('therapist.articles'));
    }

    public function analytics(Request $request, Therapist $therapist, ArticleReports $reports): Response
    {
        $days = in_array($request->integer('days'), [7, 90, 365], true) ? $request->integer('days') : 30;
        $article = $request->filled('article') ? $therapist->articles()->findOrFail($request->integer('article')) : null;

        return Inertia::render('therapist/articles/Analytics', [
            'days' => $days,
            'article' => $article === null ? null : ['id' => $article->id, 'title' => $article->name()],
            ...$reports->forAuthor($article === null ? $therapist->articles()->select('id') : $therapist->articles()->whereKey($article->id)->select('id'), $days),
        ]);
    }

    // The author's own pictures ------------------------------------------------------

    public function media(Request $request, Therapist $therapist): JsonResponse
    {
        $term = $request->string('q')->trim()->toString();

        return response()->json(MediaFile::where('therapist_id', $therapist->id)
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $either) => $either->whereLike('name', "%{$term}%")->orWhereLike('alt', "%{$term}%")))
            ->latest('id')->paginate(24)->through(fn (MediaFile $file) => $file->toListItem()));
    }

    public function addMedia(Request $request, Therapist $therapist, MediaLibrary $library): JsonResponse
    {
        Gate::authorize('create', Article::class);
        $data = $request->validate([
            'file' => ['required', 'file'], 'alt' => ['required', 'string', 'max:255'], 'caption' => ['nullable', 'string', 'max:300'], 'credit' => ['nullable', 'string', 'max:200'], 'licence' => ['accepted'],
        ], ['licence.accepted' => 'Confirm that you may publish this picture.', 'alt.required' => 'Say what the picture shows, for people who cannot see it.']);
        $media = $library->add($data['file'], $therapist);
        $media->update(['alt' => $data['alt'], 'caption' => $data['caption'] ?? null, 'credit' => $data['credit'] ?? null, 'licence_confirmed_at' => now()]);

        return response()->json($media->toListItem(), 201);
    }

    public function updateMedia(Request $request, Therapist $therapist, int $media): JsonResponse
    {
        $file = MediaFile::where('therapist_id', $therapist->id)->findOrFail($media);
        $file->update($request->validate(['alt' => ['required', 'string', 'max:255'], 'caption' => ['nullable', 'string', 'max:300'], 'credit' => ['nullable', 'string', 'max:200']]));

        return response()->json($file->toListItem());
    }

    public function deleteMedia(Therapist $therapist, MediaLibrary $library, int $media): JsonResponse
    {
        $library->remove(MediaFile::where('therapist_id', $therapist->id)->findOrFail($media));

        return response()->json(['deleted' => true]);
    }

    private function done(string $message, ?RedirectResponse $to = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $to ?? back();
    }
}
