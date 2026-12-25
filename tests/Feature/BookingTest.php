<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Therapist;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Services\Booking\AvailabilityService;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BuildsForms;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use BuildsForms;

    private Therapist $therapist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo($this->openDay('08:00')->subDays(7));
        $this->therapist = Therapist::factory()->listed()->create();
    }

    /** @param array<string, mixed> $changes */
    private function book(array $changes = []): Booking
    {
        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, $changes))->assertSessionHasNoErrors()->assertRedirect();

        return Booking::latest('id')->firstOrFail();
    }

    public function test_a_visitor_can_book_without_an_account(): void
    {
        $booking = $this->book();

        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertTrue($booking->starts_at->equalTo($this->openDay()));
        $this->assertSame(75000, $booking->fee_cents);
        Notification::assertSentTo($this->therapist->user, PlatformNotification::class);
        Notification::assertSentOnDemand(PlatformNotification::class);

        // The link in the email works without logging in; the bare address does not.
        $this->get($booking->manageUrl())->assertOk();
        $this->get("/bookings/{$booking->getRouteKey()}/manage")->assertForbidden();
    }

    public function test_the_same_time_cannot_be_booked_twice(): void
    {
        $this->book();

        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, ['email' => 'other@example.com']))->assertSessionHasErrors();
        // Fifteen minutes later still overlaps the first appointment.
        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, ['starts_at' => $this->openDay('10:30')->toIso8601String()]))->assertSessionHasErrors();
        $this->assertSame(1, Booking::count());
    }

    public function test_a_service_can_only_be_booked_in_a_mode_it_is_offered_in(): void
    {
        $assessment = $this->therapist->services()->create(['name' => 'Assessment']);
        $location = $this->therapist->locations()->firstOrFail();
        $assessment->locations()->attach($location);
        $assessment->modes()->create(['mode' => ConsultationMode::InPerson, 'fee_cents' => 200000, 'duration_minutes' => 120]);

        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, ['service_id' => $assessment->id]))->assertSessionHasErrors();
        $this->assertSame(0, Booking::count());

        $booking = $this->book(['service_id' => $assessment->id, 'mode' => 'in_person', 'location_id' => $location->id, 'channel' => null]);
        $this->assertSame(ConsultationMode::InPerson, $booking->mode);
        $this->assertSame(200000, $booking->fee_cents);
        $this->assertTrue($booking->ends_at->equalTo($this->openDay('12:00')));
    }

    public function test_working_hours_can_differ_by_mode(): void
    {
        $this->therapist->workingHours()->delete();
        $this->therapist->workingHours()->create(['weekday' => 2, 'start_time' => '09:00', 'end_time' => '12:00', 'mode' => ConsultationMode::Online]);
        $this->therapist->workingHours()->create(['weekday' => 2, 'start_time' => '14:00', 'end_time' => '16:00', 'mode' => ConsultationMode::InPerson]);
        $service = $this->therapist->services()->with('modes')->firstOrFail();
        $day = $this->openDay('00:00');
        $times = fn (ConsultationMode $mode, ?int $location) => array_map(fn ($slot) => $slot->format('H:i'),
            app(AvailabilityService::class)->slots($this->therapist, $service, $service->modes->firstWhere('mode', $mode), $location, $day, $day)[$day->format('Y-m-d')] ?? []);

        $online = $times(ConsultationMode::Online, null);
        $inPerson = $times(ConsultationMode::InPerson, $this->therapist->locations()->value('id'));

        $this->assertSame(['09:00', '11:00'], [$online[0], end($online)]);
        $this->assertSame(['14:00', '15:00'], [$inPerson[0], end($inPerson)]);
    }

    public function test_days_off_blocked_time_and_public_holidays_are_closed(): void
    {
        $service = $this->therapist->services()->with('modes')->firstOrFail();
        $mode = $service->modes->firstWhere('mode', ConsultationMode::Online);
        $from = $this->openDay('00:00');
        $slots = fn () => app(AvailabilityService::class)->slots($this->therapist->refresh(), $service, $mode, null, $from, $from->addDays(27));

        $this->therapist->availabilityExceptions()->create(['date' => '2027-03-03', 'is_closed' => true]);
        $this->therapist->calendarBlocks()->create(['starts_at' => $this->openDay('09:00')->utc(), 'ends_at' => $this->openDay('12:00')->utc()]);
        $open = $slots();

        $this->assertSame('12:00', $open['2027-03-02'][0]->format('H:i'));
        $this->assertArrayNotHasKey('2027-03-03', $open);
        $this->assertArrayNotHasKey('2027-03-06', $open, 'A Saturday has no working hours.');
        $this->assertArrayNotHasKey('2027-03-22', $open, 'Human Rights Day falls on a Sunday in 2027, so the Monday is a holiday.');
        $this->assertArrayHasKey('2027-03-23', $open);
    }

    public function test_approval_reschedule_cancel_and_complete(): void
    {
        $this->therapist->bookingSettings()->update(['confirmation_mode' => 'approval']);
        $booking = $this->book();
        $this->assertSame(BookingStatus::Pending, $booking->status);

        $user = $this->therapist->user;
        $this->actingAs($user)->post("/practice/bookings/{$booking->getRouteKey()}", ['action' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);

        $link = (string) parse_url($booking->manageUrl(), PHP_URL_QUERY);
        $new = $this->openDay('14:00');
        app(BookingService::class)->requestReschedule($booking, $new->utc(), null);
        $this->assertSame(BookingStatus::RescheduleRequested, $booking->refresh()->status);
        $this->assertTrue($booking->starts_at->equalTo($this->openDay()), 'The first time is kept until the therapist agrees.');

        $this->post("/practice/bookings/{$booking->getRouteKey()}", ['action' => 'approve_reschedule'])->assertSessionHasNoErrors();
        $this->assertTrue($booking->refresh()->starts_at->equalTo($new));

        $this->post("/practice/bookings/{$booking->getRouteKey()}", ['action' => 'complete'])->assertSessionHasErrors('form');
        $this->travelTo($new->addHours(2));
        $this->post("/practice/bookings/{$booking->getRouteKey()}", ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Completed, $booking->refresh()->status);

        // The signature from the first email still works, although the appointment has moved since.
        auth()->logout();
        $this->post("/bookings/{$booking->getRouteKey()}/review?{$link}", ['rating' => 5, 'body' => 'Kind, clear and on time.', 'display_name' => 'Lerato'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('therapist_reviews', ['booking_id' => $booking->id, 'status' => 'pending']);
        $this->expectException(BookingException::class);
        app(BookingService::class)->cancelByClient($booking, null);
    }

    public function test_a_cancelled_time_opens_again(): void
    {
        $booking = $this->book();
        app(BookingService::class)->cancelByClient($booking, null, 'I am ill');

        $this->assertSame(BookingStatus::CancelledByClient, $booking->refresh()->status);
        $this->book(['email' => 'next@example.com']);
        $this->assertSame(2, Booking::count());
    }

    public function test_basic_practitioners_cannot_be_booked(): void
    {
        $basic = Therapist::factory()->listed('basic')->create();

        $this->post("/therapists/{$basic->slug}/book", $this->bookingInput($basic))->assertSessionHasErrors();
        $this->assertSame(0, Booking::count());
    }

    public function test_practitioners_and_clients_cannot_open_each_others_bookings(): void
    {
        $booking = $this->book();
        $stranger = Therapist::factory()->listed()->create();

        $this->actingAs($stranger->user)->get("/practice/bookings/{$booking->getRouteKey()}")->assertForbidden();
        $this->post("/practice/bookings/{$booking->getRouteKey()}", ['action' => 'cancel'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/bookings/{$booking->getRouteKey()}/manage")->assertForbidden();
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
    }
}
