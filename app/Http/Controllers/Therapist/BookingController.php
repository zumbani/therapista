<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\BookingStatus;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Booking;
use App\Models\Therapist;
use App\Models\TherapistCalendarBlock;
use App\Services\Booking\BookingService;
use App\Services\SubscriptionEntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly BookingPresenter $presenter,
        private readonly SubscriptionEntitlementService $entitlements,
    ) {}

    /** A week of appointments, plus requests that need an answer. */
    public function index(Request $request, Therapist $therapist): Response
    {
        $timezone = config('therapista.timezone');
        $start = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $request->string('week')->toString(), $timezone), null, false) ?: CarbonImmutable::now($timezone);
        $start = $start->startOfWeek();
        $end = $start->addWeek();
        $relations = ['location.city', 'location.suburb'];

        $range = fn ($query) => $query->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->orderBy('starts_at');

        return Inertia::render('therapist/Bookings', [
            'canBook' => $this->entitlements->allows($therapist, Feature::OnlineBooking),
            'week' => [
                'start' => $start->format('Y-m-d'), 'label' => $start->format('j M').' to '.$end->subDay()->format('j M Y'),
                'previous' => $start->subWeek()->format('Y-m-d'), 'next' => $end->format('Y-m-d'), 'today' => CarbonImmutable::now($timezone)->format('Y-m-d'),
                'days' => array_map(fn (int $day) => ['date' => $start->addDays($day)->format('Y-m-d'), 'label' => $start->addDays($day)->format('D j M')], range(0, 6)),
            ],
            'bookings' => $range($therapist->bookings()->with($relations)->whereIn('status', [...BookingStatus::occupying(), BookingStatus::Completed, BookingStatus::NoShow]))
                ->get()->map(fn (Booking $booking) => $this->presenter->forTherapist($booking)),
            'blocks' => $range($therapist->calendarBlocks())->get()->map(fn (TherapistCalendarBlock $block) => [
                'id' => $block->id, 'source' => $block->source, 'kind' => $block->kind, 'reason' => $block->reason,
                'date' => $block->starts_at->setTimezone($timezone)->format('Y-m-d'),
                'label' => $block->starts_at->setTimezone($timezone)->format('D j M H:i').' to '.$block->ends_at->setTimezone($timezone)->format($block->starts_at->setTimezone($timezone)->isSameDay($block->ends_at->setTimezone($timezone)) ? 'H:i' : 'D j M H:i'),
            ]),
            'requests' => $therapist->bookings()->with($relations)->whereIn('status', [BookingStatus::Pending, BookingStatus::RescheduleRequested])->where('ends_at', '>', now())->orderBy('starts_at')->get()
                ->map(fn (Booking $booking) => $this->presenter->forTherapist($booking)),
            'history' => Inertia::optional(fn () => $therapist->bookings()->with($relations)->latest('starts_at')->paginate(20)->through(fn (Booking $booking) => $this->presenter->forTherapist($booking))),
        ]);
    }

    public function show(Booking $booking): Response
    {
        Gate::authorize('manage', $booking);

        return Inertia::render('therapist/Booking', ['booking' => $this->presenter->forTherapist($booking->load('history', 'location.city', 'location.suburb'), detailed: true)]);
    }

    public function act(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('manage', $booking);
        $data = $request->validate([
            'action' => ['required', 'in:confirm,decline,cancel,approve_reschedule,decline_reschedule,reschedule,complete,no_show'],
            'reason' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['nullable', 'required_if:action,reschedule', 'date', 'after:now'],
        ]);
        $user = $request->user();
        $reason = $data['reason'] ?? null;

        match ($data['action']) {
            'confirm' => $this->bookings->confirm($booking, $user),
            'decline' => $this->bookings->decline($booking, $user, $reason),
            'cancel' => $this->bookings->cancelByTherapist($booking, $user, $reason),
            'approve_reschedule' => $this->bookings->approveReschedule($booking, $user),
            'decline_reschedule' => $this->bookings->declineReschedule($booking, $user),
            'reschedule' => $this->bookings->rescheduleByTherapist($booking, CarbonImmutable::parse($data['starts_at'], config('therapista.timezone')), $user),
            'complete' => $this->bookings->complete($booking, $user),
            default => $this->bookings->markNoShow($booking, $user),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Appointment updated.']);

        return back();
    }
}
