<?php

namespace Tests\Feature;

use App\Jobs\ImportCalendarBusyPeriods;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleCalendarTest extends TestCase
{
    public function test_a_practitioner_can_connect_a_google_calendar(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 3600]),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'calendar@example.com']),
        ]);
        $user = User::where('email', 'naledi@example.com')->firstOrFail();

        $this->actingAs($user)->withSession(['google_oauth_state' => 'state'])
            ->get(route('therapist.google.callback', ['state' => 'state', 'code' => 'code']))->assertRedirect(route('therapist.calendar'));

        $integration = $user->therapist?->calendarIntegration()->first();
        $this->assertSame('calendar@example.com', $integration?->account_email);
        $this->assertSame('refresh', $integration->refresh_token);
        $this->assertTrue($integration->token_expires_at->isFuture());
        Queue::assertPushed(ImportCalendarBusyPeriods::class);
    }
}
