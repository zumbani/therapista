<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArticlePlacement;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Recognition;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticlePlacementRow;
use App\Models\ArticleReport;
use App\Models\ContributorRecognition;
use App\Models\Therapist;
use App\Services\Articles\ArticleCache;
use App\Services\Articles\ArticleReports;
use App\Services\AuditLogger;
use App\Services\SubscriptionEntitlementService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Everything about the Knowledge Hub that is not one article: positions, contributors, reports and figures. */
class KnowledgeHubController extends Controller
{
    public function __construct(private readonly ArticleCache $cache, private readonly AuditLogger $audit)
    {
        Gate::authorize(Permission::ManageContent->value);
    }

    // Featured positions --------------------------------------------------------------

    public function placements(): Response
    {
        $rows = ArticlePlacementRow::with('article.therapist')->has('article')->orderBy('sort_order')->orderBy('id')->get()->groupBy(fn (ArticlePlacementRow $row) => $row->placement->value);

        return Inertia::render('admin/articles/Placements', [
            'placements' => array_map(fn (ArticlePlacement $placement) => [
                'value' => $placement->value, 'label' => $placement->label(), 'help' => $placement->help(),
                'articles' => $rows->get($placement->value, collect())->map(fn (ArticlePlacementRow $row) => [
                    'id' => $row->id, 'article_id' => $row->article_id, 'title' => $row->article->name(), 'author' => $row->article->therapist->display_name, 'is_live' => $row->article->isLive(),
                    'starts_at' => $this->input($row->starts_at), 'ends_at' => $this->input($row->ends_at), 'is_over' => $row->ends_at?->isPast() === true,
                ])->values(),
            ], ArticlePlacement::cases()),
            'articles' => Article::live()->with('therapist')->latest('published_at')->limit(500)->get(['articles.id', 'title', 'therapist_id'])->map(fn (Article $row) => ['value' => $row->id, 'label' => $row->title, 'description' => $row->therapist->display_name]),
        ]);
    }

    /** Saves one list as a whole, in the order it was put. */
    public function savePlacement(Request $request, ArticlePlacement $placement): RedirectResponse
    {
        $data = $request->validate([
            'articles' => ['array', 'max:20'], 'articles.*.article_id' => ['required', 'integer', 'distinct', Rule::exists('articles', 'id')->whereNull('deleted_at')],
            'articles.*.starts_at' => ['nullable', 'date'], 'articles.*.ends_at' => ['nullable', 'date', 'after:articles.*.starts_at'],
        ], ['articles.*.ends_at.after' => 'The end must be after the start.']);
        $zone = config('therapista.timezone');
        $utc = fn (?string $time) => blank($time) ? null : CarbonImmutable::parse($time, $zone)->utc();
        $kept = [];

        foreach ($data['articles'] ?? [] as $order => $row) {
            $kept[] = ArticlePlacementRow::updateOrCreate(['placement' => $placement, 'article_id' => $row['article_id']], ['sort_order' => $order, 'starts_at' => $utc($row['starts_at'] ?? null), 'ends_at' => $utc($row['ends_at'] ?? null)])->id;
        }

        ArticlePlacementRow::where('placement', $placement)->whereKeyNot($kept)->delete();
        $this->cache->flush();
        $this->audit->record('articles.placements', null, $placement->label());

        return $this->done('Saved. Readers see it now.');
    }

    // Contributors --------------------------------------------------------------------

