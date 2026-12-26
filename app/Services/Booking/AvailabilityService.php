<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Models\PublicHoliday;
use App\Models\ServiceMode;
use App\Models\Therapist;
use App\Models\TherapistAvailabilityException;
use App\Models\TherapistBookingSetting;
use App\Models\TherapistService;
use App\Models\TherapistWorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out bookable start times. Working hours are local South African times;
 * bookings and blocks are UTC. Everything here compares UTC instants.
 *
 * @phpstan-type Span array{0: CarbonImmutable, 1: CarbonImmutable}
 */
class AvailabilityService
{
    /**
     * Start times per local date, for one service in one mode at one place.
     *
     * @return array<string, list<CarbonImmutable>> keyed by Y-m-d
     */
    public function slots(
        Therapist $therapist,
        TherapistService $service,
        ServiceMode $mode,
        ?int $locationId,
        CarbonImmutable $fromDate,
        CarbonImmutable $toDate,
        ?int $ignoreBookingId = null,
    ): array {
        $settings = $therapist->bookingSettings;

        if ($settings === null || $toDate->lessThan($fromDate)) {
            return [];
        }

        $timezone = config('therapista.timezone');
        $from = CarbonImmutable::parse($fromDate->format('Y-m-d'), $timezone);
        $to = CarbonImmutable::parse($toDate->format('Y-m-d'), $timezone);

        $earliest = CarbonImmutable::now()->addHours($service->min_notice_hours ?? $settings->min_notice_hours);
        $latest = CarbonImmutable::now($timezone)->addDays($service->max_window_days ?? $settings->max_window_days)->endOfDay();
        $buffer = $service->buffer_minutes ?? $settings->buffer_minutes;

        $busy = $this->busy($therapist, $from->utc(), $to->endOfDay()->utc(), $ignoreBookingId);
        $step = $settings->slotStepMinutes();
        $hours = $therapist->workingHours()->get()->filter(fn (TherapistWorkingHour $row) => ($row->mode === null || $row->mode === $mode->mode)
            && ($row->practice_location_id === null || $row->practice_location_id === $locationId));
        $exceptions = $therapist->availabilityExceptions()
            ->whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get()
            ->groupBy(fn (TherapistAvailabilityException $row) => $row->date->format('Y-m-d'));
        $holidays = $settings->closed_on_public_holidays
            ? PublicHoliday::whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get()
                ->map(fn (PublicHoliday $holiday) => $holiday->date->format('Y-m-d'))->all()
            : [];
        $rules = $service->availabilityRules()->get()->filter(fn ($rule) => $rule->mode === null || $rule->mode === $mode->mode);

        $result = [];

        for ($date = $from; $date->lessThanOrEqualTo($to) && $date->lessThanOrEqualTo($latest); $date = $date->addDay()) {
            $key = $date->format('Y-m-d');
            $windows = $this->windows($date, $hours, $exceptions->get($key, collect()), in_array($key, $holidays, true));

            if ($rules->isNotEmpty()) {
                $allowed = $rules->where('weekday', $date->dayOfWeekIso)
                    ->map(fn ($rule) => [$this->at($date, $rule->start_time), $this->at($date, $rule->end_time)])->values()->all();
                $windows = $this->intersect($windows, array_values($allowed));
            }

            // Keyed by timestamp, because overlapping hours can offer the same start twice.
            $day = [];

            foreach ($windows as [$open, $close]) {
                for ($start = $open; $start->addMinutes($mode->duration_minutes)->lessThanOrEqualTo($close); $start = $start->addMinutes($step)) {
                    if ($start->lessThan($earliest) || $start->greaterThan($latest)) {
                        continue;
                    }

                    if (! $this->overlaps($start, $start->addMinutes($mode->duration_minutes + $buffer), $busy)) {
                        $day[$start->getTimestamp()] = $start;
                    }
                }
            }

            if ($day !== []) {
                ksort($day);
                $result[$key] = array_values($day);
            }
        }

        return $result;
    }

    public function isAvailable(
        Therapist $therapist,
        TherapistService $service,
        ServiceMode $mode,
        ?int $locationId,
        CarbonImmutable $start,
        ?int $ignoreBookingId = null,
    ): bool {
        $local = $start->setTimezone(config('therapista.timezone'));
        $slots = $this->slots($therapist, $service, $mode, $locationId, $local, $local, $ignoreBookingId);

        return collect($slots[$local->format('Y-m-d')] ?? [])
            ->contains(fn (CarbonImmutable $slot) => $slot->getTimestamp() === $start->getTimestamp());
    }

