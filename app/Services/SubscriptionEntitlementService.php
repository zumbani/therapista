<?php

namespace App\Services;

use App\Enums\Feature;
use App\Enums\TherapistStatus;
use App\Exceptions\EntitlementException;
use App\Models\EntitlementOverride;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use Illuminate\Support\Facades\Cache;

/**
 * The only place that decides what a therapist's subscription allows.
 *
 * Plans, features and limits are rows that administrators edit, so callers ask
 * about a Feature and never about a plan name.
 */
class SubscriptionEntitlementService
{
    private const CACHE_KEY = 'plan-entitlements';

    public function allows(Therapist $therapist, Feature $feature): bool
    {
        if ($therapist->status === TherapistStatus::Suspended) {
            return false;
        }

        $override = $this->override($therapist, $feature);

        if ($override !== null) {
            return $override->is_enabled;
        }

        $subscription = $therapist->subscription;

        return $subscription !== null
            && $subscription->grantsAccess()
            && $this->planAllows($subscription->subscription_plan_id, $feature);
    }

    /**
     * How many of something the therapist may have. Null means no limit.
     *
     * Someone still filling in their profile has no plan yet, so they get the
     * widest public limits. fits() then checks them against the plan they pick.
     */
    public function limit(Therapist $therapist, Feature $feature): ?int
    {
        $override = $this->override($therapist, $feature);

        if ($override !== null) {
            return $override->is_enabled ? $override->limit_value : 0;
        }

        $planId = $therapist->subscription?->subscription_plan_id ?? $this->widestPublicPlan()?->id;

        return $planId === null ? 0 : $this->planLimit($planId, $feature);
    }

    public function ensure(Therapist $therapist, Feature $feature): void
    {
        if (! $this->allows($therapist, $feature)) {
            throw new EntitlementException('Your current package does not include this feature.');
        }
    }

    public function ensureWithinLimit(Therapist $therapist, Feature $feature, int $total): void
    {
        $limit = $this->limit($therapist, $feature);

        if ($limit !== null && $total > $limit) {
            throw new EntitlementException(sprintf(
                'Your package allows up to %d %s. Remove one or upgrade to add more.',
                $limit,
                $this->noun($feature),
            ));
        }
    }

    /**
     * What the therapist would have to remove before moving to a plan.
     *
     * @return list<string>
     */
    public function excessFor(Therapist $therapist, SubscriptionPlan $plan): array
    {
        $usage = [
            [Feature::Specialisations, $therapist->categories()->count()],
            [Feature::Services, $therapist->services()->where('is_active', true)->count()],
            [Feature::Locations, $therapist->locations()->where('is_active', true)->count()],
        ];

        $excess = [];

        foreach ($usage as [$feature, $used]) {
            $limit = $this->planLimit($plan->id, $feature);

            if ($limit !== null && $used > $limit) {
                $excess[] = "{$plan->name} allows {$limit} {$this->noun($feature)}; you have {$used}.";
            }
        }

        return $excess;
    }

    /** @return array<string, bool|int|null> */
    public function summary(Therapist $therapist): array
    {
        $summary = [];

        foreach (Feature::cases() as $feature) {
            $summary[$feature->value] = str_starts_with($feature->value, 'max_')
                ? $this->limit($therapist, $feature)
                : $this->allows($therapist, $feature);
        }

        return $summary;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function planAllows(int $planId, Feature $feature): bool
    {
        return $this->matrix()[$planId][$feature->value]['enabled'] ?? false;
    }

    private function planLimit(int $planId, Feature $feature): ?int
    {
        $entry = $this->matrix()[$planId][$feature->value] ?? null;

        return $entry !== null && $entry['enabled'] ? $entry['limit'] : 0;
    }

    private function override(Therapist $therapist, Feature $feature): ?EntitlementOverride
    {
        return $therapist->entitlementOverrides->loadMissing('feature')->first(
            fn (EntitlementOverride $override) => $override->feature->key === $feature->value
                && ($override->expires_at === null || $override->expires_at->isFuture()),
        );
    }

    private function widestPublicPlan(): ?SubscriptionPlan
    {
        return SubscriptionPlan::where('is_active', true)->where('is_public', true)->orderByDesc('rank')->first();
    }

    private function noun(Feature $feature): string
    {
        return match ($feature) {
            Feature::Specialisations => 'specialisations',
            Feature::Services => 'active services',
            Feature::Locations => 'practice locations',
            default => 'items',
        };
    }

    /** @return array<int, array<string, array{enabled: bool, limit: int|null}>> */
    private function matrix(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function () {
            $matrix = [];

            foreach (SubscriptionPlan::with('features')->get() as $plan) {
                foreach ($plan->features as $feature) {
                    $matrix[$plan->id][$feature->key] = [
                        'enabled' => (bool) $feature->pivot->getAttribute('is_enabled'),
                        'limit' => $feature->pivot->getAttribute('limit_value') === null
                            ? null : (int) $feature->pivot->getAttribute('limit_value'),
                    ];
                }
            }

            return $matrix;
        });
    }
}
