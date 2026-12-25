<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\ClientStatus;
use App\Enums\Feature;
use App\Models\Booking;
use App\Models\Therapist;
use App\Services\Booking\BookingService;
use App\Services\NotificationCentre;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Signature('bookings:maintain')]
#[Description('Send appointment reminders, close past appointments and tell waiting clients about space')]
class MaintainBookings extends Command
{
    /** @var array<string, array{from: int, to: int, lead: string}> Minutes before the start in which each reminder may go out. */
    private const REMINDERS = [
        'reminder_24h' => ['from' => 21 * 60, 'to' => 24 * 60, 'lead' => 'tomorrow'],
        'reminder_2h' => ['from' => 20, 'to' => 2 * 60, 'lead' => 'in about two hours'],
    ];

    public function handle(BookingService $bookings, NotificationCentre $notifications, SubscriptionEntitlementService $entitlements): int
    {
        $agreed = [BookingStatus::Confirmed, BookingStatus::Rescheduled];

        foreach (self::REMINDERS as $type => $window) {
            $due = Booking::with('therapist')->whereIn('status', $agreed)->whereBetween('starts_at', [now()->addMinutes($window['from']), now()->addMinutes($window['to'])]);

            $this->each($type, $due, function (Booking $booking) use ($type, $window, $notifications, $entitlements): void {
                if (! $entitlements->allows($booking->therapist, Feature::Reminders)) {
                    return;
                }

                // The unique row is claimed first, so a second run cannot send it again. A moved appointment gets a new one.
                $claimed = DB::table('booking_notifications')->insertOrIgnore([
                    'booking_id' => $booking->id, 'type' => $type, 'for_starts_at' => $booking->starts_at, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($claimed === 1) {
                    $notifications->bookingReminder($booking, $window['lead']);
                }
            });
        }

        $this->each('unanswered requests closed', Booking::where('status', BookingStatus::Pending)->where('starts_at', '<=', now()),
            fn (Booking $booking) => $bookings->decline($booking, null, 'The practitioner did not answer in time.'));
        $this->each('unanswered moves closed', Booking::where('status', BookingStatus::RescheduleRequested)->where('starts_at', '<=', now()),
            fn (Booking $booking) => $bookings->declineReschedule($booking, null));
        $this->each('completed', Booking::whereIn('status', $agreed)->where('ends_at', '<=', now()->subDay()),
            fn (Booking $booking) => $bookings->complete($booking, null));

        $this->tellWaitingClients($notifications, $entitlements);

        return self::SUCCESS;
    }

    /** The three longest waiting per practitioner per day, so that one opening does not disappoint a crowd. */
    private function tellWaitingClients(NotificationCentre $notifications, SubscriptionEntitlementService $entitlements): void
    {
        $open = Therapist::where('is_listed', true)->where('can_book', true)->where('client_status', '!=', ClientStatus::NotAccepting)
            ->whereBetween('next_available_at', [now(), now()->addDays(14)])
            ->whereHas('waitingList', fn (Builder $query) => $query->where('status', 'waiting'))
            ->whereDoesntHave('waitingList', fn (Builder $query) => $query->where('notified_at', '>', now()->subDay()));

        foreach ($open->get() as $therapist) {
            if (! $entitlements->allows($therapist, Feature::WaitingList)) {
                continue;
            }

            foreach ($therapist->waitingList()->where('status', 'waiting')->oldest()->limit(3)->get() as $entry) {
                $entry->update(['status' => 'notified', 'notified_at' => now()]);
                $notifications->waitingListAvailable($entry);
            }
        }
    }

    /**
     * @param  Builder<Booking>  $query
     * @param  callable(Booking): void  $work
     */
    private function each(string $label, Builder $query, callable $work): void
    {
        $done = 0;

        foreach ($query->get() as $booking) {
            try {
                $work($booking);
                $done++;
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Booking {$booking->reference}: {$exception->getMessage()}");
            }
        }

        $this->line("{$done} {$label}");
    }
}
