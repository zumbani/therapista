<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Therapist;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\BuildsForms;
use Tests\TestCase;

/** Separate processes against a real database, because one process can never race itself. */
class BookingConcurrencyTest extends TestCase
{
    use BuildsForms;

    /** Other processes can only see committed rows. @return array<int, string|null> */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        // This test leaves rows behind, so the next one must start from a new database.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_only_one_of_several_simultaneous_bookings_for_a_time_succeeds(): void
    {
        $therapist = Therapist::factory()->listed()->create();
        $therapist->bookingSettings()->update(['max_window_days' => 365]);
        $start = $this->openDay()->utc()->toIso8601String();
        $barrier = (string) (microtime(true) + 2);

        $environment = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array'];

        $results = Process::pool(function (Pool $pool) use ($therapist, $start, $barrier, $environment) {
            foreach (range(1, 6) as $number) {
                $pool->path(base_path())->env($environment)->command([PHP_BINARY, 'tests/Support/book.php', (string) $therapist->id, $start, $barrier, (string) $number]);
            }
        })->start()->wait()->collect()->map(fn ($result) => trim($result->output().$result->errorOutput()));

        $this->assertSame(['booked' => 1, 'refused' => 5], $results->countBy()->sortKeys()->all());
        $this->assertSame(1, Booking::where('therapist_id', $therapist->id)->count());
    }
}
