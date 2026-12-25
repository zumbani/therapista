<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Practices exist so the future Practice package needs no schema rework.
        Schema::create('practices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('slug', 170)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('practice_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30);
            $table->timestamps();
            $table->unique(['practice_id', 'user_id']);
        });

        Schema::create('therapists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('practice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug', 180)->nullable()->unique();
            $table->string('display_name', 150);
            $table->string('professional_title', 150)->nullable();
            $table->string('short_intro', 300)->nullable();
            $table->text('biography')->nullable();
            $table->text('philosophy')->nullable();
            $table->text('treatment_approach')->nullable();
            $table->text('online_session_details')->nullable();
            $table->text('payment_arrangements')->nullable();
            $table->string('gender', 30)->nullable();
            $table->unsignedTinyInteger('years_experience')->nullable();
            $table->string('website')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->boolean('show_telephone')->default(false);
            $table->boolean('show_whatsapp')->default(false);
            $table->string('photo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('client_status', 20)->default('accepting');
            $table->string('medical_aid_acceptance', 20)->default('no');
            $table->timestamp('medical_aid_updated_at')->nullable();

            $table->string('status', 20)->default('draft')->index();
            $table->string('verification_status', 30)->default('not_submitted')->index();
            $table->timestamp('verified_at')->nullable();
            $table->date('verification_expires_on')->nullable();
            $table->string('onboarding_step', 40)->default('classification');
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();

            // Search columns, maintained only by TherapistListingService.
            $table->boolean('is_listed')->default(false);
            $table->boolean('offers_online')->default(false);
            $table->boolean('offers_in_person')->default(false);
            $table->boolean('can_book')->default(false);
            $table->unsignedInteger('min_fee_cents')->nullable();
            $table->unsignedInteger('max_fee_cents')->nullable();
            $table->unsignedTinyInteger('profile_score')->default(0);
            $table->dateTime('next_available_at')->nullable();
            $table->timestamp('listing_refreshed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_listed', 'min_fee_cents']);
            $table->index(['is_listed', 'published_at']);
            $table->index(['is_listed', 'next_available_at']);
            $table->index(['is_listed', 'offers_online', 'offers_in_person'], 'therapists_listed_modes_index');
        });

        Schema::create('therapist_disciplines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discipline_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['therapist_id', 'discipline_id']);
            $table->index(['discipline_id', 'therapist_id']);
        });

        Schema::create('professional_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discipline_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('professional_authority_id')->constrained()->restrictOnDelete();
            $table->string('category', 150)->nullable();
            $table->string('registration_number', 60);
            $table->date('expires_on')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['therapist_id', 'professional_authority_id', 'registration_number'], 'registrations_therapist_authority_number');
            $table->index(['professional_authority_id', 'registration_number'], 'registrations_authority_number');
            $table->index('expires_on');
        });

        Schema::create('professional_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->default('qualification');
            $table->string('name', 200);
            $table->string('institution', 200)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('professional_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('organisation', 200);
            $table->string('membership_number', 60)->nullable();
            $table->unsignedSmallInteger('since_year')->nullable();
            $table->timestamps();
        });

        Schema::create('therapist_languages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->unique(['therapist_id', 'language_id']);
            $table->index(['language_id', 'therapist_id']);
        });

        Schema::create('therapist_populations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_population_id')->constrained()->cascadeOnDelete();
            $table->unique(['therapist_id', 'client_population_id']);
            $table->index(['client_population_id', 'therapist_id']);
        });

        Schema::create('therapist_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['therapist_id', 'category_id']);
            $table->index(['category_id', 'therapist_id']);
        });

        Schema::create('therapist_social_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 30);
            $table->string('url');
            $table->timestamps();
            $table->unique(['therapist_id', 'platform']);
        });

        Schema::create('practice_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('practice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('premises_type', 30);
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->foreignId('suburb_id')->nullable()->constrained()->nullOnDelete();
            $table->string('street_address')->nullable();
            $table->string('building', 150)->nullable();
            $table->string('floor_suite', 100)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('hide_address')->default(false);
            $table->boolean('has_parking')->default(false);
            $table->boolean('wheelchair_accessible')->default(false);
            $table->boolean('near_public_transport')->default(false);
            $table->string('accessibility_notes', 500)->nullable();
            $table->string('directions', 1000)->nullable();
            $table->string('telephone', 30)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['city_id', 'therapist_id']);
            $table->index(['province_id', 'therapist_id']);
            $table->index(['suburb_id', 'therapist_id']);
        });

        // Services: consultation mode, fee and duration all belong to the service.
        Schema::create('therapist_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('description', 1500)->nullable();
            $table->boolean('accepts_medical_aid')->default(false);
            $table->boolean('accepts_new_clients')->default(true);
            $table->boolean('is_bookable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('buffer_minutes')->nullable();
            $table->unsignedSmallInteger('min_notice_hours')->nullable();
            $table->unsignedSmallInteger('max_window_days')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['therapist_id', 'is_active']);
        });

        Schema::create('service_modes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_service_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 20);
            $table->unsignedInteger('fee_cents');
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('offers_video')->default(false);
            $table->boolean('offers_telephone')->default(false);
            $table->boolean('offers_other_online')->default(false);
            $table->timestamps();
            $table->unique(['therapist_service_id', 'mode']);
            $table->index(['mode', 'fee_cents']);
        });

        // Which practice locations a service can be held at in person.
        Schema::create('service_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('practice_location_id')->constrained()->cascadeOnDelete();
            $table->unique(['therapist_service_id', 'practice_location_id'], 'service_locations_unique');
        });

        Schema::create('service_populations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_population_id')->constrained()->cascadeOnDelete();
            $table->unique(['therapist_service_id', 'client_population_id'], 'service_populations_unique');
        });

        // Optional narrowing of working hours for one service.
        Schema::create('service_availability_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_service_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 20)->nullable();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
            $table->index(['therapist_service_id', 'weekday']);
        });

        // Medical aid acceptance, down to the plan.
        Schema::create('therapist_medical_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medical_scheme_id')->constrained()->restrictOnDelete();
            $table->string('plan_scope', 20)->default('unconfirmed');
            $table->boolean('direct_billing')->default(false);
            $table->boolean('client_claims')->default(false);
            $table->boolean('referral_required')->default(false);
            $table->boolean('gp_referral_required')->default(false);
            $table->boolean('preauthorisation_required')->default(false);
            $table->boolean('scheme_rates_accepted')->default(false);
            $table->string('covered_mode', 20)->nullable();
            $table->string('plan_restrictions', 500)->nullable();
            $table->string('conditions', 1000)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['therapist_id', 'medical_scheme_id']);
            $table->index(['medical_scheme_id', 'plan_scope', 'therapist_id'], 'tms_scheme_scope_index');
        });

        Schema::create('therapist_medical_scheme_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_medical_scheme_id')->constrained(indexName: 'tmsp_tms_foreign')->cascadeOnDelete();
            $table->foreignId('medical_scheme_plan_id')->constrained(indexName: 'tmsp_plan_foreign')->cascadeOnDelete();
            $table->unique(['therapist_medical_scheme_id', 'medical_scheme_plan_id'], 'tmsp_unique');
        });

        Schema::create('therapist_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->date('expires_on')->nullable();
            $table->boolean('register_checked')->default(false);
            $table->boolean('qualification_checked')->default(false);
            $table->boolean('title_checked')->default(false);
            $table->text('message_to_therapist')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('therapist_verification_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_verification_id')->nullable()->constrained(indexName: 'tvd_verification_foreign')->nullOnDelete();
            $table->string('type', 40);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->string('sha256', 64);
            $table->string('scan_status', 20)->default('not_scanned');
            $table->timestamps();
        });

        Schema::create('therapist_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('profile_views')->default(0);
            $table->unsignedInteger('contact_clicks')->default(0);
            $table->unsignedInteger('enquiries')->default(0);
            $table->unsignedInteger('bookings')->default(0);
            $table->timestamps();
            $table->unique(['therapist_id', 'date']);
        });
    }

    public function down(): void
    {
        foreach ([
            'therapist_daily_stats', 'therapist_verification_documents', 'therapist_verifications',
            'therapist_medical_scheme_plans', 'therapist_medical_schemes', 'service_availability_rules',
            'service_populations', 'service_locations', 'service_modes', 'therapist_services',
            'practice_locations', 'therapist_social_links', 'therapist_category', 'therapist_populations',
            'therapist_languages', 'professional_memberships', 'professional_qualifications',
            'professional_registrations', 'therapist_disciplines', 'therapists', 'practice_members', 'practices',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
