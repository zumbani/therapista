<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Http\Requests\Marketplace\BookingRequest;
use App\Models\Booking;
use App\Models\Therapist;
use App\Models\TherapistService;
use App\Services\Articles\ArticleStats;
use App\Services\Booking\AvailabilityService;
use App\Services\Booking\BookingService;
use App\Services\BotCheck;
use App\Services\ConsentService;
use App\Services\ReviewService;
use App\Services\SeoService;
use App\Services\SiteContent;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Booking for guests and clients. Managing a booking needs either the signed
 * link from the email or the account that made it.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly AvailabilityService $availability,
        private readonly BookingPresenter $presenter,
        private readonly SiteContent $content,
    ) {}

    public function create(Request $request, Therapist $therapist, TherapistPresenter $therapists, SeoService $seo, BotCheck $botCheck): Response|RedirectResponse
    {
        abort_unless($therapist->is_listed, 404);

        if (! $therapist->can_book || $therapist->client_status === ClientStatus::NotAccepting) {
            return to_route('therapists.show', $therapist);
        }

        return Inertia::render('marketplace/Book', [
            'therapist' => $therapists->profile($therapist),
            'preselect' => ['service' => $request->integer('service') ?: null, 'mode' => $request->string('mode')->toString() ?: null, 'location' => $request->integer('location') ?: null, 'starts_at' => $request->string('starts_at')->toString() ?: null],
            'client' => $request->user()?->only(['first_name', 'last_name', 'email', 'phone']),
            'paymentNotice' => $this->content->text('notices', 'payment', 'booking'),
            'challenge' => $botCheck->challenge(),
            'seo' => $seo->page("Book with {$therapist->display_name} | Therapista", "Book an appointment with {$therapist->display_name}.", index: false),
        ]);
    }

    /** Open times for one month, as local dates and times ready to show. */
    public function availability(Request $request, Therapist $therapist): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', 'integer'],
            'mode' => ['required', Rule::enum(ConsultationMode::class)],
            'location' => ['nullable', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        abort_unless($therapist->can_book, 404);

        /** @var TherapistService $service */
        $service = $therapist->services()->where('is_active', true)->where('is_bookable', true)->with('modes')->findOrFail($data['service']);

        return response()->json($this->month($therapist, $service, ConsultationMode::from($data['mode']), $data['location'] ?? null, $data['month']));
    }

    public function store(BookingRequest $request, Therapist $therapist, BotCheck $botCheck, ConsentService $consents, ArticleStats $articles): RedirectResponse
    {
        abort_unless($therapist->is_listed, 404);
        $botCheck->ensureHuman($request);
        $data = $request->validated();
        $service = $therapist->services()->with('modes')->whereKey($data['service_id'])->firstOrFail();

        $booking = $this->bookings->create(
            $therapist, $service, ConsultationMode::from($data['mode']),
            isset($data['location_id']) ? (int) $data['location_id'] : null,
            isset($data['channel']) ? OnlineChannel::from($data['channel']) : null,
            CarbonImmutable::parse($data['starts_at']),
            ['first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'email' => $data['email'], 'phone' => $data['phone'], 'message' => $data['message'] ?? null],
            $request->user(),
        );
        $consents->record($booking->email, 'booking', $request->user(), $request->ip());
        $articles->credit($request, $therapist, 'bookings');

        return redirect($booking->manageUrl())->with('booked', true);
    }

    public function manage(Request $request, Booking $booking, SeoService $seo): Response
    {
        $this->authorizeClient($request, $booking);

        return Inertia::render('marketplace/ManageBooking', [
            'booking' => $this->presenter->forClient($booking),
            'justBooked' => (bool) $request->session()->get('booked'),
            'paymentNotice' => $this->content->text('notices', 'payment', 'booking'),
            // Signature travels with each action, so a guest needs no account.
            'signature' => $request->only(['signature', 'expires']),
            'review' => $booking->review === null ? null : ['rating' => $booking->review->rating, 'status' => $booking->review->status->label()],
            'canReview' => app(ReviewService::class)->canReview($booking),
            'seo' => $seo->page("Booking {$booking->reference} | Therapista", 'Your appointment.', index: false),
        ]);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeClient($request, $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->bookings->cancelByClient($booking, $request->user(), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your appointment is cancelled.']);

        return redirect($booking->manageUrl());
    }

    public function rescheduleOptions(Request $request, Booking $booking): JsonResponse
    {
        $this->authorizeClient($request, $booking);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        return response()->json($this->month($booking->therapist, $booking->service->load('modes'), $booking->mode, $booking->practice_location_id, $month, $booking->id));
    }

    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeClient($request, $booking);
        $data = $request->validate(['starts_at' => ['required', 'date', 'after:now'], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->bookings->requestReschedule($booking, CarbonImmutable::parse($data['starts_at']), $request->user(), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $booking->status->isAgreed() ? 'Your appointment has been moved.' : 'Your request has been sent.']);

        return redirect($booking->manageUrl());
    }

    public function review(Request $request, Booking $booking, ReviewService $reviews): RedirectResponse
    {
        $this->authorizeClient($request, $booking);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:10', 'max:1500'],
            'display_name' => ['required', 'string', 'max:60'],
        ]);
        $reviews->submit($booking, (int) $data['rating'], $data['body'], $data['display_name'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. Your review will appear once it has been checked.']);

        return redirect($booking->manageUrl());
    }

    private function authorizeClient(Request $request, Booking $booking): void
    {
        $ownsBooking = $request->user() !== null && $booking->user_id === $request->user()->id;

        // The link is signed for the manage page and carried along to its actions.
        // Checking the signature itself keeps older emails working after a reschedule.
        $signed = $request->has('signature') && URL::hasValidSignature(Request::create(
            route('bookings.manage', $booking).'?'.http_build_query($request->only(['expires', 'signature'])),
        ));

        abort_unless($ownsBooking || $signed, 403, 'This booking link is not valid or has expired.');
    }

    /** @return array{dates: array<string, list<array{value: string, label: string}>>} */
    private function month(Therapist $therapist, TherapistService $service, ConsultationMode $mode, ?int $locationId, string $month, ?int $ignore = null): array
    {
        $offer = $service->mode($mode);
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, config('therapista.timezone'));

        if ($offer === null || $start === null) {
            return ['dates' => []];
        }

        $slots = $this->availability->slots($therapist, $service, $offer, $mode === ConsultationMode::InPerson ? $locationId : null, $start, $start->endOfMonth(), $ignore);

        return ['dates' => array_map(
            fn (array $times) => array_map(fn (CarbonImmutable $time) => ['value' => $time->toIso8601String(), 'label' => $time->format('H:i')], $times),
            $slots,
        )];
    }
}
