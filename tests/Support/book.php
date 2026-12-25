<?php

// Makes one booking in its own process. BookingConcurrencyTest starts several at once.

use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use App\Exceptions\BookingException;
use App\Models\Therapist;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Notification;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Notification::fake();

[, $therapistId, $start, $barrier, $number] = $argv;
$therapist = Therapist::findOrFail((int) $therapistId);
$service = $therapist->services()->with('modes')->firstOrFail();

// Every process waits for the same instant, so that they really collide.
usleep(max(0, (int) (((float) $barrier - microtime(true)) * 1_000_000)));

try {
    app(BookingService::class)->create($therapist, $service, ConsultationMode::Online, null, OnlineChannel::Video, CarbonImmutable::parse($start), [
        'first_name' => 'Client', 'last_name' => $number, 'email' => "client{$number}@example.com", 'phone' => '0821234567', 'message' => null,
    ]);
    echo 'booked';
} catch (BookingException) {
    echo 'refused';
}
