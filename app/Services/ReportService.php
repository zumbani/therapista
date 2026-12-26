<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Enquiry;
use App\Models\FeaturedListing;
use App\Models\Province;
use App\Models\SearchDailyStat;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPayment;
use App\Models\Therapist;
use App\Models\TherapistDailyStat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Admin figures. Every report is a title, column names and rows, so the screen
 * and both export formats share one definition.
 *
 * @phpstan-type Report array{title: string, columns: list<string>, rows: list<list<string|int|float>>, chart: 'bar'|'line'|null, value: int}
 */
class ReportService
{
    public const REPORTS = [
        'registrations' => 'Therapist registrations',
        'locations' => 'Therapists by location',
        'categories' => 'Most popular specialisations',
        'medical-aid' => 'Medical aid preferences',
        'enquiries' => 'Enquiry volumes',
        'bookings' => 'Booking volumes',
        'conversion' => 'Conversion rates',
        'revenue' => 'Subscription revenue',
        'churn' => 'Subscription churn',
        'failed-payments' => 'Failed payments',
        'featured' => 'Featured listing revenue',
    ];

    /** @return array<string, int> */
    public function overview(): array
    {
        $access = [SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue];
        $paying = Subscription::where('status', SubscriptionStatus::Active)->whereNotNull('gateway_token')->with('plan')->get();
        $plans = Subscription::whereIn('subscriptions.status', $access)
            ->join('subscription_plans', 'subscription_plans.id', '=', 'subscriptions.subscription_plan_id')
            ->groupBy('subscription_plans.key')->selectRaw('subscription_plans.`key` as plan_key, COUNT(*) as total')->pluck('total', 'plan_key');
        $monthly = $paying->where('billing_interval', BillingInterval::Month)->sum(fn (Subscription $s) => $s->plan->monthly_cents);
        $annual = $paying->where('billing_interval', BillingInterval::Year)->sum(fn (Subscription $s) => $s->plan->annual_cents);
        $month = now()->subDays(30);

        return [
            'therapists' => Therapist::count(),
            'listed' => Therapist::where('is_listed', true)->count(),
            'pending' => Therapist::whereIn('verification_status', ['pending', 'under_review'])->count(),
            'verified' => Therapist::where('verification_status', 'verified')->count(),
            'unverified' => Therapist::where('verification_status', '!=', 'verified')->count(),
            'basic' => (int) ($plans['basic'] ?? 0),
            'premium' => (int) ($plans['premium'] ?? 0),
            'active_subscriptions' => Subscription::whereIn('status', $access)->count(),
            'expired_subscriptions' => Subscription::whereIn('status', [SubscriptionStatus::Expired, SubscriptionStatus::Cancelled])->count(),
            'mrr_cents' => (int) round($monthly + $annual / 12),
            'annual_revenue_cents' => (int) $annual,
            'enquiries_30d' => Enquiry::where('is_spam', false)->where('created_at', '>=', $month)->count(),
            'bookings_total' => Booking::count(),
            'registrations_30d' => Therapist::where('created_at', '>=', $month)->count(),
            'cancellations_30d' => SubscriptionHistory::where('event', 'cancelled')->where('created_at', '>=', $month)->count(),
        ];
    }

    /**
     * The last twelve months, oldest first, including months without anything.
     *
     * @return list<array{month: string, label: string, bookings: int, enquiries: int, revenue_cents: int}>
     */
    public function months(): array
    {
        $first = CarbonImmutable::now(config('therapista.timezone'))->startOfMonth()->subMonths(11);
        $bookings = Booking::where('created_at', '>=', $first->utc())->selectRaw($this->month('created_at').' m, COUNT(*) total')->groupBy('m')->pluck('total', 'm');
        $enquiries = Enquiry::where('is_spam', false)->where('created_at', '>=', $first->utc())->selectRaw($this->month('created_at').' m, COUNT(*) total')->groupBy('m')->pluck('total', 'm');
        $revenue = SubscriptionPayment::where('status', PaymentStatus::Paid)->where('paid_at', '>=', $first->utc())->selectRaw($this->month('paid_at').' m, SUM(amount_cents) total')->groupBy('m')->pluck('total', 'm');

        return array_map(function (int $index) use ($first, $bookings, $enquiries, $revenue) {
            $month = $first->addMonths($index);
            $key = $month->format('Y-m');

            return ['month' => $key, 'label' => $month->format('M Y'), 'bookings' => (int) ($bookings[$key] ?? 0), 'enquiries' => (int) ($enquiries[$key] ?? 0), 'revenue_cents' => (int) ($revenue[$key] ?? 0)];
        }, range(0, 11));
    }

