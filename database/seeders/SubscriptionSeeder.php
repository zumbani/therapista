<?php

namespace Database\Seeders;

use App\Enums\Feature;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Database\Seeder;

/** Launch packages. Administrators change them afterwards, so existing rows are left alone. */
class SubscriptionSeeder extends Seeder
{
    public function run(): void
    {
        $basic = SubscriptionPlan::firstOrCreate(['key' => 'basic'], [
            'name' => 'Basic', 'tagline' => 'A professional profile that clients can find and contact.',
            'monthly_cents' => 9900, 'annual_cents' => 99000, 'rank' => 10,
        ]);
        $premium = SubscriptionPlan::firstOrCreate(['key' => 'premium'], [
            'name' => 'Premium', 'tagline' => 'Everything in Basic, plus a calendar that clients book themselves.',
            'monthly_cents' => 19900, 'annual_cents' => 199000, 'rank' => 20,
        ]);
        // Reserved for the group practice release. Not public, so nobody can choose it.
        SubscriptionPlan::firstOrCreate(['key' => 'practice'], [
            'name' => 'Practice', 'tagline' => 'Several practitioners under one practice.',
            'monthly_cents' => 0, 'annual_cents' => 0, 'rank' => 30, 'is_public' => false, 'is_active' => false,
        ]);

        // feature, name, description, basic, premium (true/false or a limit)
        $features = [
            [Feature::Listing, 'Public profile and directory listing', 'Your own search-friendly profile page, found through search, location, specialisation and medical aid.', true, true],
            [Feature::Enquiries, 'Client enquiries', 'Clients contact you through a form. You get an email and a record in your dashboard.', true, true],
            [Feature::BasicAnalytics, 'Profile views and enquiry totals', null, true, true],
            [Feature::Specialisations, 'Specialisations', null, 10, 25],
            [Feature::Services, 'Consultation services', 'Each with its own fees, length and consultation modes.', 3, 20],
            [Feature::Locations, 'Practice locations', null, 1, 5],
            [Feature::Articles, 'Submit educational articles', null, true, true],
            [Feature::OnlineBooking, 'Online appointment booking', 'Clients book online and face-to-face appointments themselves.', false, true],
            [Feature::Calendar, 'Calendar and working hours', 'Hours, breaks, buffers, notice periods and blocked time.', false, true],
            [Feature::InstantBooking, 'Instant confirmation', 'Confirm bookings automatically, or approve each one.', false, true],
            [Feature::Reminders, 'Appointment reminders', 'Sent 24 hours and 2 hours before.', false, true],
            [Feature::GoogleCalendar, 'Google Calendar sync', null, false, true],
            [Feature::WaitingList, 'Waiting list', null, false, true],
            [Feature::AdvancedAnalytics, 'Booking and conversion analytics', null, false, true],
            [Feature::CoverPhoto, 'Cover photograph on your profile', null, false, true],
        ];

        foreach ($features as $order => [$feature, $name, $description, $basicValue, $premiumValue]) {
            $row = SubscriptionFeature::firstOrCreate(['key' => $feature->value], [
                'name' => $name, 'description' => $description, 'sort_order' => ($order + 1) * 10,
                'type' => is_int($basicValue) ? 'limit' : 'flag',
            ]);

            foreach ([[$basic, $basicValue], [$premium, $premiumValue]] as [$plan, $value]) {
                if (! $plan->features()->whereKey($row->id)->exists()) {
                    $plan->features()->attach($row->id, [
                        'is_enabled' => $value !== false, 'limit_value' => is_int($value) ? $value : null,
                    ]);
                }
            }
        }

        app(SubscriptionEntitlementService::class)->flush();
    }
}
