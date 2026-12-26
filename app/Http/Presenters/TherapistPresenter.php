<?php

namespace App\Http\Presenters;

use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Models\Category;
use App\Models\CategoryType;
use App\Models\PracticeLocation;
use App\Models\ServiceMode;
use App\Models\Therapist;
use App\Models\TherapistMedicalScheme;
use App\Models\TherapistService;
use App\Services\Search\SearchFilters;
use App\Services\SubscriptionEntitlementService;
use App\Support\Money;
use App\Support\RichText;
use Carbon\CarbonImmutable;

/**
 * The only route from a therapist record to a public page. Anything private
 * (hidden addresses, registration documents, contact numbers) stops here.
 */
class TherapistPresenter
{
    public function __construct(private readonly SubscriptionEntitlementService $entitlements) {}

    /** @return array<string, mixed> */
    public function card(Therapist $therapist, ?SearchFilters $filters = null): array
    {
        $locations = $therapist->locations->where('is_active', true);
        $location = $this->closestMatch($therapist, $filters) ?? $locations->first();
        $chosen = $filters?->categories->pluck('id') ?? collect();

        return [
            'id' => $therapist->id,
            'slug' => $therapist->slug,
            'name' => $therapist->display_name,
            'title' => $therapist->professional_title ?: $therapist->primaryDiscipline()?->name,
            'photo' => $therapist->photoUrl(),
            'intro' => RichText::plain($therapist->short_intro),
            'verified' => $therapist->isVerified(),
            'discipline' => $therapist->primaryDiscipline()?->name,
            'specialisations' => $therapist->categories
                ->sortByDesc(fn (Category $category) => ($chosen->contains($category->id) ? 2 : 0) + (int) $category->pivot->getAttribute('is_primary'))
                ->take(4)->pluck('name')->values()->all(),
            'more_specialisations' => max(0, $therapist->categories->count() - 4),
            'location' => $location?->areaLabel(),
            'other_locations' => max(0, $locations->count() - 1),
            'online' => $therapist->offers_online,
            'in_person' => $therapist->offers_in_person,
            'fee_from' => $therapist->min_fee_cents === null ? null : Money::format($therapist->min_fee_cents),
            'fee_varies' => $therapist->min_fee_cents !== $therapist->max_fee_cents,
            'medical_aid' => [
                'acceptance' => $therapist->medical_aid_acceptance->value,
                'schemes' => $therapist->medicalSchemes->map(fn (TherapistMedicalScheme $row) => $row->scheme->short_name)->take(3)->values()->all(),
                'more' => max(0, $therapist->medicalSchemes->count() - 3),
                'match' => $this->schemeMatch($therapist, $filters),
            ],
            'client_status' => $therapist->client_status->value,
            'can_book' => $therapist->can_book,
            'next_available' => $this->nextAvailable($therapist),
        ];
    }

