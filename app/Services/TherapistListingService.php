<?php

namespace App\Services;

use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Enums\SubscriptionStatus;
use App\Enums\TherapistStatus;
use App\Models\Therapist;
use App\Models\TherapistService;
use App\Services\Booking\AvailabilityService;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * Decides whether a therapist is publicly listed, and keeps the search columns
 * on the therapists table in step. Nothing else writes those columns.
 */
class TherapistListingService
{
    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly AvailabilityService $availability,
        private readonly Settings $settings,
    ) {}

    public function refresh(Therapist $therapist): void
    {
        $therapist->load(['subscription.plan', 'entitlementOverrides.feature', 'bookingSettings', 'disciplines', 'user']);
        $services = $therapist->services()->where('is_active', true)->with(['modes', 'locations'])->get();
        $modes = $services->flatMap->modes;

        $listed = $this->blockers($therapist) === [];
        $canBook = $listed && $this->canTakeBookings($therapist)
            && $services->contains(fn (TherapistService $service) => $service->is_bookable && $service->modes->isNotEmpty());

        $therapist->forceFill([
            'slug' => $therapist->slug ?? ($therapist->onboarding_completed_at ? $this->makeSlug($therapist) : null),
            'is_listed' => $listed,
            'published_at' => $listed ? ($therapist->published_at ?? now()) : $therapist->published_at,
            'offers_online' => $modes->contains('mode', ConsultationMode::Online),
            'offers_in_person' => $modes->contains('mode', ConsultationMode::InPerson),
            'min_fee_cents' => $modes->min('fee_cents'),
            'max_fee_cents' => $modes->max('fee_cents'),
            'can_book' => $canBook,
            'next_available_at' => $canBook ? $this->availability->nextAvailable($therapist, $services) : null,
            'profile_score' => $this->score($therapist),
            'listing_refreshed_at' => now(),
        ])->saveQuietly();
    }

    public function canTakeBookings(Therapist $therapist): bool
    {
        return $therapist->isVerified()
            && $this->entitlements->allows($therapist, Feature::OnlineBooking)
            && $therapist->bookingSettings !== null;
    }

    /**
     * Why the profile is not public. Empty when it is.
     *
     * @return list<string>
     */
    public function blockers(Therapist $therapist): array
    {
        $blockers = [];

        if ($therapist->status === TherapistStatus::Suspended || $therapist->user->isSuspended()) {
            return ['Your account is suspended. Please contact support.'];
        }

        if ($therapist->user->email_verified_at === null) {
            $blockers[] = 'Confirm your email address.';
        }

        if ($therapist->onboarding_completed_at === null) {
            $blockers[] = 'Complete and submit your profile.';
        } else {
            array_push($blockers, ...array_values($this->missing($therapist)));
        }

        if (! $this->entitlements->allows($therapist, Feature::Listing)) {
            $blockers[] = $therapist->subscription?->status === SubscriptionStatus::Pending
                ? 'Complete your subscription payment.' : 'Choose a package.';
        }

        if (! $therapist->isVerified()) {
            $limitedAllowed = $this->settings->get('listing.unverified') === 'limited';

            if (! $limitedAllowed || ! $therapist->verification_status->isAwaitingReview()) {
                $blockers[] = match (true) {
                    $therapist->verification_status->isAwaitingReview() => 'Wait for our team to verify your registration.',
                    default => 'Submit your documents for verification.',
                };
            }
        }

        return $blockers;
    }

    /**
     * What is still missing before the profile can be submitted.
     *
     * @return array<string, string> step => message
     */
    public function missing(Therapist $therapist): array
    {
        $needsRegistration = $therapist->disciplines->contains('requires_registration', true);

        return array_filter([
            'classification' => $therapist->disciplines->isEmpty() ? 'Choose your professional discipline.' : null,
            'registration' => $needsRegistration && ! $therapist->registrations()->exists() ? 'Add your professional registration.' : null,
            'qualifications' => ! $therapist->qualifications()->exists() ? 'Add at least one qualification.' : null,
            'specialisations' => ! $therapist->categories()->exists() ? 'Choose at least one specialisation.' : null,
            'services' => ! $therapist->services()->where('is_active', true)->whereHas('modes')->exists() ? 'Add a service with a fee and a consultation mode.' : null,
            'locations' => $this->hasInPersonServiceWithoutLocation($therapist) ? 'Link a practice location to every face-to-face service.' : null,
            'profile' => blank($therapist->short_intro) || blank($therapist->biography) ? 'Write your introduction and biography.' : null,
        ]);
    }

    private function hasInPersonServiceWithoutLocation(Therapist $therapist): bool
    {
        return $therapist->services()->where('is_active', true)
            ->whereHas('modes', fn ($query) => $query->where('mode', ConsultationMode::InPerson))
            ->whereDoesntHave('locations')
            ->exists();
    }

    private function makeSlug(Therapist $therapist): string
    {
        $city = $therapist->locations()->with('city')->first()?->city->name;
        $base = Str::slug(trim("{$therapist->display_name} {$city}")) ?: 'therapist';
        $slug = $base;

        for ($n = 2; Therapist::withTrashed()->where('slug', $slug)->whereKeyNot($therapist->id)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** How complete the profile is, used only to order equal search results. */
    private function score(Therapist $therapist): int
    {
        return collect([
            20 => filled($therapist->photo_path),
            15 => filled($therapist->biography),
            10 => filled($therapist->treatment_approach),
            9 => $therapist->languages()->exists(),
            8 => $therapist->populations()->exists(),
            7 => $therapist->categories()->wherePivot('is_primary', true)->exists(),
        ])->filter()->keys()->sum();
    }
}
