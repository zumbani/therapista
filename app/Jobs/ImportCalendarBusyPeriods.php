<?php

namespace App\Jobs;

use App\Models\CalendarIntegration;
use App\Services\Calendar\CalendarSyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportCalendarBusyPeriods implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $integrationId) {}

    public function uniqueId(): string
    {
        return (string) $this->integrationId;
    }

    public function handle(CalendarSyncService $sync): void
    {
        $integration = CalendarIntegration::find($this->integrationId);

        if ($integration !== null) {
            $sync->importBusyPeriods($integration);
        }
    }
}