    /** @return array<string, mixed> */
    public function profile(Therapist $therapist): array
    {
        $therapist->loadMissing([
            'disciplines', 'categories.types', 'languages', 'populations', 'registrations.authority', 'qualifications', 'memberships',
            'socialLinks', 'locations.city', 'locations.suburb', 'locations.province', 'medicalSchemes.scheme', 'medicalSchemes.plans',
            'services' => fn ($query) => $query->where('is_active', true), 'services.modes', 'services.locations', 'services.populations',
            'bookingSettings', 'subscription',
        ]);

        return [
            ...$this->card($therapist),
            'cover' => $this->entitlements->allows($therapist, Feature::CoverPhoto) ? $therapist->coverUrl() : null,
            'disciplines' => $therapist->disciplines->map(fn ($discipline) => $discipline->only(['name', 'plural_name', 'slug', 'group']))->values(),
            // Formatted here. The card above has room for the words only.
            'intro' => $therapist->short_intro,
            'biography' => $therapist->biography,
            'philosophy' => $therapist->philosophy,
            'approach' => $therapist->treatment_approach,
            'online_details' => $therapist->online_session_details,
            'payment_arrangements' => $therapist->payment_arrangements,
            'years_experience' => $therapist->years_experience,
            'website' => $therapist->website,
            'has_telephone' => $therapist->show_telephone && filled($therapist->telephone),
            'has_whatsapp' => $therapist->show_whatsapp && filled($therapist->whatsapp),
            'verified_on' => $therapist->isVerified() ? $therapist->verified_at?->setTimezone(config('therapista.timezone'))->format('F Y') : null,
            'qualifications' => $therapist->qualifications->map(fn ($row) => $row->only(['type', 'name', 'institution', 'year']))->values(),
            'registrations' => $therapist->registrations->map(fn ($row) => [
                'authority' => $row->authority->name,
                'abbreviation' => $row->authority->abbreviation,
                'category' => $row->category,
                // Councils publish numbers so that the public can look them up.
                'number' => $row->registration_number,
                'register_url' => $row->authority->register_url,
                'verified' => $therapist->isVerified() && $row->verified_at !== null,
            ])->values(),
            'memberships' => $therapist->memberships->map(fn ($row) => $row->only(['organisation', 'since_year']))->values(),
            'specialisation_groups' => $this->specialisationGroups($therapist),
            'services' => $therapist->services->map($this->service(...))->values(),
            'locations' => $therapist->locations->where('is_active', true)->map($this->location(...))->values(),
            'languages' => $therapist->languages->pluck('name'),
            'populations' => $therapist->populations->map(fn ($row) => $row->only(['name', 'age_range', 'kind']))->values(),
            'medical_schemes' => $therapist->medicalSchemes->map($this->scheme(...))->values(),
            'medical_aid_updated' => $therapist->medical_aid_updated_at?->setTimezone(config('therapista.timezone'))->format('j F Y'),
            'social_links' => $therapist->socialLinks->map(fn ($row) => $row->only(['platform', 'url']))->values(),
            'policies' => $therapist->can_book && $therapist->bookingSettings ? [
                'cancel_notice_hours' => $therapist->bookingSettings->cancel_notice_hours,
                'reschedule_notice_hours' => $therapist->bookingSettings->reschedule_notice_hours,
                'text' => $therapist->bookingSettings->cancellation_policy,
                'instant' => $therapist->bookingSettings->confirmsInstantly(),
            ] : null,
            'waiting_list' => (bool) $therapist->bookingSettings?->waiting_list_enabled
                && $this->entitlements->allows($therapist, Feature::WaitingList),
        ];
    }

