<?php

namespace App\Services\Calendar;

use App\Enums\Feature;
use App\Models\Booking;
use App\Models\CalendarIntegration;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CalendarSyncService
{
    public function __construct(
        private readonly GoogleCalendarClient $google,
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly TherapistListingService $listings,
    ) {}

    /** Put an agreed booking in the therapist's calendar, or take it out. */
    public function pushBooking(Booking $booking): void
    {
        $integration = $booking->therapist->calendarIntegration;

        if (! $this->isUsable($integration)) {
            return;
        }

        $this->attempt($integration, $booking, $booking->status->isAgreed() ? 'push' : 'remove', function () use ($integration, $booking) {
            if ($booking->status->isAgreed()) {
                $id = $this->google->saveEvent($integration, $this->eventFor($booking), $booking->external_event_id);
                $booking->forceFill(['external_event_id' => $id])->saveQuietly();
            } elseif ($booking->external_event_id !== null && ! $booking->status->isOccupying()) {
                $this->google->deleteEvent($integration, $booking->external_event_id);
                $booking->forceFill(['external_event_id' => null])->saveQuietly();
            }
        });
    }

    /** Replace the imported busy periods with what is in the calendar now. */
    public function importBusyPeriods(CalendarIntegration $integration): void
    {
        if (! $this->isUsable($integration)) {
            return;
        }

        $this->attempt($integration, null, 'import', function () use ($integration) {
            $window = $integration->therapist->bookingSettings->max_window_days ?? 60;
            $events = $this->google->events($integration, [
                'timeMin' => now()->toRfc3339String(),
                'timeMax' => now()->addDays($window + 1)->toRfc3339String(),
            ]);

            $rows = collect($events)->filter($this->isBusy(...))->map(fn (array $event) => [
                'therapist_id' => $integration->therapist_id,
                'calendar_integration_id' => $integration->id,
                'starts_at' => $this->time($event['start'])->utc(),
                'ends_at' => $this->time($event['end'])->utc(),
                'source' => 'google',
                // The title is deliberately not stored.
                'reason' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all();

            DB::transaction(function () use ($integration, $rows) {
                $integration->therapist->calendarBlocks()->where('calendar_integration_id', $integration->id)->delete();
                DB::table('therapist_calendar_blocks')->insert($rows);
            });

            $integration->update(['last_synced_at' => now(), 'last_error' => null, 'status' => 'connected']);
            $this->listings->refresh($integration->therapist);
        });
    }

    public function disconnect(CalendarIntegration $integration): void
    {
        $this->google->revoke($integration);
        $therapist = $integration->therapist;
        $therapist->bookings()->whereNotNull('external_event_id')->update(['external_event_id' => null]);
        $integration->delete();
        $this->listings->refresh($therapist);
    }

    /** @phpstan-assert-if-true CalendarIntegration $integration */
    private function isUsable(?CalendarIntegration $integration): bool
    {
        return $integration !== null
            && $integration->status === 'connected'
            && $this->entitlements->allows($integration->therapist, Feature::GoogleCalendar);
    }

    private function attempt(CalendarIntegration $integration, ?Booking $booking, string $action, callable $work): void
    {
        try {
            $work();
            $integration->syncEvents()->create(['booking_id' => $booking?->id, 'action' => $action, 'status' => 'ok']);
        } catch (Throwable $exception) {
            $integration->syncEvents()->create([
                'booking_id' => $booking?->id, 'action' => $action, 'status' => 'failed',
                'message' => Str::limit($exception->getMessage(), 480),
            ]);

            if ($exception instanceof CalendarAccessRevoked) {
                return;
            }

            $integration->update(['last_error' => 'The last sync did not complete. We will try again.']);

            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    private function eventFor(Booking $booking): array
    {
        return [
            // No client name or service: calendars are often shared or shown on phones.
            'summary' => 'Therapista appointment',
            'description' => "Booking {$booking->reference}. Details: ".route('therapist.bookings.show', $booking),
            'start' => ['dateTime' => $booking->localStart()->toRfc3339String(), 'timeZone' => $booking->timezone],
            'end' => ['dateTime' => $booking->localEnd()->toRfc3339String(), 'timeZone' => $booking->timezone],
            'visibility' => 'private',
            'extendedProperties' => ['private' => ['therapista' => $booking->reference]],
        ];
    }

    /** @param array<string, mixed> $event */
    private function isBusy(array $event): bool
    {
        $declined = collect($event['attendees'] ?? [])
            ->contains(fn (array $attendee) => ($attendee['self'] ?? false) && ($attendee['responseStatus'] ?? '') === 'declined');

        return ($event['status'] ?? '') !== 'cancelled'
            && ($event['transparency'] ?? 'opaque') !== 'transparent'
            && ! isset($event['extendedProperties']['private']['therapista'])
            && ! $declined
            && isset($event['start'], $event['end']);
    }

    /** @param array{dateTime?: string, date?: string} $value */
    private function time(array $value): CarbonImmutable
    {
        return isset($value['dateTime'])
            ? CarbonImmutable::parse($value['dateTime'])
            : CarbonImmutable::parse($value['date'] ?? 'now', config('therapista.timezone'));
    }
}
