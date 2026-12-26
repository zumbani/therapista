<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\PublicHoliday;
use App\Models\Therapist;
use App\Models\TherapistAvailabilityException;
use App\Models\TherapistCalendarBlock;
use App\Models\TherapistWorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The practitioner's own view of their slots: what is open, booked or blocked, and changing it. */
class SlotCalendar
{
    public const BOOKED = 'booked';

    public const UNAVAILABLE = 'unavailable';

    public const OPEN = 'open';

    public function __construct(private readonly AvailabilityService $availability) {}

    /**
     * Seven days from a Monday, each with its slots and anything that falls outside them.
     *
     * @return list<array<string, mixed>>
     */
    public function week(Therapist $therapist, CarbonImmutable $monday): array
    {
        $timezone = config('therapista.timezone');
        $settings = $therapist->bookingSettings;
        $end = $monday->addWeek();
        $dates = [$monday->format('Y-m-d'), $end->subDay()->format('Y-m-d')];
        $services = $therapist->services()->with('modes')->where('is_active', true)->where('is_bookable', true)->get();

        // The shortest session decides whether the last, shorter part of a day can still be booked.
        $step = $settings?->slotStepMinutes() ?? 60;
        $length = $settings->slot_interval_minutes ?? 60;
        $shortest = min($length, (int) ($services->flatMap->modes->min('duration_minutes') ?? $length));
        $noticeHours = $services->map(fn ($service) => $service->min_notice_hours ?? $settings->min_notice_hours ?? 0)->min() ?? $settings->min_notice_hours ?? 0;
        $windowDays = $services->map(fn ($service) => $service->max_window_days ?? $settings->max_window_days ?? 60)->max() ?? $settings->max_window_days ?? 60;
        $earliest = CarbonImmutable::now()->addHours($noticeHours);
        $latest = CarbonImmutable::now($timezone)->addDays($windowDays)->endOfDay();

        $hours = $therapist->workingHours()->with('location:id,name')->orderBy('start_time')->get();
        $exceptions = $therapist->availabilityExceptions()->whereBetween('date', $dates)->get()
            ->groupBy(fn (TherapistAvailabilityException $row) => $row->date->format('Y-m-d'));
        $holidays = PublicHoliday::whereBetween('date', $dates)->get()->keyBy(fn (PublicHoliday $row) => $row->date->format('Y-m-d'));
        $items = collect($this->items($therapist, $monday, $end));
        $days = [];

        for ($date = $monday; $date->lessThan($end); $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            /** @var Collection<int, TherapistAvailabilityException> $changes */
            $changes = $exceptions->get($key, collect());
            $isHoliday = ($settings->closed_on_public_holidays ?? true) && $holidays->has($key);
            $slots = [];

            foreach ($this->windows($date, $hours->where('weekday', $date->dayOfWeekIso)->values(), $changes, $isHoliday) as [$open, $close, $only]) {
                for ($start = $open; $start->addMinutes($shortest)->lessThanOrEqualTo($close); $start = $start->addMinutes($step)) {
                    $until = $start->addMinutes($length)->min($close);
                    $slots[] = [
                        ...$this->span($start, $until), 'only' => $only,
                        ...$this->state($items, $start, $until),
                        'is_past' => $start->isPast(),
                        'hint' => match (true) {
                            $start->lessThan($earliest) => 'Too soon to book',
                            $start->greaterThan($latest) => 'Not open for booking yet',
                            default => null,
                        },
                    ];
                }
            }

            $closure = $changes->first(fn ($row) => $row->is_closed && $row->start_time === null);
            $special = $changes->firstWhere('is_closed', false);
            $dayItems = $items->filter(fn (array $item) => $item['from']->lessThan($date->addDay()) && $item['until']->greaterThan($date));

            $days[] = [
                'date' => $key,
                'status' => match (true) {
                    $closure !== null => 'blocked',
                    $special !== null => 'special',
                    $isHoliday => 'holiday',
                    $hours->where('weekday', $date->dayOfWeekIso)->isEmpty() => 'closed',
                    default => 'open',
                },
                'reason' => $closure->reason ?? $special?->reason,
                'holiday' => $holidays->get($key)?->name,
                'special' => $special === null ? null : ['start_time' => substr((string) $special->start_time, 0, 5), 'end_time' => substr((string) $special->end_time, 0, 5)],
                'slots' => $slots,
                // Appointments and blocks that no slot shows, for example after the hours have changed.
                'extras' => $dayItems->reject(fn (array $item) => collect($slots)->contains('item', $item['key']))
                    ->map(fn (array $item) => [...$this->span($item['from']->max($date), $item['until']->min($date->addDay())), ...$this->describe($item)])->values()->all(),
            ];
        }

        return $days;
    }