    public function contributors(Request $request, SubscriptionEntitlementService $entitlements): Response
    {
        $term = $request->string('q')->trim()->toString();
        $rows = Therapist::with(['contributor', 'recognitions', 'disciplines'])
            ->withCount(['articles', 'articles as live_count' => fn ($query) => $query->live()])
            // Without a search, only people who have something to do with articles.
            ->when($term === '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->has('articles')->orHas('contributor')->orHas('recognitions')))
            ->when($term !== '', fn (Builder $query) => $query->whereLike('display_name', '%'.addcslashes($term, '%_\\').'%'))
            ->orderByDesc('live_count')->orderBy('display_name')->paginate(25)->withQueryString();

        return Inertia::render('admin/articles/Contributors', [
            'q' => $term,
            'recognitions' => Recognition::options(),
            'contributors' => $rows->through(fn (Therapist $row) => [
                'id' => $row->id, 'name' => $row->display_name, 'title' => $row->professional_title ?: $row->primaryDiscipline()?->name, 'is_verified' => $row->isVerified(),
                'articles' => (int) $row->getAttribute('articles_count'), 'live' => (int) $row->getAttribute('live_count'),
                'in_package' => $entitlements->allows($row, Feature::Articles),
                'is_paused' => $row->contributor?->is_paused === true, 'pause_reason' => $row->contributor?->pause_reason,
                'recognitions' => $row->recognitions->map(fn (ContributorRecognition $award) => $award->type->value)->values(),
            ]),
        ]);
    }

    public function saveContributor(Request $request, Therapist $record): RedirectResponse
    {
        abort_if($request->user()->therapist?->is($record) === true, 403);
        $data = $request->validate([
            'is_paused' => ['required', 'boolean'], 'pause_reason' => ['nullable', 'required_if:is_paused,true', 'string', 'max:1000'],
            'recognitions' => ['array'], 'recognitions.*' => [Rule::enum(Recognition::class)],
        ], ['pause_reason.required_if' => 'Say why. The practitioner sees this.']);
        $record->contributor()->updateOrCreate([], ['is_paused' => $data['is_paused'], 'pause_reason' => $data['is_paused'] ? $data['pause_reason'] : null]);
        $record->recognitions()->whereNotIn('type', $data['recognitions'] ?? [])->delete();

        foreach ($data['recognitions'] ?? [] as $type) {
            $record->recognitions()->firstOrCreate(['type' => $type], ['awarded_by' => $request->user()->id]);
        }

        $this->cache->flush();
        $this->audit->record('article.contributor', $record, $record->display_name, ['is_paused' => $data['is_paused'], 'recognitions' => $data['recognitions'] ?? []]);

        return $this->done('Saved.');
    }

    // Reports from readers --------------------------------------------------------------

    public function reports(Request $request): Response
    {
        $status = $request->string('status')->toString() === 'closed' ? 'closed' : 'open';

        return Inertia::render('admin/articles/Reports', [
            'status' => $status,
            'reports' => ArticleReport::with(['article.therapist', 'handler'])->where('status', $status)
                ->when($status === 'open', fn (Builder $query) => $query->orderByRaw("FIELD(reason, 'harmful', 'confidentiality') = 0")->oldest(), fn (Builder $query) => $query->latest('handled_at'))
                ->paginate(20)->withQueryString()->through(fn (ArticleReport $row) => [
                    'id' => $row->id, 'reason' => $row->reason->label(), 'is_urgent' => $row->reason->isUrgent(), 'description' => $row->description, 'date' => $this->shown($row->created_at),
                    'article' => ['id' => $row->article->id, 'title' => $row->article->name(), 'author' => $row->article->therapist->display_name, 'status' => $row->article->status->value, 'status_label' => $row->article->status->label()],
                    'outcome' => $row->outcome, 'handled' => $row->handled_at === null ? null : $this->shown($row->handled_at).($row->handler === null ? '' : " by {$row->handler->name}"),
                ]),
        ]);
    }

    public function closeReport(Request $request, ArticleReport $report): RedirectResponse
    {
        Gate::authorize('manage', $report->article);
        $data = $request->validate(['outcome' => ['required', 'string', 'min:5', 'max:2000']], ['outcome.required' => 'Write down what you decided.']);
        $report->update(['status' => 'closed', 'outcome' => $data['outcome'], 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        $this->audit->record('article.report-closed', $report->article, $report->article->name());

        return $this->done('Report closed.');
    }

    // Figures --------------------------------------------------------------------------

    public function statistics(Request $request, ArticleReports $reports): Response
    {
        $days = in_array($request->integer('days'), [7, 90, 365], true) ? $request->integer('days') : 30;
        $by = $request->string('by')->toString();
        $by = isset(ArticleReports::GROUPS[$by]) ? $by : 'category';

        return Inertia::render('admin/articles/Statistics', [
            'days' => $days, 'by' => $by,
            'groups' => collect(ArticleReports::GROUPS)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            ...$reports->forAuthor(Article::withTrashed()->select('id'), $days),
            'totals' => $reports->overall($days),
            'rows' => $reports->grouped($by, $days),
        ]);
    }

    // Helpers ---------------------------------------------------------------------------

    private function input(?CarbonInterface $time): ?string
    {
        return $time?->setTimezone(config('therapista.timezone'))->format('Y-m-d\TH:i');
    }

    private function shown(?CarbonInterface $time): ?string
    {
        return $time?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
