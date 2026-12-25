<?php

namespace Tests\Support;

use App\Enums\ConsultationMode;
use App\Models\Therapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;

/** Valid form input, so each test only spells out what it is about. */
trait BuildsForms
{
    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function human(array $fields): array
    {
        return ['form_started' => Crypt::encryptString((string) now()->subSeconds(20)->getTimestamp()), 'company_website' => '', ...$fields];
    }

    /** A weekday at least a week ahead that is not a public holiday, in South African time. */
    protected function openDay(string $time = '10:00'): CarbonImmutable
    {
        return CarbonImmutable::parse("2027-03-02 {$time}", 'Africa/Johannesburg');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function bookingInput(Therapist $therapist, array $changes = []): array
    {
        $service = $therapist->services()->firstOrFail();

        return $this->human([
            'service_id' => $service->id, 'mode' => ConsultationMode::Online->value, 'location_id' => null, 'channel' => 'video',
            'starts_at' => $this->openDay()->toIso8601String(),
            'first_name' => 'Lerato', 'last_name' => 'Example', 'email' => 'lerato@example.com', 'phone' => '082 123 4567', 'message' => null, 'terms' => true,
            ...$changes,
        ]);
    }
}
