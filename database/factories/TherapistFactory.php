<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\BillingInterval;
use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\MedicalAidAcceptance;
use App\Enums\PremisesType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\TherapistStatus;
use App\Enums\VerificationStatus;
use App\Models\Category;
use App\Models\City;
use App\Models\Discipline;
use App\Models\ProfessionalAuthority;
use App\Models\SubscriptionPlan;
use App\Models\Suburb;
use App\Models\Therapist;
use App\Models\User;
use App\Services\TherapistListingService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Needs the reference data to be seeded.
 *
 * @extends Factory<Therapist>
 */
class TherapistFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['account_type' => AccountType::Therapist])->afterCreating(fn (User $user) => $user->assignRole(Role::Therapist->value)),
            'display_name' => fake()->firstName().' '.fake()->lastName(),
            'client_status' => ClientStatus::Accepting,
            'medical_aid_acceptance' => MedicalAidAcceptance::No,
            'status' => TherapistStatus::Draft,
            'verification_status' => VerificationStatus::NotSubmitted,
        ];
    }

    /** A finished profile that has not been paid for or verified. */
    public function complete(string $discipline = 'counselling-psychologists', string $city = 'johannesburg', ?string $suburb = null): static
    {
        return $this->state([
            'short_intro' => 'A short introduction to my practice.', 'biography' => 'A longer biography about how I work with clients.',
            'onboarding_completed_at' => now(), 'status' => TherapistStatus::Submitted, 'medical_aid_updated_at' => now(),
        ])->afterCreating(function (Therapist $therapist) use ($discipline, $city, $suburb) {
            $profession = Discipline::where('slug', $discipline)->firstOrFail();
            $therapist->disciplines()->attach($profession, ['is_primary' => true]);
            $authority = $profession->authorities()->first() ?? ProfessionalAuthority::where('abbreviation', 'ASCHP')->firstOrFail();
            $therapist->registrations()->create(['professional_authority_id' => $authority->id, 'discipline_id' => $profession->id, 'registration_number' => sprintf('DEMO %07d', $therapist->id), 'expires_on' => now()->addYear()]);
            $therapist->qualifications()->create(['type' => 'highest', 'name' => 'Master of Arts', 'institution' => 'Example University', 'year' => 2012]);
            $therapist->categories()->attach(Category::where('slug', 'anxiety-panic')->firstOrFail(), ['is_primary' => true]);

            $place = City::where('slug', $city)->firstOrFail();
            $area = $suburb === null ? null : Suburb::where('slug', $suburb)->firstOrFail();
            $location = $therapist->locations()->create([
                'name' => 'Main rooms', 'premises_type' => PremisesType::PrivatePractice, 'province_id' => $place->province_id, 'city_id' => $place->id, 'suburb_id' => $area?->id,
                'street_address' => '1 Example Street', 'latitude' => $area->latitude ?? $place->latitude, 'longitude' => $area->longitude ?? $place->longitude, 'is_primary' => true,
            ]);

            $service = $therapist->services()->create(['name' => 'Individual therapy', 'accepts_medical_aid' => true]);
            $service->locations()->attach($location);
            $service->modes()->create(['mode' => ConsultationMode::Online, 'fee_cents' => 75000, 'duration_minutes' => 60, 'offers_video' => true]);
            $service->modes()->create(['mode' => ConsultationMode::InPerson, 'fee_cents' => 85000, 'duration_minutes' => 60]);
        });
    }

    /** Live in the directory: paid, verified and, on Premium, bookable on weekdays from 09:00 to 17:00. */
    public function listed(string $plan = 'premium', string $discipline = 'counselling-psychologists', string $city = 'johannesburg', ?string $suburb = null): static
    {
        return $this->complete($discipline, $city, $suburb)->state([
            'verification_status' => VerificationStatus::Verified, 'verified_at' => now(), 'verification_expires_on' => now()->addYear(),
        ])->afterCreating(function (Therapist $therapist) use ($plan) {
            $therapist->registrations()->update(['status' => 'verified', 'verified_at' => now()]);
            $therapist->subscription()->create([
                'subscription_plan_id' => SubscriptionPlan::where('key', $plan)->firstOrFail()->id, 'billing_interval' => BillingInterval::Month, 'status' => SubscriptionStatus::Active,
                'started_at' => now()->subMonth(), 'current_period_start' => now()->subDay(), 'current_period_end' => now()->addMonth(),
            ]);

            if ($plan === 'premium') {
                $therapist->bookingSettings()->create(['confirmation_mode' => 'instant']);
                $therapist->workingHours()->createMany(array_map(fn (int $day) => ['weekday' => $day, 'start_time' => '09:00', 'end_time' => '17:00'], range(1, 5)));
            }

            app(TherapistListingService::class)->refresh($therapist);
        });
    }
}