    /**
     * The first open time across all bookable services, for search and cards.
     *
     * @param  Collection<int, TherapistService>  $services
     */
    public function nextAvailable(Therapist $therapist, Collection $services): ?CarbonImmutable
    {
        $settings = $therapist->bookingSettings;

        if ($settings === null || ! $therapist->workingHours()->exists() && ! $therapist->availabilityExceptions()->where('is_closed', false)->exists()) {
            return null;
        }

        $today = CarbonImmutable::now(config('therapista.timezone'))->startOfDay();
        $last = $today->addDays($settings->max_window_days);

        // Look a fortnight at a time, so a therapist with space soon costs little.
        for ($from = $today; $from->lessThanOrEqualTo($last); $from = $from->addDays(14)) {
            $first = null;

            foreach ($services->where('is_bookable', true) as $service) {
                foreach ($service->modes as $mode) {
                    $locationIds = $mode->mode === ConsultationMode::InPerson ? $service->locations->pluck('id')->all() : [null];

                    foreach ($locationIds as $locationId) {
                        $slots = $this->slots($therapist, $service, $mode, $locationId, $from, $from->addDays(13));
                        $candidate = $slots === [] ? null : $slots[array_key_first($slots)][0];

                        if ($candidate !== null && ($first === null || $candidate->lessThan($first))) {
                            $first = $candidate;
                        }
                    }
                }
            }

            if ($first !== null) {
                return $first->utc();
            }
        }

        return null;
    }

    public function blockedUntil(CarbonImmutable $end, TherapistService $service, TherapistBookingSetting $settings): CarbonImmutable
    {
        return $end->addMinutes($service->buffer_minutes ?? $settings->buffer_minutes);
    }

    /** @return list<Span> */
    private function busy(Therapist $therapist, CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreBookingId): array
    {
        $bookings = $therapist->bookings()
            ->whereIn('status', BookingStatus::occupying())
            ->where('blocked_from', '<', $to->addDay())->where('blocked_until', '>', $from)
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->get(['id', 'blocked_from', 'blocked_until'])
            ->map(fn ($booking) => [$booking->blocked_from, $booking->blocked_until]);

        $blocks = $therapist->calendarBlocks()
            ->where('starts_at', '<', $to->addDay())->where('ends_at', '>', $from)
            ->get(['id', 'starts_at', 'ends_at'])
            ->map(fn ($block) => [$block->starts_at, $block->ends_at]);

        return [...$bookings->all(), ...$blocks->all()];
    }

    /** @param list<Span> $busy */
    private function overlaps(CarbonImmutable $start, CarbonImmutable $end, array $busy): bool
    {
        foreach ($busy as [$from, $until]) {
            if ($start->lessThan($until) && $end->greaterThan($from)) {
                return true;
            }
        }

        return false;
    }

    /**
     * When one date is open, before appointments and blocks are taken out.
     *
     * @param  Collection<int, TherapistWorkingHour>  $hours
     * @param  Collection<int, TherapistAvailabilityException>  $exceptions
     * @return list<Span>
     */
    public function windows(CarbonImmutable $date, Collection $hours, Collection $exceptions, bool $isHoliday): array
    {
        $special = $exceptions->where('is_closed', false)->filter(fn ($row) => $row->start_time !== null && $row->end_time !== null);

        // Special hours replace the weekly pattern, and also open a public holiday.
        $windows = $special->isNotEmpty()
            ? $special->map(fn ($row) => [$this->at($date, $row->start_time), $this->at($date, $row->end_time)])->values()->all()
            : ($isHoliday ? [] : $hours->where('weekday', $date->dayOfWeekIso)
                ->map(fn (TherapistWorkingHour $row) => [$this->at($date, $row->start_time), $this->at($date, $row->end_time)])
                ->values()->all());
        $windows = array_values($windows);

        foreach ($exceptions->where('is_closed', true) as $closure) {
            if ($closure->start_time === null || $closure->end_time === null) {
                return [];
            }

            $windows = $this->subtract($windows, [$this->at($date, $closure->start_time), $this->at($date, $closure->end_time)]);
        }

        return $windows;
    }

    private function at(CarbonImmutable $date, string $time): CarbonImmutable
    {
        return $date->setTimeFromTimeString($time);
    }

    /**
     * @param  list<Span>  $windows
     * @param  Span  $gap
     * @return list<Span>
     */
    private function subtract(array $windows, array $gap): array
    {
        $result = [];

        foreach ($windows as [$open, $close]) {
            if ($gap[1]->lessThanOrEqualTo($open) || $gap[0]->greaterThanOrEqualTo($close)) {
                $result[] = [$open, $close];

                continue;
            }

            if ($gap[0]->greaterThan($open)) {
                $result[] = [$open, $gap[0]];
            }

            if ($gap[1]->lessThan($close)) {
                $result[] = [$gap[1], $close];
            }
        }

        return $result;
    }

    /**
     * @param  list<Span>  $windows
     * @param  list<Span>  $allowed
     * @return list<Span>
     */
    private function intersect(array $windows, array $allowed): array
    {
        $result = [];

        foreach ($windows as [$open, $close]) {
            foreach ($allowed as [$from, $until]) {
                $start = $open->max($from);
                $end = $close->min($until);

                if ($start->lessThan($end)) {
                    $result[] = [$start, $end];
                }
            }
        }

        return $result;
    }
}
