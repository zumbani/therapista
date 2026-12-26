<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Presenters\TherapistPresenter;
use App\Models\ReviewReport;
use App\Models\Therapist;
use App\Models\TherapistReview;
use App\Services\RecentlyViewed;
use App\Services\Search\SearchFilters;
use App\Services\Search\SearchOptions;
use App\Services\Search\TherapistSearchService;
use App\Services\SeoService;
use App\Services\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** Tools that help someone choose: compare, guided match, recently viewed. */
class DiscoveryController extends Controller
{
    public function __construct(
        private readonly TherapistPresenter $presenter,
        private readonly SeoService $seo, private readonly SiteContent $content,
    ) {}

    public function compare(Request $request): Response
    {
        $slugs = array_slice(array_filter(explode(',', $request->string('ids')->toString())), 0, 4);

        return Inertia::render('marketplace/Compare', [
            'therapists' => $this->inOrder(Therapist::listed()->whereIn('slug', $slugs)->get(), $slugs, 'slug')->map($this->presenter->profile(...)),
            'seo' => $this->seo->page('Compare Therapists | Therapista', 'Compare practitioners side by side.', index: false),
        ]);
    }

    /** A guided search. Answers become ordinary filters and none are stored. */
    public function match(Request $request, SearchOptions $options, TherapistSearchService $search): Response
    {
        $matches = null;
        $relaxed = [];

        if ($request->query() !== []) {
            $input = $request->query();
            $filters = SearchFilters::from($input);

            // Rather than an empty page, drop the least important wishes one by one.
            foreach (['language', 'max_fee', 'for', 'plan', 'city', 'specialisation'] as $wish) {
                if ($search->count($filters) > 0) {
                    break;
                }

                if (isset($input[$wish])) {
                    unset($input[$wish]);
                    $relaxed[] = $wish;
                    $filters = SearchFilters::from($input);
                }
            }

            $matches = $search->search($filters, 6)->through(fn (Therapist $therapist) => $this->presenter->card($therapist, $filters));
        }

        return Inertia::render('marketplace/Match', [
            'content' => $content = $this->content->for('match'),
            'options' => $options->all(),
            'answers' => (object) $request->query(),
            'matches' => $matches,
            'relaxed' => $relaxed,
            'seo' => $this->seo->edited($content, route('match'), index: $request->query() === []),
        ]);
    }

    public function recent(Request $request, RecentlyViewed $recent): Response
    {
        $ids = $recent->ids($request);

        return Inertia::render('marketplace/RecentlyViewed', [
            'therapists' => $this->inOrder(Therapist::listed()->with(TherapistSearchService::CARD_RELATIONS)->whereKey($ids)->get(), $ids, 'id')
                ->map(fn (Therapist $therapist) => $this->presenter->card($therapist)),
            'seo' => $this->seo->page('Recently Viewed | Therapista', 'Profiles you looked at recently.', index: false),
        ]);
    }

    public function clearRecent(Request $request, RecentlyViewed $recent): RedirectResponse
    {
        $recent->clear($request);

        return back();
    }

    public function reportReview(Request $request, TherapistReview $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        ReviewReport::create(['therapist_review_id' => $review->id, 'user_id' => $request->user()?->id, 'reason' => $data['reason']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. Our team will look at this review.']);

        return back();
    }

    /**
     * @param  Collection<int, Therapist>  $therapists
     * @param  array<int, int|string>  $order
     * @return Collection<int, Therapist>
     */
    private function inOrder(Collection $therapists, array $order, string $key): Collection
    {
        return $therapists->sortBy(fn (Therapist $therapist) => array_search($therapist->getAttribute($key), $order, true))->values();
    }
}
