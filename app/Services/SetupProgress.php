<?php

namespace App\Services;

use App\Models\Therapist;

/** The steps of the registration wizard and which of them are done. */
class SetupProgress
{
    /** @var array<string, string> key => label. Locations come before services, because a face-to-face service needs one. */
    public const STEPS = [
        'classification' => 'Profession',
        'registration' => 'Registration',
        'qualifications' => 'Qualifications',
        'specialisations' => 'Specialisations',
        'locations' => 'Locations',
        'services' => 'Services and fees',
        'medical-aid' => 'Medical aid',
        'profile' => 'Profile',
        'preview' => 'Preview',
        'package' => 'Package',
        'verification' => 'Verification',
    ];

    public function __construct(private readonly TherapistListingService $listings) {}

    /** @return array{steps: list<array{key: string, label: string, href: string, done: bool, missing: string|null}>, submitted: bool, percent: int} */
    public function for(Therapist $therapist): array
    {
        $missing = $this->listings->missing($therapist);
        $submitted = $therapist->onboarding_completed_at !== null;
        $done = [
            ...array_map(fn () => false, self::STEPS),
            'classification' => ! isset($missing['classification']),
            'registration' => ! isset($missing['registration']) && ! isset($missing['classification']),
            'qualifications' => ! isset($missing['qualifications']),
            'specialisations' => ! isset($missing['specialisations']),
            'locations' => $therapist->locations()->exists() || $therapist->offers_online,
            'services' => ! isset($missing['services']) && ! isset($missing['locations']),
            'medical-aid' => $therapist->medical_aid_updated_at !== null,
            'profile' => ! isset($missing['profile']),
            'preview' => $submitted,
            'package' => (bool) $therapist->subscription?->grantsAccess(),
            'verification' => $therapist->isVerified() || $therapist->verification_status->isAwaitingReview(),
        ];

        // The location message belongs to the services step, where the link is made.
        if (isset($missing['locations'])) {
            $missing['services'] ??= $missing['locations'];
            unset($missing['locations']);
        }

        return [
            'steps' => array_map(fn (string $key) => [
                'key' => $key,
                'label' => self::STEPS[$key],
                'href' => match ($key) {
                    'package' => route('therapist.subscription'),
                    'verification' => route('therapist.verification'),
                    default => route('therapist.setup', $key),
                },
                'done' => $done[$key],
                'missing' => $missing[$key] ?? null,
            ], array_keys(self::STEPS)),
            'submitted' => $submitted,
            'percent' => (int) round(count(array_filter($done)) / count($done) * 100),
        ];
    }
}
