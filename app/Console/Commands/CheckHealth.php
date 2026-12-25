<?php

namespace App\Console\Commands;

use App\Services\HealthCheck;
use App\Services\NotificationCentre;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('health:check')]
#[Description('Check the parts the site depends on and email the operations address when one is down')]
class CheckHealth extends Command
{
    public function handle(HealthCheck $health, NotificationCentre $notifications): int
    {
        $problems = $health->problems();

        if ($problems === []) {
            Cache::forget('health.alerted');
            $this->info('All checks passed.');

            return self::SUCCESS;
        }

        array_map($this->error(...), $problems);

        // One email per set of problems per six hours is enough.
        $signature = md5(implode('|', array_map(fn (string $line) => strtok($line, ':'), $problems)));

        if (Cache::get('health.alerted') !== $signature) {
            Cache::put('health.alerted', $signature, now()->addHours(6));
            $notifications->operations('Therapista needs attention', implode("\n", $problems));
        }

        return self::FAILURE;
    }
}
