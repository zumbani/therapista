<?php

namespace App\Services\Search;

use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\PlanScope;
use App\Enums\VerificationStatus;
use App\Models\FeaturedListing;
use App\Models\Therapist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TherapistSearchService
{
    public const CARD_RELATIONS = [
        'disciplines', 'categories', 'subscription', 'locations.city', 'locations.suburb', 'locations.province',
        'medicalSchemes.scheme', 'medicalSchemes.plans',
    ];

    /** @return LengthAwarePaginator<int, Therapist> */
    public function search(SearchFilters $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->query($filters)->with(self::CARD_RELATIONS);
        $this->sort($query, $filters);

        return $query->paginate($perPage)->withQueryString();
    }

    public function count(SearchFilters $filters): int
    {
        return $this->query($filters)->count();
    }

    /** @return Builder<Therapist> */
    public function query(SearchFilters $filters): Builder
    {
        $query = Therapist::query()->select('therapists.*')->listed();

        if ($filters->name !== null) {
            foreach (array_filter(explode(' ', $filters->name)) as $word) {
                $query->where('display_name', 'like', '%'.addcslashes($word, '%_\\').'%');
            }
        }

        $this->professional($query, $filters);
        $this->location($query, $filters);
        $this->services($query, $filters);
        $this->medicalAid($query, $filters);
        $this->availability($query, $filters);

        return $query;
    }

    /**
     * Paid placements for a page. They are shown in their own labelled strip and
     * never change the order of the results below. On a search they must match it
     * like everyone else, so nobody pays to appear for a plan they do not accept.
     *
     * @return Collection<int, Therapist>
     */
    public function featured(string $placement, ?int $targetId = null, int $limit = 3, ?SearchFilters $filters = null): Collection
    {
        $ids = FeaturedListing::live($placement, $targetId)->pluck('therapist_id');

        return $this->query($filters ?? new SearchFilters)->with(self::CARD_RELATIONS)->whereKey($ids)->inRandomOrder()->limit($limit)->get();
    }

    /** @param Builder<Therapist> $query */
    private function professional(Builder $query, SearchFilters $filters): void
    {
        if ($filters->disciplines->isNotEmpty()) {
            $query->whereHas('disciplines', fn (Builder $q) => $q->whereIn('disciplines.id', $filters->disciplines->pluck('id')));
        }

        if ($filters->categories->isNotEmpty()) {
            $query->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $filters->categories->pluck('id')));
        }

        if ($filters->languages->isNotEmpty()) {
            $query->whereHas('languages', fn (Builder $q) => $q->whereIn('languages.id', $filters->languages->pluck('id')));
        }

        if ($filters->populations->isNotEmpty()) {
            $query->whereHas('populations', fn (Builder $q) => $q->whereIn('client_populations.id', $filters->populations->pluck('id')));
        }

        if ($filters->authority !== null) {
            // Only registrations we have checked count towards this filter.
            $query->whereHas('registrations', fn (Builder $q) => $q
                ->where('professional_authority_id', $filters->authority->id)
                ->where('status', VerificationStatus::Verified));
        }

        if ($filters->gender !== null) {
            $query->where('gender', $filters->gender);
        }

        if ($filters->verified) {
            $query->where('verification_status', VerificationStatus::Verified);
        }

        if ($filters->acceptingClients) {
            $query->whereIn('client_status', [ClientStatus::Accepting, ClientStatus::Limited]);
        }
    }

    /** @param Builder<Therapist> $query */
    private function location(Builder $query, SearchFilters $filters): void
    {
        if (! $filters->usesLocation()) {
            return;
        }

        $origin = $filters->origin();

        $query->whereHas('locations', function (Builder $q) use ($filters, $origin) {
            $q->where('is_active', true);

            if ($filters->radiusKm !== null && $origin !== null) {
                // The box uses plain comparisons; the exact distance then trims its corners.
                $lat = $filters->radiusKm / 111.0;
                $lng = $filters->radiusKm / (111.0 * cos(deg2rad($origin['latitude'])));
                $q->whereBetween('latitude', [$origin['latitude'] - $lat, $origin['latitude'] + $lat])
                    ->whereBetween('longitude', [$origin['longitude'] - $lng, $origin['longitude'] + $lng])
                    ->whereRaw($this->distanceSql().' <= ?', [...$this->distanceBindings($origin), $filters->radiusKm]);

                return;
            }

            match (true) {
                $filters->suburb !== null => $q->where('suburb_id', $filters->suburb->id),
                $filters->city !== null => $q->where('city_id', $filters->city->id),
                default => $q->where('province_id', $filters->province?->id),
            };
        });
    }

    /**
     * Mode and fee must hold for the same service, not merely the same therapist.
     *
     * @param  Builder<Therapist>  $query
     */
    private function services(Builder $query, SearchFilters $filters): void
    {
        $modes = match ($filters->mode) {
            'both' => ConsultationMode::cases(),
            null => [],
            default => [ConsultationMode::from($filters->mode)],
        };
        $hasFee = $filters->minFeeCents !== null || $filters->maxFeeCents !== null;

        $offer = function (?ConsultationMode $mode) use ($query, $filters): void {
            $query->whereHas('services', fn (Builder $service) => $service->where('is_active', true)
                ->whereHas('modes', fn (Builder $q) => $q
                    ->when($mode, fn (Builder $q) => $q->where('mode', $mode))
                    ->when($filters->minFeeCents !== null, fn (Builder $q) => $q->where('fee_cents', '>=', $filters->minFeeCents))
                    ->when($filters->maxFeeCents !== null, fn (Builder $q) => $q->where('fee_cents', '<=', $filters->maxFeeCents))));
        };

        foreach ($modes as $mode) {
            $query->where($mode === ConsultationMode::Online ? 'offers_online' : 'offers_in_person', true);

            if ($hasFee) {
                $offer($mode);
            }
        }

        if ($modes === [] && $hasFee) {
            $offer(null);
        }
    }

    /** @param Builder<Therapist> $query */
    private function medicalAid(Builder $query, SearchFilters $filters): void
    {
        if (! $filters->acceptsMedicalAid) {
            return;
        }

        $query->where('medical_aid_acceptance', '!=', 'no');

        if ($filters->scheme === null) {
            return;
        }

        $query->whereHas('medicalSchemes', function (Builder $q) use ($filters) {
            $q->where('medical_scheme_id', $filters->scheme->id);

            if ($filters->mode !== null && $filters->mode !== 'both') {
                $q->where(fn (Builder $q) => $q->whereNull('covered_mode')->orWhere('covered_mode', $filters->mode));
            }

            // With a plan chosen, a therapist who never confirmed plans is not a match.
            if ($filters->plan !== null) {
                $q->where(fn (Builder $q) => $q->where('plan_scope', PlanScope::All)
                    ->orWhere(fn (Builder $q) => $q->where('plan_scope', PlanScope::Selected)
                        ->whereHas('plans', fn (Builder $q) => $q->where('medical_scheme_plans.id', $filters->plan->id))));
            }
        });
    }

    /** @param Builder<Therapist> $query */
    private function availability(Builder $query, SearchFilters $filters): void
    {
        if ($filters->bookable || $filters->available !== null) {
            $query->where('can_book', true);
        }

        if ($filters->available !== null) {
            $today = now(config('therapista.timezone'));
            $until = $filters->available === 'today' ? $today->endOfDay() : $today->addDays(6)->endOfDay();
            $query->whereBetween('next_available_at', [now(), $until->utc()]);
        }
    }

    /** @param Builder<Therapist> $query */
    private function sort(Builder $query, SearchFilters $filters): void
    {
        $origin = $filters->origin();

        match ($filters->sort) {
            'fee_low' => $query->orderByRaw('min_fee_cents IS NULL')->orderBy('min_fee_cents'),
            'fee_high' => $query->orderByDesc('max_fee_cents'),
            'newest' => $query->orderByDesc('published_at'),
            'verified' => $query->orderByRaw('verification_status = ? DESC', [VerificationStatus::Verified->value]),
            'available' => $query->orderByDesc('can_book')->orderByRaw('next_available_at IS NULL')->orderBy('next_available_at'),
            'nearest' => $origin === null ? $query : $query->orderBy(
                DB::table('practice_locations')->whereColumn('therapist_id', 'therapists.id')->where('is_active', true)
                    ->whereNull('deleted_at')->whereNotNull('latitude')
                    ->selectRaw('COALESCE(MIN('.$this->distanceSql().'), 99999)', $this->distanceBindings($origin)),
            ),
            default => $this->relevance($query, $filters),
        };

        $query->orderByDesc('therapists.id');
    }

    /**
     * Relevance uses fit and completeness only. What a therapist pays is not an
     * input. Equal results rotate daily so that nobody is always last.
     *
     * @param  Builder<Therapist>  $query
     */
    private function relevance(Builder $query, SearchFilters $filters): void
    {
        if ($filters->categories->isNotEmpty()) {
            $query->orderByDesc(DB::table('therapist_category')->whereColumn('therapist_id', 'therapists.id')
                ->whereIn('category_id', $filters->categories->pluck('id'))
                ->selectRaw('SUM(CASE WHEN is_primary = 1 THEN 3 ELSE 2 END)'));
        }

        $query->orderByRaw('client_status = ? DESC', [ClientStatus::Accepting->value])
            ->orderByRaw('verification_status = ? DESC', [VerificationStatus::Verified->value])
            ->orderByRaw('FLOOR(profile_score / 20) DESC')
            ->orderByRaw('CRC32(CONCAT(therapists.id, ?))', [now()->format('Ymd')]);
    }

    /** @return literal-string */
    private function distanceSql(): string
    {
        return '(6371 * ACOS(LEAST(1, COS(RADIANS(?)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(latitude)))))';
    }

    /**
     * @param  array{latitude: float, longitude: float}  $origin
     * @return list<float>
     */
    private function distanceBindings(array $origin): array
    {
        return [$origin['latitude'], $origin['longitude'], $origin['latitude']];
    }
}
