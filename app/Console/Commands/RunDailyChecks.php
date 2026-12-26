<?php

namespace App\Console\Commands;

use App\Enums\VerificationStatus;
use App\Models\ProfessionalRegistration;
use App\Models\Therapist;
use App\Services\Articles\ArticleStats;
use App\Services\NotificationCentre;
use App\Services\PrivacyService;
use App\Services\TherapistListingService;
use App\Services\VerificationService;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('therapista:daily')]
#[Description('Expire lapsed verifications, remind about registrations, apply retention limits and refresh listings')]
class RunDailyChecks extends Command
{
    public function handle(VerificationService $verification, NotificationCentre $notifications, PrivacyService $privacy, TherapistListingService $listings, Settings $settings, ArticleStats $articles): int
    {
        Therapist::where('verification_status', VerificationStatus::Verified)->where('verification_expires_on', '<', now()->format('Y-m-d'))
            ->each(fn (Therapist $therapist) => $verification->revoke($therapist, VerificationStatus::Expired, null));

        $days = array_unique([$settings->integer('listing.registration_reminder_days'), 14, 3]);
        ProfessionalRegistration::with(['therapist.user', 'authority'])->whereIn('expires_on', array_map(fn (int $day) => now()->addDays($day)->format('Y-m-d'), $days))
            ->whereHas('therapist')->each(fn (ProfessionalRegistration $registration) => $notifications->registrationExpiring($registration));

        $removed = $privacy->applyRetention();
        $articles->prune();
        Therapist::whereNotNull('onboarding_completed_at')->each(fn (Therapist $therapist) => $listings->refresh($therapist));

        $this->line("{$removed['enquiries']} old enquiries and {$removed['messages']} booking messages removed");

        return self::SUCCESS;
    }
}
