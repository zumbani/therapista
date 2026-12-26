<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Models\Booking;
use App\Models\Therapist;
use App\Services\Booking\AvailabilityService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsForms;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use BuildsForms;

    private const DAY = '2027-03-02';

    private Therapist $therapist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo($this->openDay('08:00')->subDays(7));
        $this->therapist = Therapist::factory()->listed()->create();
        $this->actingAs($this->therapist->user);
    }

    /** @param list<array<string, mixed>>|null $hours */
    private function setUpSlots(int $length, int $break = 0, ?array $hours = null): void
    {
        $this->put('/practice/calendar/hours', [
            'slot_interval_minutes' => $length, 'buffer_minutes' => $break,
            'hours' => $hours ?? [['weekday' => 2, 'start_time' => '09:00', 'end_time' => '13:00', 'mode' => null, 'practice_location_id' => null]],
        ])->assertSessionHasNoErrors();
    }

    /** @return list<string> What a client is offered. */
    private function offered(string $date = self::DAY, ConsultationMode $mode = ConsultationMode::Online): array
    {
        $therapist = $this->therapist->fresh();
        $service = $therapist->services()->with('modes')->firstOrFail();
        $day = $this->openDay('00:00')->setDateFrom($date);
        $place = $mode === ConsultationMode::InPerson ? $therapist->locations()->value('id') : null;

        return array_map(fn ($slot) => $slot->format('H:i'), app(AvailabilityService::class)->slots($therapist, $service, $service->mode($mode), $place, $day, $day)[$date] ?? []);
    }

    /** @return array<string, mixed> One day as the practitioner sees it. */
    private function day(string $date = self::DAY): array
    {
        $day = [];
        $this->get("/practice/calendar?week={$date}")->assertOk()->assertInertia(function (Assert $page) use (&$day, $date) {
            $page->component('therapist/Calendar');
            $day = collect($page->toArray()['props']['week']['days'])->firstWhere('date', $date);
        });

        return $day;
    }

    /** @param list<array{string, string}> $spans */
    private function mark(string $as, array $spans, ?string $reason = null)
    {
        return $this->from('/practice/calendar')->put('/practice/calendar/slots', [
            'as' => $as, 'reason' => $reason,
            'slots' => array_map(fn (array $span) => ['starts_at' => self::DAY.'T'.$span[0], 'ends_at' => self::DAY.'T'.$span[1]], $spans),
        ]);
    }

    private function book(string $time = '10:00'): Booking
    {
        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, ['starts_at' => $this->openDay($time)->toIso8601String()]))->assertSessionHasNoErrors();

        return Booking::latest('id')->firstOrFail();
    }

    public function test_slots_can_be_any_length_with_a_break_between(): void
    {
        $this->therapist->services()->firstOrFail()->modes()->update(['duration_minutes' => 50]);

        $this->setUpSlots(60);
        $this->assertSame(['09:00', '10:00', '11:00', '12:00'], $this->offered());

        $this->setUpSlots(50, 10);
        $this->assertSame(['09:00', '10:00', '11:00', '12:00'], $this->offered());
        $this->assertSame(['09:00', '09:50'], [$this->day()['slots'][0]['from'], $this->day()['slots'][0]['until']]);

        $this->setUpSlots(75, 5);
        $this->assertSame(['09:00', '10:20', '11:40'], $this->offered());
        $this->assertSame($this->offered(), array_column($this->day()['slots'], 'from'));

        $this->put('/practice/calendar/hours', ['slot_interval_minutes' => 3, 'buffer_minutes' => 0, 'hours' => []])->assertSessionHasErrors('slot_interval_minutes');
    }

    public function test_a_booking_with_a_break_does_not_take_the_next_slot(): void
    {
        $this->setUpSlots(60, 10, [['weekday' => 2, 'start_time' => '09:00', 'end_time' => '13:00']]);
        $this->assertSame(['09:00', '10:10', '11:20'], $this->offered());

        $this->book('09:00');
        $this->assertSame(['10:10', '11:20'], $this->offered());
    }

    public function test_slots_can_be_blocked_as_booked_or_unavailable_and_opened_again(): void
    {
        $this->setUpSlots(60);

        $this->mark('booked', [['09:00', '10:00']], 'Phone booking')->assertSessionHasNoErrors();
        $this->mark('unavailable', [['11:00', '12:00'], ['12:00', '13:00']])->assertSessionHasNoErrors();
        $this->assertSame(['10:00'], $this->offered());
        $this->assertSame(['booked', 'open', 'unavailable', 'unavailable'], array_column($this->day()['slots'], 'state'));
        $this->assertSame('Phone booking', $this->day()['slots'][0]['label']);

        // Changing the kind replaces the block instead of adding a second one.
        $this->mark('unavailable', [['09:00', '10:00']])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->therapist->calendarBlocks()->count());

        $this->mark('open', [['09:00', '10:00'], ['12:00', '13:00']])->assertSessionHasNoErrors();
        $this->assertSame(['09:00', '10:00', '12:00'], $this->offered());
    }

    public function test_opening_one_slot_keeps_the_rest_of_a_longer_block(): void
    {
        $this->setUpSlots(60);
        $this->therapist->calendarBlocks()->create(['starts_at' => $this->openDay('09:00')->utc(), 'ends_at' => $this->openDay('13:00')->utc(), 'reason' => 'Training']);
        $this->assertSame([], $this->offered());

        $this->mark('open', [['10:00', '11:00']])->assertSessionHasNoErrors();
        $this->assertSame(['10:00'], $this->offered());
        $this->assertSame('Training', $this->day()['slots'][3]['label']);
    }

    public function test_a_client_appointment_cannot_be_blocked_over(): void
    {
        $this->setUpSlots(60);
        $booking = $this->book();

        $this->mark('unavailable', [['09:00', '10:00'], ['10:00', '11:00']])->assertSessionHasErrors('form');
        $this->assertSame(0, $this->therapist->calendarBlocks()->count(), 'Either every slot is blocked or none.');

        $slot = $this->day()['slots'][1];
        $this->assertSame(['appointment', $booking->reference], [$slot['state'], $slot['booking']]);
    }

    public function test_whole_days_can_be_blocked_and_opened_again(): void
    {
        $this->setUpSlots(60, hours: [['weekday' => 2, 'start_time' => '09:00', 'end_time' => '11:00'], ['weekday' => 3, 'start_time' => '09:00', 'end_time' => '11:00']]);
        $booking = $this->book();

        $this->put('/practice/calendar/days', ['dates' => [self::DAY, '2027-03-03'], 'is_closed' => true, 'reason' => 'Leave'])->assertSessionHasNoErrors();
        $this->assertSame([[], []], [$this->offered(), $this->offered('2027-03-03')]);
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status, 'Blocking a day never cancels an appointment.');

        $day = $this->day();
        $this->assertSame(['blocked', 'Leave', []], [$day['status'], $day['reason'], $day['slots']]);
        $this->assertSame($booking->reference, $day['extras'][0]['booking'], 'The appointment is still shown on the blocked day.');

        $this->put('/practice/calendar/days', ['dates' => ['2027-03-03'], 'is_closed' => false])->assertSessionHasNoErrors();
        $this->assertSame([[], ['09:00', '10:00']], [$this->offered(), $this->offered('2027-03-03')]);

        $this->put('/practice/calendar/days', ['dates' => ['2027-01-05'], 'is_closed' => true])->assertSessionHasErrors('dates.0');
    }

    public function test_one_day_can_have_its_own_hours(): void
    {
        $this->setUpSlots(60);
        // A Sunday, and the public holiday after it, have no slots of their own.
        foreach (['2027-03-07', '2027-03-22'] as $date) {
            $this->assertSame([], $this->offered($date));
            $this->post('/practice/calendar/exceptions', ['date' => $date, 'start_time' => '10:00', 'end_time' => '12:00'])->assertSessionHasNoErrors();
            $this->assertSame(['10:00', '11:00'], $this->offered($date));
            $this->assertSame(['10:00', '11:00'], array_column($this->day($date)['slots'], 'from'));
        }
    }

    public function test_slots_say_when_they_are_for_one_kind_of_consultation(): void
    {
        $this->setUpSlots(60, hours: [
            ['weekday' => 2, 'start_time' => '09:00', 'end_time' => '10:00', 'mode' => 'online'],
            ['weekday' => 2, 'start_time' => '14:00', 'end_time' => '15:00', 'mode' => 'in_person'],
        ]);

        $this->assertSame(['Online only', 'Face-to-face only'], array_column($this->day()['slots'], 'only'));
        $this->assertSame(['09:00'], $this->offered());
        $this->assertSame(['14:00'], $this->offered(mode: ConsultationMode::InPerson));
    }

    public function test_a_practitioner_only_changes_their_own_calendar(): void
    {
        $this->setUpSlots(60);
        $other = Therapist::factory()->listed()->create();
        $other->calendarBlocks()->create(['starts_at' => $this->openDay('09:00')->utc(), 'ends_at' => $this->openDay('10:00')->utc()]);

        $this->mark('open', [['09:00', '10:00']])->assertSessionHasNoErrors();
        $this->assertSame(1, $other->calendarBlocks()->count());

        $basic = Therapist::factory()->listed('basic')->create();
        $this->actingAs($basic->user);
        $this->mark('booked', [['09:00', '10:00']])->assertSessionHasErrors();
        $this->put('/practice/calendar/days', ['dates' => [self::DAY], 'is_closed' => true])->assertSessionHasErrors();
    }
}
