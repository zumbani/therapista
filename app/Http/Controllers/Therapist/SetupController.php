<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\BookingStatus;
use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Enums\MedicalAidAcceptance;
use App\Enums\PremisesType;
use App\Enums\TherapistStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\TherapistPresenter;
use App\Http\Requests\Therapist\LocationRequest;
use App\Http\Requests\Therapist\MedicalAidRequest;
use App\Http\Requests\Therapist\ProfileRequest;
use App\Http\Requests\Therapist\RegistrationRequest;
use App\Http\Requests\Therapist\ServiceRequest;
use App\Models\Category;
use App\Models\City;
use App\Models\ClientPopulation;
use App\Models\Discipline;
use App\Models\Language;
use App\Models\MedicalScheme;
use App\Models\PracticeLocation;
use App\Models\ProfessionalAuthority;
use App\Models\Province;
use App\Models\Suburb;
use App\Models\Therapist;
use App\Models\TherapistMedicalScheme;
use App\Models\TherapistService;
use App\Services\ImageService;
use App\Services\Search\SearchOptions;
use App\Services\SetupProgress;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use App\Services\VerificationService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The registration wizard and, afterwards, the profile editor. Every step saves
 * on its own, so a therapist can stop anywhere and come back.
 */
class SetupController extends Controller
{
    private const PAGES = [
        'classification' => 'Classification', 'registration' => 'Registration', 'qualifications' => 'Qualifications',
        'specialisations' => 'Specialisations', 'locations' => 'Locations', 'services' => 'Services',
        'medical-aid' => 'MedicalAid', 'profile' => 'Profile', 'preview' => 'Preview',
    ];

    public function __construct(
        private readonly TherapistListingService $listings,
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly VerificationService $verification,
        private readonly SetupProgress $progress,
    ) {}

    public function show(Therapist $therapist, string $step): Response
    {
        abort_unless(isset(self::PAGES[$step]), 404);

        if ($therapist->onboarding_completed_at === null && $therapist->onboarding_step !== $step) {
            $therapist->updateQuietly(['onboarding_step' => $step]);
        }

        return Inertia::render('therapist/setup/'.self::PAGES[$step], [
            'setup' => $this->progress->for($therapist),
            'isVerified' => $therapist->isVerified(),
            ...match ($step) {
                'classification' => $this->classification($therapist),
                'registration' => $this->registration($therapist),
                'qualifications' => [
                    'qualifications' => $therapist->qualifications()->orderBy('sort_order')->get(['id', 'type', 'name', 'institution', 'year']),
                    'memberships' => $therapist->memberships()->get(['id', 'organisation', 'membership_number', 'since_year']),
                    'yearsExperience' => $therapist->years_experience,
                ],
                'specialisations' => [
                    'selected' => $therapist->categories->map(fn ($category) => ['slug' => $category->slug, 'primary' => (bool) $category->pivot->getAttribute('is_primary')]),
                    'limit' => $this->entitlements->limit($therapist, Feature::Specialisations),
                    'options' => app(SearchOptions::class)->all()['categories'],
                ],
                'locations' => $this->locations($therapist),
                'services' => $this->services($therapist),
                'medical-aid' => $this->medicalAid($therapist),
                'profile' => $this->profile($therapist),
                default => $this->preview($therapist),
            },
        ]);
    }

    // Profession ----------------------------------------------------------------

    public function saveClassification(Request $request, Therapist $therapist): RedirectResponse
    {
        $data = $request->validate([
            'disciplines' => ['required', 'array', 'min:1', 'max:3'],
            'disciplines.*' => ['integer', 'distinct', Rule::exists('disciplines', 'id')->where('is_active', true)],
            'primary' => ['required', 'integer', 'in_array:disciplines.*'],
        ], ['disciplines.required' => 'Choose your professional discipline.']);

        $before = $therapist->disciplines()->pluck('disciplines.id')->sort()->values()->all();
        $therapist->disciplines()->sync(collect((array) $data['disciplines'])->mapWithKeys(fn (int|string $id) => [$id => ['is_primary' => (int) $id === (int) $data['primary']]]));
        $after = collect((array) $data['disciplines'])->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($before !== $after) {
            $this->verification->factsChanged($therapist, 'professional discipline');
        }

        return $this->saved($therapist);
    }

