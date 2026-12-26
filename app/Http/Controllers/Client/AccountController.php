<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Services\RecentlyViewed;
use App\Services\Search\TherapistSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(private readonly BookingPresenter $bookings, private readonly TherapistPresenter $therapists) {}

    /** /dashboard sends each kind of account to its own area. */
    public function redirect(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->isStaff() => to_route('admin.dashboard'),
            $user->therapist !== null => to_route('therapist.dashboard'),
            default => to_route('client.dashboard'),
        };
    }

    public function index(Request $request, RecentlyViewed $recent): Response
    {
        $user = $request->user();

        return Inertia::render('client/Dashboard', [
            'firstName' => $user->first_name,
            'upcoming' => $this->query($request)->where('ends_at', '>', now())->whereNotIn('status', ['declined', 'cancelled_by_client', 'cancelled_by_therapist'])->orderBy('starts_at')->limit(5)->get()->map($this->bookings->forClient(...)),
            'favouriteCount' => $user->favourites()->count(),
            'enquiries' => Enquiry::where('user_id', $user->id)->with('therapist')->latest()->limit(10)->get()->map(fn (Enquiry $enquiry) => [
                'uuid' => $enquiry->uuid, 'therapist' => $enquiry->therapist->display_name, 'slug' => $enquiry->therapist->is_listed ? $enquiry->therapist->slug : null, 'date' => $enquiry->created_at?->format('j M Y'),
            ]),
            'recent' => Therapist::listed()->with(TherapistSearchService::CARD_RELATIONS)->whereKey(array_slice($recent->ids($request), 0, 3))->get()->map(fn (Therapist $row) => $this->therapists->card($row)),
        ]);
    }

    public function appointments(Request $request): Response
    {
        $isPast = $request->string('view')->toString() === 'past';
        $closed = ['declined', 'cancelled_by_client', 'cancelled_by_therapist'];
        $query = $isPast
            ? $this->query($request)->where(fn ($q) => $q->where('ends_at', '<=', now())->orWhereIn('status', $closed))->latest('starts_at')
            : $this->query($request)->where('ends_at', '>', now())->whereNotIn('status', $closed)->orderBy('starts_at');

        return Inertia::render('client/Appointments', [
            'view' => $isPast ? 'past' : 'upcoming',
            'bookings' => $query->paginate(10)->withQueryString()->through($this->bookings->forClient(...)),
        ]);
    }

    public function favourites(Request $request): Response
    {
        return Inertia::render('client/Favourites', [
            'therapists' => $request->user()->favourites()->where('is_listed', true)->with(TherapistSearchService::CARD_RELATIONS)->latest('favourites.created_at')->get()->map(fn (Therapist $row) => $this->therapists->card($row)),
        ]);
    }

    /** Articles saved for later. One that has gone offline drops off the list until it returns. */
    public function articles(Request $request, KnowledgePresenter $articles): Response
    {
        $saved = $request->user()->savedArticles()->live()->with(KnowledgePresenter::CARD_RELATIONS)->latest('article_bookmarks.created_at')->paginate(12);

        return Inertia::render('client/Articles', ['articles' => $saved->setCollection(collect($articles->cards($saved->items())))]);
    }

    public function toggleFavourite(Request $request, Therapist $therapist): RedirectResponse
    {
        abort_unless($therapist->is_listed || $request->user()->favourites()->whereKey($therapist->id)->exists(), 404);
        $request->user()->favourites()->toggle($therapist->id);

        return back();
    }

    /** @return Builder<Booking> */
    private function query(Request $request)
    {
        return Booking::where('user_id', $request->user()->id)->with(['therapist.bookingSettings', 'location.city', 'location.suburb']);
    }
}
