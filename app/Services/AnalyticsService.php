<?php

namespace App\Services;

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

    private function today(): string
    {
        return now(config('therapista.timezone'))->format('Y-m-d');
    }
}