    // Registration --------------------------------------------------------------

    public function saveRegistration(RegistrationRequest $request, Therapist $therapist, ?int $id = null): RedirectResponse
    {
        $registration = $id === null ? $therapist->registrations()->make() : $therapist->registrations()->findOrFail($id);
        $registration->fill($request->validated());

        if ($registration->isDirty(['professional_authority_id', 'registration_number', 'category'])) {
            $registration->fill(['status' => 'pending', 'verified_at' => null])->save();
            $this->verification->factsChanged($therapist, 'professional registration');
        } else {
            $registration->save();
        }

        return $this->saved($therapist);
    }

    public function deleteRegistration(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->registrations()->findOrFail($id)->delete();
        $this->verification->factsChanged($therapist, 'professional registration');

        return $this->saved($therapist);
    }

    // Qualifications ------------------------------------------------------------

    public function saveQualification(Request $request, Therapist $therapist, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:highest,qualification,training,specialist_training'],
            'name' => ['required', 'string', 'max:200'],
            'institution' => ['nullable', 'required_unless:type,training,specialist_training', 'string', 'max:200'],
            'year' => ['nullable', 'integer', 'between:1950,'.now()->year],
        ], ['institution.required_unless' => 'Enter where you studied.']);

        $row = $id === null ? $therapist->qualifications()->make() : $therapist->qualifications()->findOrFail($id);
        $row->fill($data);
        $changed = $row->isDirty();
        $row->save();

        if ($changed) {
            $this->verification->factsChanged($therapist, 'qualifications');
        }

        return $this->saved($therapist);
    }

    public function deleteQualification(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->qualifications()->findOrFail($id)->delete();

        return $this->saved($therapist);
    }

    public function saveMembership(Request $request, Therapist $therapist, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'organisation' => ['required', 'string', 'max:200'],
            'membership_number' => ['nullable', 'string', 'max:60'],
            'since_year' => ['nullable', 'integer', 'between:1950,'.now()->year],
        ]);
        $row = $id === null ? $therapist->memberships()->make() : $therapist->memberships()->findOrFail($id);
        $row->fill($data)->save();

        return $this->saved($therapist);
    }

    public function deleteMembership(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->memberships()->findOrFail($id)->delete();

        return $this->saved($therapist);
    }

    public function saveExperience(Request $request, Therapist $therapist): RedirectResponse
    {
        $therapist->update($request->validate(['years_experience' => ['nullable', 'integer', 'between:0,70']]));

        return $this->saved($therapist);
    }

    // Specialisations -----------------------------------------------------------

    public function saveSpecialisations(Request $request, Therapist $therapist): RedirectResponse
    {
        $data = $request->validate([
            'categories' => ['present', 'array'],
            'categories.*' => ['string', 'distinct', Rule::exists('categories', 'slug')->where('is_active', true)],
            'primary' => ['array', 'max:5'],
            'primary.*' => ['string', 'in_array:categories.*'],
        ], ['primary.max' => 'Choose up to five primary specialisations.']);

        $this->entitlements->ensureWithinLimit($therapist, Feature::Specialisations, count($data['categories']));
        $ids = Category::whereIn('slug', $data['categories'])->pluck('id', 'slug');
        $therapist->categories()->sync($ids->mapWithKeys(fn (int $id, string $slug) => [$id => ['is_primary' => in_array($slug, $data['primary'] ?? [], true)]]));

        return $this->saved($therapist);
    }

    // Locations -----------------------------------------------------------------

    public function saveLocation(LocationRequest $request, Therapist $therapist, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $location = $id === null ? $therapist->locations()->make() : $therapist->locations()->findOrFail($id);
        $isActive = (bool) ($data['is_active'] ?? true);

        DB::transaction(function () use ($therapist, $location, $data, $isActive) {
            // Lock the owner, so two tabs cannot both take the last allowed place.
            Therapist::whereKey($therapist->id)->lockForUpdate()->first();
            $others = $therapist->locations()->where('is_active', true)->whereKeyNot($location->id ?? 0)->count();

            if ($isActive) {
                $this->entitlements->ensureWithinLimit($therapist, Feature::Locations, $others + 1);
            }

            $location->fill([...$data, 'is_active' => $isActive]);

            if ($location->isDirty(['suburb_id', 'city_id', 'street_address'])) {
                // Distance search uses the suburb or city centre, so a hidden address is not given away.
                $place = $location->suburb_id ? Suburb::find($location->suburb_id) : null;
                $place = $place?->latitude !== null ? $place : City::findOrFail($location->city_id);
                $location->fill(['latitude' => $place->latitude, 'longitude' => $place->longitude]);
            }

            $isPrimary = ($data['is_primary'] ?? false) || $others === 0;
            $location->is_primary = $isPrimary;
            $location->save();

            if ($isPrimary) {
                $therapist->locations()->whereKeyNot($location->id)->update(['is_primary' => false]);
            }
        });

        return $this->saved($therapist);
    }

    public function deleteLocation(Therapist $therapist, int $id): RedirectResponse
    {
        $location = $therapist->locations()->findOrFail($id);

        if ($therapist->bookings()->where('practice_location_id', $id)->where('ends_at', '>', now())->whereIn('status', BookingStatus::occupying())->exists()) {
            throw ValidationException::withMessages(['location' => 'There are upcoming appointments at this location. Move or cancel them first.']);
        }

        DB::transaction(function () use ($therapist, $location) {
            DB::table('service_locations')->where('practice_location_id', $location->id)->delete();
            $therapist->workingHours()->where('practice_location_id', $location->id)->update(['practice_location_id' => null]);
            $location->delete();

            if ($location->is_primary) {
                $therapist->locations()->where('is_active', true)->first()?->update(['is_primary' => true]);
            }
        });

        return $this->saved($therapist);
    }

    // Services ------------------------------------------------------------------

    public function saveService(ServiceRequest $request, Therapist $therapist, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $service = $id === null ? $therapist->services()->make() : $therapist->services()->findOrFail($id);
        $isActive = (bool) ($data['is_active'] ?? true);

        DB::transaction(function () use ($therapist, $service, $data, $isActive) {
            Therapist::whereKey($therapist->id)->lockForUpdate()->first();

            if ($isActive) {
                $others = $therapist->services()->where('is_active', true)->whereKeyNot($service->id ?? 0)->count();
                $this->entitlements->ensureWithinLimit($therapist, Feature::Services, $others + 1);
            }

            $service->fill([
                ...collect($data)->only(['name', 'description', 'accepts_medical_aid', 'accepts_new_clients', 'is_bookable', 'buffer_minutes', 'min_notice_hours', 'max_window_days'])->all(),
                'is_active' => $isActive,
            ])->save();
            $service->populations()->sync($data['populations'] ?? []);
            $service->locations()->sync($data['in_person']['locations'] ?? []);

            $this->saveMode($service, ConsultationMode::Online, $data['online'] ?? null);
            $this->saveMode($service, ConsultationMode::InPerson, $data['in_person'] ?? null);

            $service->availabilityRules()->delete();
            $service->availabilityRules()->createMany($data['availability'] ?? []);
        });

        return $this->saved($therapist);
    }

    /** Past bookings keep their own copy of the name and fee, so a service can go at any time. */
    public function deleteService(Therapist $therapist, int $id): RedirectResponse
    {
        $therapist->services()->findOrFail($id)->delete();

        return $this->saved($therapist);
    }

    // Medical aid ---------------------------------------------------------------

    public function saveMedicalAid(MedicalAidRequest $request, Therapist $therapist): RedirectResponse
    {
        $data = $request->validated();
        $rows = $data['acceptance'] === MedicalAidAcceptance::No->value ? [] : ($data['schemes'] ?? []);

        DB::transaction(function () use ($therapist, $data, $rows) {
            $therapist->update(['medical_aid_acceptance' => $data['acceptance'], 'medical_aid_updated_at' => now()]);
            $therapist->medicalSchemes()->whereNotIn('medical_scheme_id', array_column($rows, 'medical_scheme_id'))->delete();

            foreach ($rows as $row) {
                $scheme = $therapist->medicalSchemes()->updateOrCreate(
                    ['medical_scheme_id' => $row['medical_scheme_id']],
                    [...collect((array) $row)->except(['medical_scheme_id', 'plans'])->all(), 'confirmed_at' => now()],
                );
                $scheme->plans()->sync($row['plan_scope'] === 'selected' ? ($row['plans'] ?? []) : []);
            }
        });

        return $this->saved($therapist);
    }

    // Profile -------------------------------------------------------------------

    public function saveProfile(ProfileRequest $request, Therapist $therapist): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($therapist, $data) {
            $therapist->fill(collect($data)->except(['languages', 'populations', 'social_links'])->all());
            $vouchedFor = $therapist->isDirty(['display_name', 'professional_title']);
            $therapist->save();
            $therapist->languages()->sync($data['languages'] ?? []);
            $therapist->populations()->sync($data['populations'] ?? []);
            $therapist->socialLinks()->delete();
            $therapist->socialLinks()->createMany($data['social_links'] ?? []);

            if ($vouchedFor) {
                $this->verification->factsChanged($therapist, 'name or professional title');
            }
        });

        return $this->saved($therapist);
    }

    public function savePhoto(Request $request, Therapist $therapist, ImageService $images): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:photo,cover'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=200,min_height=200,max_width=9000,max_height=9000'],
        ]);

        if ($data['kind'] === 'cover') {
            $this->entitlements->ensure($therapist, Feature::CoverPhoto);
            $therapist->update(['cover_path' => $images->store($data['image'], 'covers', 1600, 500, $therapist->cover_path)]);
        } else {
            $therapist->update(['photo_path' => $images->store($data['image'], 'photos', 640, 640, $therapist->photo_path)]);
        }

        return $this->saved($therapist);
    }

    public function deletePhoto(Therapist $therapist, string $kind): RedirectResponse
    {
        $column = $kind === 'cover' ? 'cover_path' : 'photo_path';

        if ($therapist->{$column} !== null) {
            Storage::disk('public')->delete($therapist->{$column});
            $therapist->update([$column => null]);
        }

        return $this->saved($therapist);
    }

    public function submit(Therapist $therapist): RedirectResponse
    {
        $missing = $this->listings->missing($therapist->load('disciplines'));

        if ($missing !== []) {
            throw ValidationException::withMessages(['submit' => implode(' ', $missing)]);
        }

        if ($therapist->onboarding_completed_at === null) {
            $therapist->update(['onboarding_completed_at' => now(), 'status' => TherapistStatus::Submitted]);
        }

        $this->listings->refresh($therapist);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your profile is submitted.']);

        return $therapist->subscription?->grantsAccess() ? to_route('therapist.verification') : to_route('therapist.subscription');
    }

    // ---------------------------------------------------------------------------

    private function saved(Therapist $therapist): RedirectResponse
    {
        $this->listings->refresh($therapist->refresh());

        return back();
    }

    /** @param array<string, mixed>|null $data */
    private function saveMode(TherapistService $service, ConsultationMode $mode, ?array $data): void
    {
        if ($data === null) {
            $service->modes()->where('mode', $mode)->delete();

            return;
        }

        $service->modes()->updateOrCreate(['mode' => $mode], [
            'fee_cents' => Money::fromRand($data['fee']),
            'duration_minutes' => $data['duration_minutes'],
            'offers_video' => $data['video'] ?? false,
            'offers_telephone' => $data['telephone'] ?? false,
            'offers_other_online' => $data['other'] ?? false,
        ]);
    }

    /** @return array<string, mixed> */
    private function classification(Therapist $therapist): array
    {
        return [
            'disciplines' => Discipline::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'group', 'description', 'is_protected_title', 'requires_registration']),
            'selected' => $therapist->disciplines->pluck('id'),
            'primary' => $therapist->primaryDiscipline()?->id,
        ];
    }

    /** @return array<string, mixed> */
    private function registration(Therapist $therapist): array
    {
        return [
            'registrations' => $therapist->registrations()->with('authority')->get()->map(fn ($row) => [
                ...$row->only(['id', 'professional_authority_id', 'discipline_id', 'category', 'registration_number', 'status']),
                'expires_on' => $row->expires_on?->format('Y-m-d'), 'authority' => $row->authority->abbreviation,
            ]),
            'authorities' => ProfessionalAuthority::where('is_active', true)->orderByDesc('is_statutory')->orderBy('abbreviation')->get(['id', 'name', 'abbreviation', 'is_statutory', 'number_hint']),
            'disciplines' => $therapist->disciplines()->with('authorities')->get()->map(fn (Discipline $discipline) => [
                'id' => $discipline->id, 'name' => $discipline->name, 'requires_registration' => $discipline->requires_registration,
                'authorities' => $discipline->authorities->pluck('id'),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function locations(Therapist $therapist): array
    {
        return [
            'locations' => $therapist->locations()->with(['city', 'suburb', 'province'])->orderByDesc('is_primary')->get()->map(fn (PracticeLocation $location) => [
                ...$location->makeHidden(['therapist_id', 'practice_id', 'latitude', 'longitude', 'city', 'suburb', 'province', 'created_at', 'updated_at', 'deleted_at'])->toArray(),
                'area' => $location->areaLabel(), 'premises' => $location->premises_type->label(),
            ]),
            'limit' => $this->entitlements->limit($therapist, Feature::Locations),
            'premisesTypes' => PremisesType::options(),
            'provinces' => Province::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /** @return array<string, mixed> */
    private function services(Therapist $therapist): array
    {
        return [
            'services' => $therapist->services()->with(['modes', 'locations', 'populations', 'availabilityRules'])->orderBy('sort_order')->orderBy('id')->get()->map(function (TherapistService $service) {
                $online = $service->mode(ConsultationMode::Online);
                $inPerson = $service->mode(ConsultationMode::InPerson);

                return [
                    ...$service->only(['id', 'name', 'description', 'accepts_medical_aid', 'accepts_new_clients', 'is_bookable', 'is_active', 'buffer_minutes', 'min_notice_hours', 'max_window_days']),
                    'populations' => $service->populations->pluck('id'),
                    'online' => $online === null ? null : [
                        'fee' => $online->fee_cents / 100, 'duration_minutes' => $online->duration_minutes,
                        'video' => $online->offers_video, 'telephone' => $online->offers_telephone, 'other' => $online->offers_other_online,
                    ],
                    'in_person' => $inPerson === null ? null : [
                        'fee' => $inPerson->fee_cents / 100, 'duration_minutes' => $inPerson->duration_minutes,
                        'locations' => $service->locations->pluck('id'),
                    ],
                    'availability' => $service->availabilityRules->map(fn ($rule) => [
                        'weekday' => $rule->weekday, 'mode' => $rule->mode?->value,
                        'start_time' => substr($rule->start_time, 0, 5), 'end_time' => substr($rule->end_time, 0, 5),
                    ]),
                ];
            }),
            'limit' => $this->entitlements->limit($therapist, Feature::Services),
            'locations' => $therapist->locations()->where('is_active', true)->with(['city', 'suburb'])->get()->map(fn (PracticeLocation $location) => ['id' => $location->id, 'name' => $location->name, 'area' => $location->areaLabel()]),
            'populations' => ClientPopulation::orderBy('sort_order')->get(['id', 'name', 'kind', 'age_range']),
            'canUseBooking' => $this->entitlements->allows($therapist, Feature::OnlineBooking),
        ];
    }

    /** @return array<string, mixed> */
    private function medicalAid(Therapist $therapist): array
    {
        return [
            'acceptance' => $therapist->medical_aid_updated_at === null ? null : $therapist->medical_aid_acceptance->value,
            'updated' => $therapist->medical_aid_updated_at?->setTimezone(config('therapista.timezone'))->format('j F Y'),
            'schemes' => $therapist->medicalSchemes()->with('plans')->get()->map(fn (TherapistMedicalScheme $row) => [
                ...$row->only(['medical_scheme_id', 'direct_billing', 'client_claims', 'referral_required', 'gp_referral_required', 'preauthorisation_required', 'scheme_rates_accepted', 'plan_restrictions', 'conditions']),
                'plan_scope' => $row->plan_scope->value, 'covered_mode' => $row->covered_mode?->value, 'plans' => $row->plans->pluck('id'),
            ]),
            'directory' => MedicalScheme::where('is_active', true)->with(['aliases', 'administrator', 'plans' => fn ($query) => $query->where('is_active', true)])
                ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('short_name')->get()->map(fn (MedicalScheme $scheme) => [
                    'id' => $scheme->id, 'name' => $scheme->name, 'short_name' => $scheme->short_name, 'popular' => $scheme->is_popular,
                    'membership' => $scheme->membership_type, 'administrator' => $scheme->administrator?->name,
                    'keywords' => $scheme->aliases->pluck('alias')->implode(' '),
                    'plans' => $scheme->plans->map(fn ($plan) => ['id' => $plan->id, 'name' => $plan->name, 'series' => $plan->series]),
                ]),
        ];
    }

    /** @return array<string, mixed> */
    private function profile(Therapist $therapist): array
    {
        return [
            'profile' => [
                ...$therapist->only(['display_name', 'professional_title', 'short_intro', 'biography', 'philosophy', 'treatment_approach', 'online_session_details', 'payment_arrangements', 'gender', 'years_experience', 'website', 'telephone', 'whatsapp', 'show_telephone', 'show_whatsapp']),
                'client_status' => $therapist->client_status->value,
                'languages' => $therapist->languages()->pluck('languages.id'),
                'populations' => $therapist->populations()->pluck('client_populations.id'),
                'social_links' => $therapist->socialLinks()->get(['platform', 'url']),
            ],
            'photo' => $therapist->photoUrl(), 'cover' => $therapist->coverUrl(),
            'canUseCover' => $this->entitlements->allows($therapist, Feature::CoverPhoto),
            'languages' => Language::orderBy('sort_order')->get(['id', 'name']),
            'populations' => ClientPopulation::orderBy('sort_order')->get(['id', 'name', 'kind', 'age_range']),
            'clientStatuses' => ClientStatus::options(),
            'platforms' => ProfileRequest::PLATFORMS,
        ];
    }

    /** @return array<string, mixed> */
    private function preview(Therapist $therapist): array
    {
        return [
            'therapist' => app(TherapistPresenter::class)->profile($therapist),
            'card' => app(TherapistPresenter::class)->card($therapist),
            'missing' => array_values($this->listings->missing($therapist)),
            'isListed' => $therapist->is_listed,
            'publicUrl' => $therapist->is_listed ? $therapist->profileUrl() : null,
        ];
    }
}
