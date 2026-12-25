<?php

namespace App\Services;

use App\Enums\VerificationStatus;
use App\Models\ProfessionalRegistration;
use App\Models\Therapist;
use App\Models\TherapistVerification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationService
{
    public function __construct(
        private readonly TherapistListingService $listings,
        private readonly NotificationCentre $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /** @return list<string> What must still be supplied before submitting. */
    public function missing(Therapist $therapist): array
    {
        $required = $therapist->disciplines()->where('requires_registration', true)->with('authorities')->get();
        $held = $therapist->registrations()->pluck('professional_authority_id');
        $missing = [];

        foreach ($required as $discipline) {
            $accepted = $discipline->authorities->filter(fn ($authority) => (bool) $authority->pivot->getAttribute('is_required'));

            if ($accepted->isNotEmpty() && $accepted->pluck('id')->intersect($held)->isEmpty()) {
                $missing[] = "{$discipline->name} requires registration with ".$accepted->pluck('abbreviation')->join(', ', ' or ').'.';
            }
        }

        $types = $therapist->documents()->pluck('type');

        if ($held->isNotEmpty() && ! $types->contains('registration_certificate')) {
            $missing[] = 'Upload your registration certificate.';
        }

        if (! $types->contains('qualification_certificate')) {
            $missing[] = 'Upload at least one qualification certificate.';
        }

        return $missing;
    }

    public function submit(Therapist $therapist): TherapistVerification
    {
        $missing = $this->missing($therapist);

        if ($missing !== []) {
            throw ValidationException::withMessages(['verification' => implode(' ', $missing)]);
        }

        if ($therapist->verifications()->whereIn('status', [VerificationStatus::Pending, VerificationStatus::UnderReview])->exists()) {
            throw ValidationException::withMessages(['verification' => 'Your submission is already with our team.']);
        }

        if ($therapist->verification_status === VerificationStatus::Suspended) {
            throw ValidationException::withMessages(['verification' => 'Your verification is suspended. Please contact support.']);
        }

        $verification = DB::transaction(function () use ($therapist) {
            $verification = $therapist->verifications()->create(['status' => VerificationStatus::Pending, 'submitted_at' => now()]);
            $therapist->documents()->whereNull('therapist_verification_id')->update(['therapist_verification_id' => $verification->id]);

            // A renewal keeps the current badge until the team has decided.
            if (! $therapist->isVerified()) {
                $therapist->update(['verification_status' => VerificationStatus::Pending]);
            }

            return $verification;
        });

        $this->listings->refresh($therapist);
        $this->audit->record('verification.submitted', $verification);

        return $verification;
    }

    public function startReview(TherapistVerification $verification, User $reviewer): void
    {
        if ($verification->status !== VerificationStatus::Pending) {
            return;
        }

        $verification->update(['status' => VerificationStatus::UnderReview, 'reviewer_id' => $reviewer->id]);

        if (! $verification->therapist->isVerified()) {
            $verification->therapist->update(['verification_status' => VerificationStatus::UnderReview]);
        }

        $this->audit->record('verification.review_started', $verification);
    }

    /**
     * @param  array{register_checked: bool, qualification_checked: bool, title_checked: bool, expires_on?: string|null, message_to_therapist?: string|null, internal_notes?: string|null}  $data
     */
    public function decide(TherapistVerification $verification, VerificationStatus $decision, array $data, User $reviewer): void
    {
        $therapist = $verification->therapist;

        if ($decision === VerificationStatus::Verified && ! ($data['register_checked'] && $data['qualification_checked'] && $data['title_checked'])) {
            throw ValidationException::withMessages(['decision' => 'The badge can only be given once all three checks are done.']);
        }

        $expiry = $this->expiry($therapist, $data['expires_on'] ?? null);

        DB::transaction(function () use ($verification, $therapist, $decision, $data, $reviewer, $expiry) {
            $verified = $decision === VerificationStatus::Verified;

            $verification->update([
                'status' => $decision,
                'reviewer_id' => $reviewer->id,
                'decided_at' => now(),
                'expires_on' => $verified ? $expiry : null,
                'register_checked' => $data['register_checked'],
                'qualification_checked' => $data['qualification_checked'],
                'title_checked' => $data['title_checked'],
                'message_to_therapist' => $data['message_to_therapist'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ]);
            $therapist->update([
                'verification_status' => $decision,
                'verified_at' => $verified ? now() : null,
                'verification_expires_on' => $verified ? $expiry : null,
            ]);
            $therapist->registrations()->update([
                'status' => $decision->value, 'verified_at' => $verified ? now() : null,
            ]);
        });

        $this->listings->refresh($therapist);
        $this->notifications->verificationDecided($therapist, $decision, $data['message_to_therapist'] ?? null);
        $this->audit->record('verification.'.$decision->value, $verification, "Decision for {$therapist->display_name}");
    }

    /** Take a badge away outside of a review, for a lapsed or withdrawn registration. */
    public function revoke(Therapist $therapist, VerificationStatus $status, ?string $reason): void
    {
        $therapist->update(['verification_status' => $status, 'verified_at' => null, 'verification_expires_on' => null]);
        $therapist->registrations()->update(['status' => $status->value, 'verified_at' => null]);
        $this->listings->refresh($therapist);
        $this->notifications->verificationDecided($therapist, $status, $reason);
        $this->audit->record('verification.revoked', $therapist, $reason);
    }

    /**
     * A verified badge vouches for specific facts. When the therapist changes
     * one of them, the badge comes off until it has been checked again.
     */
    public function factsChanged(Therapist $therapist, string $what): void
    {
        if ($therapist->verification_status !== VerificationStatus::Verified) {
            return;
        }

        DB::transaction(function () use ($therapist) {
            $verification = $therapist->verifications()
                ->whereIn('status', [VerificationStatus::Pending, VerificationStatus::UnderReview])->first()
                ?? $therapist->verifications()->create(['status' => VerificationStatus::Pending, 'submitted_at' => now()]);
            $therapist->documents()->whereNull('therapist_verification_id')->update(['therapist_verification_id' => $verification->id]);
            $therapist->update(['verification_status' => VerificationStatus::Pending, 'verified_at' => null, 'verification_expires_on' => null]);
        });

        $this->listings->refresh($therapist);
        $this->audit->record('verification.facts_changed', $therapist, "Changed: {$what}");
    }

    private function expiry(Therapist $therapist, ?string $chosen): CarbonImmutable
    {
        $soonest = $therapist->registrations()->whereNotNull('expires_on')->where('expires_on', '>', now())->get()
            ->map(fn (ProfessionalRegistration $registration) => $registration->expires_on)->filter()->min();

        return $chosen !== null ? CarbonImmutable::parse($chosen) : ($soonest ?? CarbonImmutable::now()->addYear());
    }
}
