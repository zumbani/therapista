<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Models\Therapist;
use App\Models\TherapistReview;
use App\Models\WaitingListEntry;
use App\Services\NotificationCentre;
use App\Services\ReviewService;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Reviews and the waiting list. */
class CommunityController extends Controller
{
    public function __construct(private readonly SubscriptionEntitlementService $entitlements) {}

    public function reviews(Therapist $therapist): Response
    {
        return Inertia::render('therapist/Reviews', [
            'average' => round((float) $therapist->reviews()->where('status', 'approved')->avg('rating'), 1) ?: null,
            // Reviews still being checked stay with the moderators.
            'reviews' => $therapist->reviews()->whereIn('status', ['approved', 'disputed'])->latest()->paginate(20)->through(fn (TherapistReview $review) => [
                'id' => $review->id, 'name' => $review->display_name, 'rating' => $review->rating, 'body' => $review->body,
                'status' => $review->status->value, 'status_label' => $review->status->label(), 'date' => $review->created_at?->format('j F Y'),
                'response' => $review->response, 'response_status' => $review->response_status?->label(),
            ]),
        ]);
    }

    public function respond(Request $request, Therapist $therapist, ReviewService $reviews, int $review): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', 'string', 'min:5', 'max:1000']]);
        $reviews->respond($therapist->reviews()->where('status', 'approved')->findOrFail($review), $data['response']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your response will appear once it has been checked.']);

        return back();
    }

    public function dispute(Request $request, Therapist $therapist, ReviewService $reviews, int $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $reviews->dispute($therapist->reviews()->where('status', 'approved')->findOrFail($review), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The review is hidden while our team looks at it.']);

        return back();
    }

    public function waitingList(Therapist $therapist): Response
    {
        return Inertia::render('therapist/WaitingList', [
            'canUse' => $this->entitlements->allows($therapist, Feature::WaitingList),
            'isEnabled' => (bool) $therapist->bookingSettings?->waiting_list_enabled,
            'entries' => $therapist->waitingList()->orderByRaw("status = 'waiting' DESC")->orderBy('created_at')->paginate(30)->through(fn (WaitingListEntry $entry) => [
                ...$entry->only(['id', 'name', 'email', 'phone', 'status']), 'mode' => $entry->preferred_mode?->label(),
                'joined' => $entry->created_at?->format('j M Y'), 'notified' => $entry->notified_at?->diffForHumans(),
            ]),
        ]);
    }

    public function notifyWaiting(Therapist $therapist, NotificationCentre $notifications, int $id): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::WaitingList);
        $entry = $therapist->waitingList()->where('status', 'waiting')->findOrFail($id);
        $entry->update(['status' => 'notified', 'notified_at' => now()]);
        $notifications->waitingListAvailable($entry);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$entry->name} has been told that you have space."]);

        return back();
    }

    public function removeWaiting(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->waitingList()->findOrFail($id)->delete();

        return back();
    }
}
