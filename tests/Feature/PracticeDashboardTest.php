<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Therapist;
use App\Models\User;
use App\Services\WorkQueue;
use Database\Seeders\DemoSeeder;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PracticeDashboardTest extends TestCase
{
    public function test_the_overview_adds_up_the_therapists_own_work(): void
    {
        $this->travelTo('2027-03-10 08:00:00');
        $this->seed(DemoSeeder::class);
        $user = User::where('email', 'naledi@example.com')->firstOrFail();
        $therapist = $user->therapist;
        $agreed = [BookingStatus::Confirmed, BookingStatus::Rescheduled, BookingStatus::Completed];
        $value = (int) $therapist->bookings()->whereIn('status', $agreed)->where('starts_at', '<', '2027-03-31 22:00:00')->sum('fee_cents');
        $this->assertGreaterThan(0, $value);

        $this->actingAs($user)->get('/practice')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('months', 12)
            ->where('months.11.label', 'Mar 2027')
            ->where('months', fn ($months) => collect($months)->sum('value_cents') === $value)
            ->where('counts.confirmed', $therapist->bookings()->whereIn('status', $agreed)->where('ends_at', '>', now())->count())
            ->where('waiting.0.count', $therapist->enquiries()->where('therapist_unread', true)->where('is_spam', false)->count())
            ->where('waiting.1.count', $therapist->bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::RescheduleRequested])->count())
            ->etc());
    }

    public function test_a_basic_package_shows_no_booking_figures(): void
    {
        $therapist = Therapist::factory()->listed('basic')->create();

        $this->actingAs($therapist->user)->get('/practice')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('upcoming', null)->where('counts.upcoming', null)->has('months', 12)->etc());
    }

    public function test_only_unread_replies_wait_for_a_client(): void
    {
        $this->assertNull(app(WorkQueue::class)->for(null));
        $this->assertSame([['label' => 'Unread replies', 'count' => 0, 'href' => '/account/enquiries?show=unread']], app(WorkQueue::class)->for(User::factory()->create()));
    }
}
