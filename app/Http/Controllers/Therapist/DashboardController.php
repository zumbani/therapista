<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\BookingStatus;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Services\AnalyticsService;
use App\Services\SetupProgress;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly AnalyticsService $analytics,
    ) {}

    public function index(Therapist $therapist, TherapistListingService $listings, SetupProgress $progress, BookingPresenter $bookings): Response
    {
        $canBook = $this->entitlements->allows($therapist, Feature::OnlineBooking);
        $subscription = $therapist->subscription;

        return Inertia::render('therapist/Dashboard', [
            'name' => $therapist->display_name,
            'isListed' => $therapist->is_listed,
            'publicUrl' => $therapist->is_listed ? $therapist->profileUrl() : null,
            'blockers' => $therapist->is_listed ? [] : $listings->blockers($therapist->load('disciplines')),
            'setup' => $progress->for($therapist),
            'resumeStep' => $therapist->onboarding_step,
            'verification' => ['status' => $therapist->verification_status->value, 'label' => $therapist->verification_status->label()],
            'subscription' => $subscription === null ? null : [
                'plan' => $subscription->plan->name, 'status' => $subscription->status->value, 'status_label' => $subscription->status->label(),
            ],
            'counts' => [
                'enquiries' => $therapist->enquiries()->where('is_spam', false)->where('created_at', '>=', now()->subDays(30))->count(),
                'unread' => $therapist->enquiries()->where('is_spam', false)->where('created_at', '>=', now()->subDays(30))->where('therapist_unread', true)->count(),
                'upcoming' => $canBook ? $therapist->bookings()->whereIn('status', BookingStatus::occupying())->where('ends_at', '>', now())->count() : null,
                'confirmed' => $canBook ? $therapist->bookings()->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Rescheduled])->where('ends_at', '>', now())->count() : null,
            ],
            'stats' => $this->entitlements->allows($therapist, Feature::BasicAnalytics) ? $this->analytics->forTherapist($therapist, 30) : null,
            'months' => $this->entitlements->allows($therapist, Feature::BasicAnalytics) ? $this->analytics->months($therapist) : null,
            'enquiries' => $therapist->enquiries()->where('is_spam', false)->forInbox()->limit(5)->get()->map(fn (Enquiry $enquiry) => [
                'is_unread' => $enquiry->therapist_unread, 'uuid' => $enquiry->uuid, 'name' => $enquiry->name, 'status' => $enquiry->status->value, 'status_label' => $enquiry->status->label(),
                'ago' => $enquiry->last_message_at?->diffForHumans(),
            ]),
            'upcoming' => $canBook ? $therapist->bookings()->with('location.city', 'location.suburb')->whereIn('status', BookingStatus::occupying())->where('ends_at', '>', now())
                ->orderBy('starts_at')->limit(5)->get()->map(fn ($booking) => $bookings->forTherapist($booking)) : null,
        ]);
    }

    public function analytics(Therapist $therapist): Response
    {
        $isAdvanced = $this->entitlements->allows($therapist, Feature::AdvancedAnalytics);
        $days = $isAdvanced && in_array(request()->integer('days'), [7, 90, 365], true) ? request()->integer('days') : 30;

        return Inertia::render('therapist/Analytics', [
            'isAvailable' => $this->entitlements->allows($therapist, Feature::BasicAnalytics),
            'isAdvanced' => $isAdvanced,
            'days' => $days,
            'stats' => $this->analytics->forTherapist($therapist, $days),
            'bookings' => $isAdvanced ? $therapist->bookings()->where('created_at', '>=', now()->subDays($days))->selectRaw('service_name, mode, COUNT(*) total')->groupBy('service_name', 'mode')->orderByDesc('total')->limit(12)->toBase()->get()
                ->map(fn (object $row) => ['service' => $row->service_name, 'mode' => $row->mode === 'online' ? 'Online' : 'Face-to-face', 'total' => (int) $row->total]) : null,
        ]);
    }
}
