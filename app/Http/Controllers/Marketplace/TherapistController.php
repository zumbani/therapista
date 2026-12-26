<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Http\Requests\Marketplace\EnquiryRequest;
use App\Http\Requests\Marketplace\WaitingListRequest;
use App\Models\Therapist;
use App\Models\TherapistReview;
use App\Services\AnalyticsService;
use App\Services\Articles\ArticleLibrary;
use App\Services\Articles\ArticleStats;
use App\Services\BotCheck;
use App\Services\ConsentService;
use App\Services\EnquiryService;
use App\Services\NotificationCentre;
use App\Services\RecentlyViewed;
use App\Services\Search\TherapistSearchService;
use App\Services\SeoService;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class TherapistController extends Controller
{
    public function show(Request $request, Therapist $therapist, TherapistPresenter $presenter, SeoService $seo, AnalyticsService $analytics, RecentlyViewed $recent, BotCheck $botCheck, ArticleLibrary $library, KnowledgePresenter $knowledge): Response
    {
        $isOwner = $request->user() !== null && $request->user()->id === $therapist->user_id;

        if (! $therapist->is_listed && ! $isOwner) {
            return Inertia::render('marketplace/ProfileUnavailable', [
                'related' => $this->related($therapist)->map(fn (Therapist $row) => $presenter->card($row)),
                'seo' => $seo->page('Profile not available | Therapista', 'This practitioner is not listed at the moment.', index: false),
            ])->toResponse($request)->setStatusCode(404);
        }

        $profile = $presenter->profile($therapist);

        if (! $isOwner) {
            $analytics->increment($therapist, 'profile_views');
            $recent->add($request, $therapist);
        }

        $reviews = $therapist->reviews()->where('status', 'approved')->latest()->limit(20)->get();
        $city = $therapist->locations->first()?->city;

        return Inertia::render('marketplace/TherapistProfile', [
            'therapist' => $profile,
            'isPreview' => ! $therapist->is_listed,
            'isFavourite' => $request->user()?->favourites()->whereKey($therapist->id)->exists() ?? false,
            'reviews' => [
                'average' => $reviews->isEmpty() ? null : round((float) $therapist->reviews()->where('status', 'approved')->avg('rating'), 1),
                'count' => $therapist->reviews()->where('status', 'approved')->count(),
                'items' => $reviews->map(fn (TherapistReview $review) => [
                    'id' => $review->id, 'name' => $review->display_name, 'rating' => $review->rating, 'body' => $review->body,
                    'date' => $review->created_at?->format('F Y'),
                    'response' => $review->response_status?->value === 'approved' ? $review->response : null,
                ]),
            ],
            'related' => $this->related($therapist)->map(fn (Therapist $row) => $presenter->card($row)),
            'articles' => $knowledge->cards($library->search(['author' => $therapist->slug])->limit(3)->get()),
            'challenge' => $botCheck->challenge(),
            'seo' => $seo->page(
                collect([$therapist->display_name, $profile['title'], $city?->name])->filter()->join(', ').' | Therapista',
                $therapist->short_intro ?: "{$therapist->display_name}, {$profile['title']}.",
                $therapist->profileUrl(),
                index: $therapist->is_listed,
                breadcrumbs: array_values(array_filter([
                    ['name' => 'Home', 'url' => route('home')],
                    $therapist->primaryDiscipline() ? ['name' => $therapist->primaryDiscipline()->plural_name, 'url' => route('disciplines.show', $therapist->primaryDiscipline())] : null,
                    ['name' => $therapist->display_name, 'url' => (string) $therapist->profileUrl()],
                ])),
                schema: [$seo->therapistSchema($therapist, $profile)],
                image: $therapist->photoUrl(),
            ),
        ])->toResponse($request);
    }

    /** Numbers are fetched on request, which keeps them away from scrapers. */
    public function contact(Request $request, Therapist $therapist, AnalyticsService $analytics): JsonResponse
    {
        abort_unless($therapist->is_listed, 404);
        $kind = $request->validate(['kind' => ['required', 'in:telephone,whatsapp']])['kind'];
        $number = $kind === 'telephone' ? $therapist->telephone : $therapist->whatsapp;
        abort_unless($therapist->{"show_{$kind}"} && filled($number), 404);
        $analytics->increment($therapist, 'contact_clicks');

        return response()->json(['number' => $number]);
    }

    public function enquire(EnquiryRequest $request, Therapist $therapist, EnquiryService $enquiries, BotCheck $botCheck, SubscriptionEntitlementService $entitlements, ArticleStats $articles): RedirectResponse
    {
        abort_unless($therapist->is_listed && $entitlements->allows($therapist, Feature::Enquiries), 404);
        $botCheck->ensureHuman($request);
        $enquiry = $enquiries->submit($therapist, $request->validated(), $request->user(), $request->ip());

        if ($enquiry->wasRecentlyCreated && ! $enquiry->is_spam) {
            $articles->credit($request, $therapist, 'enquiries');
        }

        Inertia::flash('enquirySent', true);

        return back();
    }

    public function joinWaitingList(WaitingListRequest $request, Therapist $therapist, BotCheck $botCheck, ConsentService $consents, NotificationCentre $notifications, SubscriptionEntitlementService $entitlements): RedirectResponse
    {
        abort_unless($therapist->is_listed && $therapist->bookingSettings?->waiting_list_enabled && $entitlements->allows($therapist, Feature::WaitingList), 404);
        $botCheck->ensureHuman($request);

        $entry = $therapist->waitingList()->firstOrNew(['email' => mb_strtolower($request->validated('email'))]);
        $isNew = ! $entry->exists || $entry->status !== 'waiting';
        $entry->fill([
            ...$request->safe()->only(['name', 'phone', 'preferred_mode']),
            'user_id' => $request->user()?->id, 'status' => 'waiting', 'consented_at' => now(), 'notified_at' => null,
        ])->save();

        if ($isNew) {
            $consents->record($entry->email, 'waiting_list', $request->user(), $request->ip());
            $notifications->waitingListJoined($entry);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'You are on the waiting list. We will email you when there is space.']);

        return back();
    }

    /** @return Collection<int, Therapist> */
    private function related(Therapist $therapist)
    {
        $categories = $therapist->categories()->pluck('categories.id');
        $cities = $therapist->locations()->pluck('city_id');

        return Therapist::listed()->whereKeyNot($therapist->id)->with(TherapistSearchService::CARD_RELATIONS)
            ->whereHas('categories', fn (Builder $query) => $query->whereIn('categories.id', $categories))
            ->withCount(['categories as shared' => fn (Builder $query) => $query->whereIn('categories.id', $categories)])
            ->withExists(['locations as nearby' => fn (Builder $query) => $query->whereIn('city_id', $cities)])
            ->orderByDesc('nearby')->orderByDesc('shared')->orderByDesc('profile_score')->limit(3)->get();
    }
}
