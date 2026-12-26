<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Jobs\ImportCalendarBusyPeriods;
use App\Models\Booking;
use App\Models\PublicHoliday;
use App\Models\ServiceMode;
use App\Models\Therapist;
use App\Models\TherapistService;
use App\Services\Booking\SlotCalendar;
use App\Services\Calendar\CalendarSyncService;
use App\Services\Calendar\GoogleCalendarClient;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Working hours, days off, booking rules and the Google Calendar connection. */
class CalendarController extends Controller
{
    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly TherapistListingService $listings,
        private readonly SlotCalendar $slots,
    ) {}

    public function show(Request $request, Therapist $therapist): Response
    {
        $integration = $therapist->calendarIntegration;
        $timezone = config('therapista.timezone');
        $settings = $therapist->bookingSettings ?? $therapist->bookingSettings()->make()->fill([
            'confirmation_mode' => 'approval', 'slot_interval_minutes' => 30, 'buffer_minutes' => 0, 'min_notice_hours' => 24, 'max_window_days' => 60,
            'cancel_notice_hours' => 24, 'reschedule_notice_hours' => 24, 'closed_on_public_holidays' => true, 'waiting_list_enabled' => false,
        ]);

        $canUse = $this->entitlements->allows($therapist, Feature::Calendar);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $monday = (rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $request->string('week')->toString(), $timezone), null, false) ?: $today)->startOfWeek();
        $sessions = $therapist->services()->with('modes')->where('is_active', true)->where('is_bookable', true)->get()
            ->flatMap(fn (TherapistService $service) => $service->modes->map(fn (ServiceMode $mode) => ['name' => $service->name, 'mode' => $mode->mode->label(), 'minutes' => $mode->duration_minutes]));

        if ($therapist->bookingSettings === null) {
            // Until they choose, a slot is as long as the session they offer most.
            $settings->slot_interval_minutes = max(5, (int) ($sessions->countBy('minutes')->sortDesc()->keys()->first() ?? 60));
        }

        return Inertia::render('therapist/Calendar', [
            'canUse' => $canUse,
            'week' => fn () => [
                'start' => $monday->format('Y-m-d'), 'today' => $today->format('Y-m-d'),
                'days' => $canUse ? $this->slots->week($therapist, $monday) : [],
            ],
            'sessions' => $sessions->values(),
            // Appointments per date, so that a day is not blocked without noticing them.
            'booked' => (object) $therapist->bookings()->whereIn('status', BookingStatus::occupying())->where('starts_at', '>=', $today->utc())->get(['id', 'starts_at', 'timezone'])
                ->countBy(fn (Booking $booking) => $booking->localStart()->format('Y-m-d'))->all(),
            'canUseGoogle' => $this->entitlements->allows($therapist, Feature::GoogleCalendar),
            'canUseInstant' => $this->entitlements->allows($therapist, Feature::InstantBooking),
            'canUseWaitingList' => $this->entitlements->allows($therapist, Feature::WaitingList),
            'isSetUp' => $therapist->bookingSettings !== null,
            'settings' => $settings->only(['confirmation_mode', 'slot_interval_minutes', 'buffer_minutes', 'min_notice_hours', 'max_window_days', 'cancel_notice_hours', 'reschedule_notice_hours', 'cancellation_policy', 'online_instructions', 'closed_on_public_holidays', 'waiting_list_enabled']),
            'hours' => $therapist->workingHours()->orderBy('weekday')->orderBy('start_time')->get()->map(fn ($row) => [
                'weekday' => $row->weekday, 'start_time' => substr($row->start_time, 0, 5), 'end_time' => substr($row->end_time, 0, 5),
                'mode' => $row->mode?->value, 'practice_location_id' => $row->practice_location_id,
            ]),
            'exceptions' => $therapist->availabilityExceptions()->where('date', '>=', now($timezone)->format('Y-m-d'))->orderBy('date')->get()->map(fn ($row) => [
                'id' => $row->id, 'date' => $row->date->format('Y-m-d'), 'is_closed' => $row->is_closed,
                'hours' => $row->is_closed ? null : substr((string) $row->start_time, 0, 5).' to '.substr((string) $row->end_time, 0, 5), 'reason' => $row->reason,
            ]),
            'locations' => $therapist->locations()->where('is_active', true)->get(['id', 'name']),
            'holidays' => PublicHoliday::where('date', '>=', now()->format('Y-m-d'))->orderBy('date')->limit(30)->get()->map(fn (PublicHoliday $row) => ['name' => $row->name, 'date' => $row->date->format('Y-m-d')]),
            'google' => [
                'configured' => GoogleCalendarClient::isConfigured(),
                'status' => $integration?->status, 'account' => $integration?->account_email, 'error' => $integration?->last_error,
                'synced' => $integration?->last_synced_at?->diffForHumans(),
            ],
        ]);
    }

    public function saveSettings(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'confirmation_mode' => ['required', 'in:approval,instant'],
            'min_notice_hours' => ['required', 'integer', 'between:0,720'],
            'max_window_days' => ['required', 'integer', 'between:1,365'],
            'cancel_notice_hours' => ['required', 'integer', 'between:0,336'],
            'reschedule_notice_hours' => ['required', 'integer', 'between:0,336'],
            'cancellation_policy' => ['nullable', 'string', 'max:1500'],
            'online_instructions' => ['nullable', 'string', 'max:1500'],
            'closed_on_public_holidays' => ['boolean'], 'waiting_list_enabled' => ['boolean'],
        ]);

        if ($data['confirmation_mode'] === 'instant') {
            $this->entitlements->ensure($therapist, Feature::InstantBooking);
        }

        $therapist->bookingSettings()->updateOrCreate(['therapist_id' => $therapist->id], $data);

        return $this->saved($therapist);
    }

    public function saveHours(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'slot_interval_minutes' => ['required', 'integer', 'between:5,480'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
            'hours' => ['present', 'array', 'max:60'],
            'hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'hours.*.start_time' => ['required', 'date_format:H:i'],
            'hours.*.end_time' => ['required', 'date_format:H:i', 'after:hours.*.start_time'],
            'hours.*.mode' => ['nullable', Rule::enum(ConsultationMode::class)],
            'hours.*.practice_location_id' => ['nullable', 'integer', Rule::exists('practice_locations', 'id')->where('therapist_id', $therapist->id)->whereNull('deleted_at')],
        ], [
            'slot_interval_minutes.between' => 'A slot can be from 5 minutes to 8 hours long.',
            'hours.*.end_time.after' => 'The end time must be after the start time.',
        ]);

        foreach (collect((array) $data['hours'])->groupBy('weekday') as $periods) {
            $sorted = $periods->sortBy('start_time')->values();

            foreach ($sorted->skip(1) as $i => $period) {
                if ($period['start_time'] < $sorted[$i - 1]['end_time']) {
                    throw ValidationException::withMessages(['hours' => 'Some periods on the same day overlap. Leave a gap for breaks and lunch.']);
                }
            }
        }

        DB::transaction(function () use ($therapist, $data) {
            $therapist->workingHours()->delete();
            $therapist->workingHours()->createMany($data['hours']);
            $therapist->bookingSettings()->updateOrCreate(['therapist_id' => $therapist->id], ['slot_interval_minutes' => $data['slot_interval_minutes'], 'buffer_minutes' => $data['buffer_minutes']]);
        });

        return $this->saved($therapist);
    }

    /** Special hours for one date, in place of the weekly pattern. */
    public function addException(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], ['end_time.after' => 'The end time must be after the start time.']);

        DB::transaction(function () use ($therapist, $data) {
            $therapist->availabilityExceptions()->where('date', $data['date'])->delete();
            $therapist->availabilityExceptions()->create([...$data, 'is_closed' => false]);
        });

        return $this->saved($therapist);
    }

    /** Blocks whole days, or puts them back to the weekly pattern. */
    public function saveDays(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'dates' => ['required', 'array', 'max:366'],
            'dates.*' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'distinct'],
            'is_closed' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:100'],
        ], ['dates.max' => 'You can block up to a year at a time.']);

        DB::transaction(function () use ($therapist, $data) {
            $therapist->availabilityExceptions()->whereIn('date', $data['dates'])->delete();

            if ($data['is_closed']) {
                $therapist->availabilityExceptions()->createMany(array_map(fn (string $date) => ['date' => $date, 'is_closed' => true, 'reason' => $data['reason'] ?? null], $data['dates']));
            }
        });

        $days = count($data['dates']) === 1 ? 'The day is' : count($data['dates']).' days are';
        $appointments = $data['is_closed'] ? $this->appointmentsOn($therapist, $data['dates']) : 0;

        return $this->saved($therapist, match (true) {
            ! $data['is_closed'] => "{$days} back to your weekly hours.",
            $appointments > 0 => "{$days} blocked. You still have ".$appointments.' '.Str::plural('appointment', $appointments).' then, so move or cancel '.($appointments === 1 ? 'it' : 'them').' under Appointments.',
            default => "{$days} blocked.",
        });
    }

    /** Marks slots as booked elsewhere or not available, or opens them again. */
    public function saveSlots(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'as' => ['required', Rule::in([SlotCalendar::BOOKED, SlotCalendar::UNAVAILABLE, SlotCalendar::OPEN])],
            'slots' => ['required', 'array', 'max:400'],
            'slots.*.starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'slots.*.ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:slots.*.starts_at'],
            'reason' => ['nullable', 'string', 'max:100'],
        ]);
        $timezone = config('therapista.timezone');
        $this->slots->mark($therapist, array_values(array_map(
            fn (array $slot) => [CarbonImmutable::parse($slot['starts_at'], $timezone), CarbonImmutable::parse($slot['ends_at'], $timezone)],
            $data['slots'],
        )), $data['as'], $data['reason'] ?? null);

        $count = count($data['slots']);

        return $this->saved($therapist, ($count === 1 ? 'The slot is ' : "{$count} slots are ").match ($data['as']) {
            SlotCalendar::BOOKED => 'marked as booked.', SlotCalendar::UNAVAILABLE => 'blocked.', default => 'open again.',
        });
    }

    public function connectGoogle(Request $request, Therapist $therapist, GoogleCalendarClient $google): HttpResponse
    {
        $this->entitlements->ensure($therapist, Feature::GoogleCalendar);
        abort_unless(GoogleCalendarClient::isConfigured(), 404);
        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return Inertia::location($google->authorizationUrl($state));
    }

    public function googleCallback(Request $request, Therapist $therapist, GoogleCalendarClient $google): RedirectResponse
    {
        $expected = $request->session()->pull('google_oauth_state');
        abort_unless(is_string($expected) && hash_equals($expected, $request->string('state')->toString()), 403);
        $toast = ['type' => 'error', 'message' => 'Google Calendar was not connected.'];

        if ($request->filled('code')) {
            try {
                $account = $google->exchangeCode($request->string('code')->toString());
                $integration = $therapist->calendarIntegration()->updateOrCreate(['provider' => 'google'], [
                    'account_email' => $account['email'], 'access_token' => $account['access_token'], 'refresh_token' => $account['refresh_token'],
                    'token_expires_at' => now()->addSeconds($account['expires_in']), 'status' => 'connected', 'last_error' => null,
                ]);
                ImportCalendarBusyPeriods::dispatch($integration->id);
                $toast = ['type' => 'success', 'message' => 'Google Calendar is connected. Busy times are being imported.'];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        Inertia::flash('toast', $toast);

        return to_route('therapist.calendar');
    }

    public function disconnectGoogle(Therapist $therapist, CalendarSyncService $sync): RedirectResponse
    {
        if ($therapist->calendarIntegration !== null) {
            $sync->disconnect($therapist->calendarIntegration);
        }

        return back();
    }

    /** @param list<string> $dates */
    private function appointmentsOn(Therapist $therapist, array $dates): int
    {
        return $therapist->bookings()->whereIn('status', BookingStatus::occupying())->where('ends_at', '>', now())->get(['id', 'starts_at', 'timezone'])
            ->filter(fn (Booking $booking) => in_array($booking->localStart()->format('Y-m-d'), $dates, true))->count();
    }

    private function saved(Therapist $therapist, string $message = 'Calendar saved.'): RedirectResponse
    {
        $this->listings->refresh($therapist->refresh());
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