    /** @return array<string, mixed> */
    public function service(TherapistService $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'description' => $service->description,
            'accepts_medical_aid' => $service->accepts_medical_aid,
            'accepts_new_clients' => $service->accepts_new_clients,
            'is_bookable' => $service->is_bookable,
            'populations' => $service->populations->pluck('name')->all(),
            'modes' => $service->modes->sortBy(fn (ServiceMode $mode) => $mode->mode->value === 'online' ? 0 : 1)->map(fn (ServiceMode $mode) => [
                'mode' => $mode->mode->value,
                'fee' => Money::format($mode->fee_cents),
                'fee_cents' => $mode->fee_cents,
                'duration' => $mode->duration_minutes,
                'channels' => array_map(fn ($channel) => ['value' => $channel->value, 'label' => $channel->label()], $mode->channels()),
            ])->values()->all(),
            'location_ids' => $service->locations->where('is_active', true)->pluck('id')->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function location(PracticeLocation $location): array
    {
        $visible = ! $location->hide_address;

        return [
            'id' => $location->id,
            'name' => $location->name,
            'premises' => $location->premises_type->label(),
            'area' => $location->areaLabel(),
            'city' => $location->city->name,
            'province' => $location->province->name,
            'address' => $visible ? $location->fullAddress() : null,
            'directions' => $visible ? $location->directions : null,
            'telephone' => $visible ? $location->telephone : null,
            // An approximate map for hidden addresses would still point at a home, so only the suburb is used.
            'map_query' => $visible && filled($location->street_address)
                ? "{$location->street_address}, {$location->areaLabel()}, South Africa"
                : "{$location->areaLabel()}, South Africa",
            'parking' => $location->has_parking,
            'wheelchair' => $location->wheelchair_accessible,
            'public_transport' => $location->near_public_transport,
            'accessibility_notes' => $location->accessibility_notes,
        ];
    }

    private function nextAvailable(Therapist $therapist): ?string
    {
        if (! $therapist->can_book || $therapist->next_available_at === null || $therapist->next_available_at->isPast()) {
            return null;
        }

        $local = $therapist->next_available_at->setTimezone(config('therapista.timezone'));
        $today = CarbonImmutable::now(config('therapista.timezone'));

        return match (true) {
            $local->isSameDay($today) => 'Today, '.$local->format('H:i'),
            $local->isSameDay($today->addDay()) => 'Tomorrow, '.$local->format('H:i'),
            default => $local->format('D j M, H:i'),
        };
    }

    private function closestMatch(Therapist $therapist, ?SearchFilters $filters): ?PracticeLocation
    {
        return $filters === null ? null : $therapist->locations->where('is_active', true)->first(fn (PracticeLocation $location) => match (true) {
            $filters->suburb !== null => $location->suburb_id === $filters->suburb->id,
            $filters->city !== null => $location->city_id === $filters->city->id,
            $filters->province !== null => $location->province_id === $filters->province->id,
            default => false,
        });
    }

    /** @return array{scheme: string, plans: string, note: string|null}|null How this therapist relates to the scheme searched for. */
    private function schemeMatch(Therapist $therapist, ?SearchFilters $filters): ?array
    {
        $row = $filters?->scheme === null ? null
            : $therapist->medicalSchemes->firstWhere('medical_scheme_id', $filters->scheme->id);

        return $row === null ? null : [
            'scheme' => $row->scheme->short_name,
            'plans' => $this->planSummary($row),
            'note' => RichText::plain($row->conditions) ?: ($row->direct_billing ? 'Bills the scheme directly' : ($row->client_claims ? 'You pay and claim back' : null)),
        ];
    }

    private function planSummary(TherapistMedicalScheme $row): string
    {
        return match ($row->plan_scope->value) {
            'all' => 'All plans',
            'selected' => $row->plans->pluck('name')->take(3)->join(', ').($row->plans->count() > 3 ? ' and '.($row->plans->count() - 3).' more' : ''),
            default => 'Ask which plans are accepted',
        };
    }

    /** @return array<string, mixed> */
    private function scheme(TherapistMedicalScheme $row): array
    {
        $requirements = array_keys(array_filter([
            'Referral required' => $row->referral_required,
            'GP referral required' => $row->gp_referral_required,
            'Pre-authorisation required' => $row->preauthorisation_required,
        ]));

        return [
            'name' => $row->scheme->short_name,
            'slug' => $row->scheme->slug,
            'plan_scope' => $row->plan_scope->value,
            'plans' => $row->plans->pluck('name')->all(),
            'billing' => array_keys(array_filter([
                'Bills the scheme directly' => $row->direct_billing,
                'You pay and claim back' => $row->client_claims,
                'Charges medical aid rates' => $row->scheme_rates_accepted,
            ])),
            'requirements' => $requirements,
            'covered_mode' => match ($row->covered_mode) {
                ConsultationMode::Online => 'Online consultations only',
                ConsultationMode::InPerson => 'Face-to-face consultations only',
                null => null,
            },
            'restrictions' => $row->plan_restrictions,
            'conditions' => $row->conditions,
        ];
    }

    /** @return list<array{name: string, items: list<array{name: string, slug: string, primary: bool}>}> */
    private function specialisationGroups(Therapist $therapist): array
    {
        $groups = [];

        foreach ($therapist->categories->sortByDesc('pivot.is_primary') as $category) {
            /** @var CategoryType|null $type */
            $type = $category->types->sortBy('sort_order')->first();
            $key = $type->sort_order ?? 99;
            $groups[$key]['name'] ??= $type->name ?? 'Other';
            $groups[$key]['items'][] = [
                'name' => $category->name, 'slug' => $category->slug, 'primary' => (bool) $category->pivot->getAttribute('is_primary'),
            ];
        }

        ksort($groups);

        return array_values($groups);
    }
}
