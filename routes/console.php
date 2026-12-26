<?php

use App\Jobs\ImportCalendarBusyPeriods;
use App\Models\CalendarIntegration;
use App\Models\Therapist;
use App\Services\HealthCheck;
use App\Services\TherapistListingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::timezone('Africa/Johannesburg')->group(function () {
    Schedule::command('billing:run')->hourlyAt(5)->withoutOverlapping(120);
    Schedule::command('bookings:maintain')->everyTenMinutes()->withoutOverlapping(30);
    Schedule::command('therapista:daily')->dailyAt('02:30')->withoutOverlapping(240);
    Schedule::command('articles:publish-scheduled')->everyMinute()->withoutOverlapping(10);
    Schedule::command('health:check')->hourlyAt(20);

    // "Next available" goes stale on its own as time passes.
    Schedule::call(function (TherapistListingService $listings) {
        Therapist::where('can_book', true)->oldest('listing_refreshed_at')->limit(300)->get()->each(fn (Therapist $therapist) => $listings->refresh($therapist));
    })->name('listings:availability')->everyTenMinutes()->withoutOverlapping(30);

    Schedule::call(function () {
        CalendarIntegration::where('status', 'connected')->pluck('id')->each(fn (int $id) => ImportCalendarBusyPeriods::dispatch($id));
    })->name('calendar:import')->everyFifteenMinutes();

    Schedule::command('backup:clean')->dailyAt('01:00');
    Schedule::command('backup:run')->dailyAt('01:30');
    Schedule::command('backup:monitor')->dailyAt('07:00');
    Schedule::command('queue:prune-failed', ['--hours' => 720])->weekly();
    Schedule::command('auth:clear-resets')->daily();

    // Heartbeats for the health check: one from the scheduler, one through the queue.
    Schedule::call(fn () => Cache::put(HealthCheck::SCHEDULER_KEY, now()->getTimestamp(), 86400))->name('health:scheduler')->everyFiveMinutes();
    Schedule::call(function () {
        dispatch(fn () => Cache::put(HealthCheck::WORKER_KEY, now()->getTimestamp(), 86400));
    })->name('health:worker')->everyFiveMinutes();
});
