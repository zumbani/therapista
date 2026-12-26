<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Jobs\ImportCalendarBusyPeriods;
use App\Models\PublicHoliday;
use App\Models\Therapist;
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
    ) {}

    public function show(Therapist $therapist): Response
    {
        $integration = $therapist->calendarIntegration;
        $timezone = config('therapista.timezone');
        $settings = $therapist->bookingSettings ?? $therapist->bookingSettings()->make()->fill([
            'confirmation_mode' => 'approval', 'slot_interval_minutes' => 30, 'buffer_minutes' => 0, 'min_notice_hours' => 24, 'max_window_days' => 60,
            'cancel_notice_hours' => 24, 'reschedule_notice_hours' => 24, 'closed_on_public_holidays' => true, 'waiting_list_enabled' => false,
        ]);

        return Inertia::render('therapist/Calendar', [
            'canUse' => $this->entitlements->allows($therapist, Feature::Calendar),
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
                'id' => $row->id, 'date' => $row->date->format('Y-m-d'), 'label' => $row->date->format('D, j M Y'), 'is_closed' => $row->is_closed,
                'hours' => $row->is_closed ? null : substr((string) $row->start_time, 0, 5).' to '.substr((string) $row->end_time, 0, 5), 'reason' => $row->reason,
            ]),
            'blocks' => $therapist->calendarBlocks()->where('source', 'manual')->where('ends_at', '>', now())->orderBy('starts_at')->get()->map(fn ($row) => [
                'id' => $row->id, 'reason' => $row->reason,
                'label' => $row->starts_at->setTimezone($timezone)->format('D j M Y, H:i').' to '.$row->ends_at->setTimezone($timezone)->format('D j M Y, H:i'),
            ]),
            'locations' => $therapist->locations()->where('is_active', true)->get(['id', 'name']),
            'holidays' => PublicHoliday::where('date', '>=', now()->format('Y-m-d'))->orderBy('date')->limit(14)->get()->map(fn (PublicHoliday $row) => ['name' => $row->name, 'date' => $row->date->format('D, j M Y')]),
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
            'slot_interval_minutes' => ['required', 'in:15,20,30,45,60'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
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
            'hours' => ['present', 'array', 'max:60'],
            'hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'hours.*.start_time' => ['required', 'date_format:H:i'],
            'hours.*.end_time' => ['required', 'date_format:H:i', 'after:hours.*.start_time'],
            'hours.*.mode' => ['nullable', Rule::enum(ConsultationMode::class)],
            'hours.*.practice_location_id' => ['nullable', 'integer', Rule::exists('practice_locations', 'id')->where('therapist_id', $therapist->id)->whereNull('deleted_at')],
        ], ['hours.*.end_time.after' => 'The end time must be after the start time.']);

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
            $therapist->bookingSettings()->firstOrCreate(['therapist_id' => $therapist->id]);
        });

        return $this->saved($therapist);
    }

    public function addException(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'is_closed' => ['required', 'boolean'],
            'start_time' => ['nullable', 'required_if:is_closed,false', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:is_closed,false', 'date_format:H:i', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:150'],
        ]);
        $day = CarbonImmutable::parse($data['date']);
        $last = CarbonImmutable::parse($data['until'] ?? $data['date'])->min($day->addDays(92));

        for (; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $therapist->availabilityExceptions()->where('date', $day->format('Y-m-d'))->delete();
            $therapist->availabilityExceptions()->create([
                'date' => $day->format('Y-m-d'), 'is_closed' => $data['is_closed'], 'reason' => $data['reason'] ?? null,
                'start_time' => $data['is_closed'] ? null : $data['start_time'], 'end_time' => $data['is_closed'] ? null : $data['end_time'],
            ]);
        }

        return $this->saved($therapist);
    }

    public function deleteException(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->availabilityExceptions()->findOrFail($id)->delete();

        return $this->saved($therapist);
    }

    public function addBlock(Request $request, Therapist $therapist): RedirectResponse
    {
        $this->entitlements->ensure($therapist, Feature::Calendar);
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:150'],
        ]);
        $therapist->calendarBlocks()->create([
            'starts_at' => CarbonImmutable::parse($data['starts_at'], config('therapista.timezone'))->utc(),
            'ends_at' => CarbonImmutable::parse($data['ends_at'], config('therapista.timezone'))->utc(),
            'reason' => $data['reason'] ?? null, 'source' => 'manual',
        ]);

        return $this->saved($therapist);
    }

    public function deleteBlock(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->calendarBlocks()->where('source', 'manual')->findOrFail($id)->delete();

        return $this->saved($therapist);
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

    private function saved(Therapist $therapist): RedirectResponse
    {
        $this->listings->refresh($therapist->refresh());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Calendar saved.']);

        return back();
    }
}