    /** @return Report */
    public function run(string $key, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = [$from->startOfDay()->utc(), $to->endOfDay()->utc()];
        $dates = [$from->format('Y-m-d'), $to->format('Y-m-d')];

        [$columns, $rows, $chart, $value] = match ($key) {
            'registrations' => [['Date', 'Registrations', 'Submitted for listing'], $this->byDay(
                Therapist::withTrashed()->whereBetween('created_at', $range)->selectRaw($this->day('created_at').' d, COUNT(*) a, SUM(onboarding_completed_at IS NOT NULL) b')), 'line', 1],
            'locations' => [['Province', 'City', 'Listed therapists'], $this->locations(), 'bar', 2],
            'categories' => [['Specialisation', 'Searches', 'Listed therapists offering it'], $this->categories($dates), 'bar', 1],
            'medical-aid' => [['Medical scheme', 'Searches', 'Listed therapists accepting it'], $this->medicalAid($dates), 'bar', 1],
            'enquiries' => [['Date', 'Enquiries', 'Held as spam'], $this->byDay(
                Enquiry::withTrashed()->whereBetween('created_at', $range)->selectRaw($this->day('created_at').' d, SUM(is_spam = 0) a, SUM(is_spam) b')), 'line', 1],
            'bookings' => [['Date', 'Bookings made', 'Later cancelled or declined'], $this->byDay(
                Booking::whereBetween('created_at', $range)->selectRaw($this->day('created_at')." d, COUNT(*) a, SUM(status IN ('declined','cancelled_by_client','cancelled_by_therapist')) b")), 'line', 1],
            'conversion' => [['Stage', 'Total', 'Rate (% of profile views)'], $this->conversion($dates), null, 1],
            'revenue' => [['Month', 'Package', 'Payments', 'Revenue (ZAR)'], $this->revenue($range), 'bar', 3],
            'churn' => [['Month', 'Started', 'Ended', 'Active at month start', 'Churn (%)'], $this->churn($from, $to), 'bar', 2],
            'failed-payments' => [['Date', 'Practitioner', 'Package', 'Amount (ZAR)', 'Attempts', 'Reason'], $this->failedPayments($range), null, 3],
            'featured' => [['Practitioner', 'Placement', 'Starts', 'Ends', 'Price (ZAR)'], $this->featured($range), null, 4],
            default => throw new \InvalidArgumentException("Unknown report [{$key}]."),
        };

        return ['title' => self::REPORTS[$key], 'columns' => $columns, 'rows' => $rows, 'chart' => $chart, 'value' => $value];
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    private function day(string $column): string
    {
        return "DATE(CONVERT_TZ({$column}, '+00:00', '+02:00'))";
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    private function month(string $column): string
    {
        return "DATE_FORMAT(CONVERT_TZ({$column}, '+00:00', '+02:00'), '%Y-%m')";
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return list<list<string|int>>
     */
    private function byDay($query): array
    {
        return array_values($query->groupBy('d')->orderBy('d')->toBase()->get()
            ->map(fn (object $row) => [(string) $row->d, (int) $row->a, (int) $row->b])->all());
    }

    /** @return list<list<string|int>> */
    private function locations(): array
    {
        $provinces = Province::pluck('name', 'id');
        $cities = City::pluck('name', 'id');

        return array_values(DB::table('practice_locations')->join('therapists', 'therapists.id', '=', 'practice_locations.therapist_id')
            ->where('therapists.is_listed', true)->whereNull('practice_locations.deleted_at')
            ->groupBy('province_id', 'city_id')->selectRaw('province_id, city_id, COUNT(DISTINCT therapist_id) total')->orderByDesc('total')->get()
            ->map(fn (object $row) => [(string) $provinces[$row->province_id], (string) $cities[$row->city_id], (int) $row->total])->all());
    }

    /**
     * @param  array{0: string, 1: string}  $dates
     * @return list<list<string|int>>
     */
    private function categories(array $dates): array
    {
        $searches = $this->searches('specialisation', $dates);

        return array_values(DB::table('categories')->leftJoin('therapist_category', 'therapist_category.category_id', '=', 'categories.id')
            ->leftJoin('therapists', fn ($join) => $join->on('therapists.id', '=', 'therapist_category.therapist_id')->where('therapists.is_listed', true))
            ->groupBy('categories.id', 'categories.name')->selectRaw('categories.name, COUNT(therapists.id) total')->get()
            ->map(fn (object $row) => [(string) $row->name, $searches[$row->name] ?? 0, (int) $row->total])
            ->sortByDesc(fn (array $row) => $row[1] * 1000 + $row[2])->take(50)->all());
    }

    /**
     * @param  array{0: string, 1: string}  $dates
     * @return list<list<string|int>>
     */
    private function medicalAid(array $dates): array
    {
        $searches = $this->searches('medical_scheme', $dates);

        return array_values(DB::table('medical_schemes')->leftJoin('therapist_medical_schemes', 'therapist_medical_schemes.medical_scheme_id', '=', 'medical_schemes.id')
            ->leftJoin('therapists', fn ($join) => $join->on('therapists.id', '=', 'therapist_medical_schemes.therapist_id')->where('therapists.is_listed', true))
            ->groupBy('medical_schemes.id', 'medical_schemes.name')->selectRaw('medical_schemes.name, COUNT(therapists.id) total')->get()
            ->map(fn (object $row) => [(string) $row->name, $searches[$row->name] ?? 0, (int) $row->total])
            ->filter(fn (array $row) => $row[1] + $row[2] > 0)
            ->sortByDesc(fn (array $row) => $row[1] * 1000 + $row[2])->all());
    }

    /**
     * @param  array{0: string, 1: string}  $dates
     * @return array<string, int>
     */
    private function searches(string $dimension, array $dates): array
    {
        return SearchDailyStat::where('dimension', $dimension)->whereBetween('date', $dates)
            ->groupBy('value')->selectRaw('value, SUM(searches) total')->pluck('total', 'value')->map(fn ($total) => (int) $total)->all();
    }

    /**
     * @param  array{0: string, 1: string}  $dates
     * @return list<list<string|int|float>>
     */
    private function conversion(array $dates): array
    {
        $totals = TherapistDailyStat::whereBetween('date', $dates)
            ->selectRaw('SUM(profile_views) views, SUM(contact_clicks) clicks, SUM(enquiries) enquiries, SUM(bookings) bookings')->toBase()->first();
        $views = (int) ($totals->views ?? 0);
        $rate = fn (int $count): float => $views === 0 ? 0.0 : round($count / $views * 100, 1);

        return [
            ['Profile views', $views, $views === 0 ? 0.0 : 100.0],
            ['Contact details opened', (int) ($totals->clicks ?? 0), $rate((int) ($totals->clicks ?? 0))],
            ['Enquiries', (int) ($totals->enquiries ?? 0), $rate((int) ($totals->enquiries ?? 0))],
            ['Bookings', (int) ($totals->bookings ?? 0), $rate((int) ($totals->bookings ?? 0))],
        ];
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<list<string|int|float>>
     */
    private function revenue(array $range): array
    {
        return array_values(SubscriptionPayment::where('subscription_payments.status', PaymentStatus::Paid)->whereBetween('paid_at', $range)
            ->join('subscription_plans', 'subscription_plans.id', '=', 'subscription_payments.subscription_plan_id')
            ->groupBy('m', 'subscription_plans.name')->orderBy('m')
            ->selectRaw("DATE_FORMAT(CONVERT_TZ(paid_at, '+00:00', '+02:00'), '%Y-%m') m, subscription_plans.name plan, COUNT(*) n, SUM(amount_cents) cents")
            ->toBase()->get()->map(fn (object $row) => [(string) $row->m, (string) $row->plan, (int) $row->n, $row->cents / 100])->all());
    }

    /** @return list<list<string|int|float>> */
    private function churn(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        $started = ['activated', 'trial_started'];
        $ended = ['cancelled', 'expired', 'account_erased'];
        $count = fn (array $events, CarbonImmutable $a, CarbonImmutable $b) => SubscriptionHistory::whereIn('event', $events)
            ->where('created_at', '>=', $a)->where('created_at', '<', $b)->distinct()->count('subscription_id');

        for ($month = $from->startOfMonth(); $month->lessThanOrEqualTo($to); $month = $month->addMonth()) {
            $next = $month->addMonth();
            $epoch = CarbonImmutable::create(2020);
            $active = max(0, $count($started, $epoch, $month) - $count($ended, $epoch, $month));
            $lost = $count($ended, $month, $next);
            $rows[] = [$month->format('Y-m'), $count($started, $month, $next), $lost, $active, $active === 0 ? 0.0 : round($lost / $active * 100, 1)];
        }

        return $rows;
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<list<string|int|float>>
     */
    private function failedPayments(array $range): array
    {
        return array_values(SubscriptionPayment::with(['therapist', 'plan'])->where('status', PaymentStatus::Failed)
            ->whereBetween('updated_at', $range)->latest('updated_at')->limit(500)->get()
            ->map(fn (SubscriptionPayment $payment) => [
                (string) $payment->updated_at?->setTimezone(config('therapista.timezone'))->format('Y-m-d H:i'),
                $payment->therapist->display_name, $payment->plan->name, $payment->amount_cents / 100, $payment->attempts, (string) $payment->failure_reason,
            ])->all());
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     * @return list<list<string|int|float>>
     */
    private function featured(array $range): array
    {
        return array_values(FeaturedListing::with('therapist')->whereBetween('starts_at', $range)->orderBy('starts_at')->get()
            ->map(fn (FeaturedListing $row) => [$row->therapist->display_name, $row->placement, $row->starts_at->format('Y-m-d'), $row->ends_at->format('Y-m-d'), $row->price_cents / 100])->all());
    }
}
