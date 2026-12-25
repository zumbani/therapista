<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Services\Calendar\CalendarSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncBookingToCalendar implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly int $bookingId) {}

    public function handle(CalendarSyncService $sync): void
    {
        $sync->pushBooking(Booking::with('therapist.calendarIntegration')->findOrFail($this->bookingId));
    }
}