    /**
     * Blocks slots, or opens them again. An appointment made by a client is never touched.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $spans
     */
    public function mark(Therapist $therapist, array $spans, string $as, ?string $reason): void
    {
        DB::transaction(function () use ($therapist, $spans, $as, $reason) {
            // The same lock as a new booking takes, so a client cannot book a slot while it is being blocked.
            Therapist::whereKey($therapist->id)->lockForUpdate()->firstOrFail();

            foreach ($spans as [$start, $end]) {
                $start = $start->utc();
                $end = $end->utc();

                if ($as !== self::OPEN && $therapist->bookings()->whereIn('status', BookingStatus::occupying())->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                    throw new BookingException('A client has an appointment at '.$start->setTimezone(config('therapista.timezone'))->format('H:i \o\n l j F').'. Move or cancel it first.');
                }

                $this->clear($therapist, $start, $end);

                if ($as !== self::OPEN) {
                    $therapist->calendarBlocks()->create(['starts_at' => $start, 'ends_at' => $end, 'source' => 'manual', 'kind' => $as, 'reason' => $reason]);
                }
            }
        }, attempts: 3);
    }

    /** Takes a span out of the manual blocks, keeping whatever they cover on either side. */
    private function clear(Therapist $therapist, CarbonImmutable $start, CarbonImmutable $end): void
    {
        foreach ($therapist->calendarBlocks()->where('source', 'manual')->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get() as $block) {
            $kept = ['source' => 'manual', 'kind' => $block->kind, 'reason' => $block->reason];

            if ($block->starts_at->lessThan($start)) {
                $therapist->calendarBlocks()->create([...$kept, 'starts_at' => $block->starts_at, 'ends_at' => $start]);
            }

            if ($block->ends_at->greaterThan($end)) {
                $therapist->calendarBlocks()->create([...$kept, 'starts_at' => $end, 'ends_at' => $block->ends_at]);
            }

            $block->delete();
        }
    }

    /**
     * The day's hours, each with a label when they are for one mode or place only.
     *
     * @param  Collection<int, TherapistWorkingHour>  $hours
     * @param  Collection<int, TherapistAvailabilityException>  $changes
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: string|null}>
     */
    private function windows(CarbonImmutable $date, Collection $hours, Collection $changes, bool $isHoliday): array
    {
        if ($changes->contains('is_closed', false)) {
            return array_map(fn (array $span) => [...$span, null], $this->availability->windows($date, collect(), $changes, $isHoliday));
        }

        return array_values($hours->flatMap(fn (TherapistWorkingHour $row) => array_map(
            fn (array $span) => [...$span, $row->location->name ?? match ($row->mode) {
                ConsultationMode::Online => 'Online only', ConsultationMode::InPerson => 'Face-to-face only', null => null,
            }],
            $this->availability->windows($date, collect([$row]), $changes, $isHoliday),
        ))->all());
    }

    /**
     * Everything that takes up time, with client appointments first because they matter most.
     *
     * @return list<array<string, mixed>>
     */
    private function items(Therapist $therapist, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = config('therapista.timezone');
        $local = fn ($time) => CarbonImmutable::instance($time)->setTimezone($timezone);

        $bookings = $therapist->bookings()->whereIn('status', [...BookingStatus::occupying(), BookingStatus::Completed, BookingStatus::NoShow])
            ->where('starts_at', '<', $to->utc())->where('blocked_until', '>', $from->utc())->orderBy('starts_at')->get()
            ->map(fn (Booking $row) => [
                'key' => "booking-{$row->id}", 'label' => $row->clientName(),
                'state' => in_array($row->status, [BookingStatus::Pending, BookingStatus::RescheduleRequested], true) ? 'request' : 'appointment',
                'from' => $local($row->starts_at), 'until' => $local($row->ends_at), 'busy_until' => $local($row->blocked_until),
                'booking' => $row->reference, 'block' => null,
            ]);
        $blocks = $therapist->calendarBlocks()->where('starts_at', '<', $to->utc())->where('ends_at', '>', $from->utc())->orderBy('starts_at')->get()
            ->map(fn (TherapistCalendarBlock $row) => [
                'key' => "block-{$row->id}", 'label' => $row->reason,
                'state' => $row->source === 'manual' ? $row->kind : 'google',
                'from' => $local($row->starts_at), 'until' => $local($row->ends_at), 'busy_until' => $local($row->ends_at),
                'booking' => null, 'block' => $row->source === 'manual' ? $row->id : null,
            ]);

        return [...$bookings->values()->all(), ...$blocks->sortBy(fn (array $row) => $row['state'] === 'google' ? 0 : 1)->values()->all()];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function state(Collection $items, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $item = $items->first(fn (array $item) => $item['from']->lessThan($end) && $item['until']->greaterThan($start));

        if ($item !== null) {
            return $this->describe($item);
        }

        // Only the break after an appointment reaches into this slot.
        $isBreak = $items->contains(fn (array $item) => $item['from']->lessThan($end) && $item['busy_until']->greaterThan($start));

        return ['state' => $isBreak ? 'break' : 'open', 'label' => null, 'booking' => null, 'block' => null, 'item' => null];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function describe(array $item): array
    {
        return ['state' => $item['state'], 'label' => $item['label'], 'booking' => $item['booking'], 'block' => $item['block'], 'item' => $item['key']];
    }

    /** @return array{starts_at: string, ends_at: string, from: string, until: string} */
    private function span(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return ['starts_at' => $start->format('Y-m-d\TH:i'), 'ends_at' => $end->format('Y-m-d\TH:i'), 'from' => $start->format('H:i'), 'until' => $end->format('H:i')];
    }
}
