<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\SearchDailyStat;
use App\Models\Therapist;
use App\Models\TherapistDailyStat;
use Illuminate\Support\Facades\DB;

/** Daily counters. No visitor is identified and nothing is stored per person. */
class AnalyticsService
{
    /** @param 'profile_views'|'contact_clicks'|'enquiries'|'bookings' $metric */
    public function increment(Therapist $therapist, string $metric): void
    {
        TherapistDailyStat::upsert(
            [['therapist_id' => $therapist->id, 'date' => $this->today(), $metric => 1]],
            ['therapist_id', 'date'],
            [$metric => DB::raw("{$metric} + 1")],
        );
    }

    /** @param array<string, list<string>> $dimensions */
    public function recordSearch(array $dimensions): void
    {
        $rows = [];

        foreach ($dimensions as $dimension => $values) {
            foreach (array_unique($values) as $value) {
                $rows[] = ['date' => $this->today(), 'dimension' => $dimension, 'value' => mb_substr($value, 0, 160), 'searches' => 1];
            }
        }

        if ($rows !== []) {
            SearchDailyStat::upsert($rows, ['date', 'dimension', 'value'], ['searches' => DB::raw('searches + 1')]);
        }
    }

    /** @return array{series: list<array{date: string, profile_views: int, contact_clicks: int, enquiries: int, bookings: int}>, totals: array<string, int>, previous: array<string, int>} */
    public function forTherapist(Therapist $therapist, int $days): array
    {
        $start = now(config('therapista.timezone'))->startOfDay()->subDays($days - 1);
        $rows = $therapist->dailyStats()->where('date', '>=', $start->subDays($days)->format('Y-m-d'))->get()
            ->keyBy(fn (TherapistDailyStat $row) => $row->date->format('Y-m-d'));

        $series = [];
        $metrics = ['profile_views', 'contact_clicks', 'enquiries', 'bookings'];
        $totals = array_fill_keys($metrics, 0);
        $previous = array_fill_keys($metrics, 0);

        for ($i = 0; $i < $days; $i++) {
            $key = $start->addDays($i)->format('Y-m-d');
            $point = ['date' => $key];

            foreach ($metrics as $metric) {
                $point[$metric] = (int) ($rows->get($key)?->getAttribute($metric) ?? 0);
                $totals[$metric] += $point[$metric];
                $previous[$metric] += (int) ($rows->get($start->subDays($days - $i)->format('Y-m-d'))?->getAttribute($metric) ?? 0);
            }

            $series[] = $point;
        }

        return ['series' => $series, 'totals' => $totals, 'previous' => $previous];
    }

    /**
     * The last twelve months, oldest first. The value of sessions is what the therapist's
     * clients agreed to pay them for appointments in that month that were not cancelled.
     *
     * @return list<array{label: string, profile_views: int, enquiries: int, bookings: int, value_cents: int}>
     */
    public function months(Therapist $therapist): array
    {
        $first = now(config('therapista.timezone'))->startOfMonth()->subMonths(11);
        $counts = $therapist->dailyStats()->where('date', '>=', $first->format('Y-m-d'))
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') m, SUM(profile_views) views, SUM(enquiries) enquiries, SUM(bookings) bookings")->groupBy('m')->toBase()->get()->keyBy('m');
        $value = $therapist->bookings()->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Rescheduled, BookingStatus::Completed])
            ->where('starts_at', '>=', $first->utc())->where('starts_at', '<', $first->addMonths(12)->utc())
            ->selectRaw("DATE_FORMAT(CONVERT_TZ(starts_at, '+00:00', '+02:00'), '%Y-%m') m, SUM(fee_cents) cents")->groupBy('m')->toBase()->pluck('cents', 'm');

        return array_map(function (int $index) use ($first, $counts, $value) {
            $month = $first->addMonths($index);
            $row = $counts->get($month->format('Y-m'));

            return [
                'label' => $month->format('M Y'), 'profile_views' => (int) ($row->views ?? 0), 'enquiries' => (int) ($row->enquiries ?? 0),
                'bookings' => (int) ($row->bookings ?? 0), 'value_cents' => (int) ($value[$month->format('Y-m')] ?? 0),
            ];
        }, range(0, 11));
    }

    private function today(): string
    {
        return now(config('therapista.timezone'))->format('Y-m-d');
    }
}
