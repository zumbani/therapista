<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('therapist_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('practice_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 190)->index();
            $table->string('phone', 30)->nullable();
            $table->string('preferred_mode', 20)->nullable();
            $table->string('contact_method', 20);
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->boolean('is_spam')->default(false);
            $table->string('fingerprint', 64)->index();
            $table->timestamp('consented_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['therapist_id', 'is_spam', 'status', 'created_at']);
        });

        Schema::create('enquiry_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('enquiry_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('therapist_booking_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('confirmation_mode', 20)->default('approval');
            $table->unsignedSmallInteger('slot_interval_minutes')->default(30);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->unsignedSmallInteger('min_notice_hours')->default(24);
            $table->unsignedSmallInteger('max_window_days')->default(60);
            $table->unsignedSmallInteger('cancel_notice_hours')->default(24);
            $table->unsignedSmallInteger('reschedule_notice_hours')->default(24);
            $table->string('cancellation_policy', 1500)->nullable();
            $table->string('online_instructions', 1500)->nullable();
            $table->boolean('closed_on_public_holidays')->default(true);
            $table->boolean('waiting_list_enabled')->default(false);
            $table->timestamps();
        });

        // Several rows per weekday; the gaps between them are breaks and lunch.
        Schema::create('therapist_working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('mode', 20)->nullable();
            $table->foreignId('practice_location_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->index(['therapist_id', 'weekday']);
        });

        // A date that differs from the weekly pattern: closed, or special hours.
        Schema::create('therapist_availability_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_closed')->default(true);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('reason', 150)->nullable();
            $table->timestamps();
            $table->index(['therapist_id', 'date']);
        });

        Schema::create('calendar_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('account_email')->nullable();
            $table->string('calendar_id')->default('primary');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status', 20)->default('connected');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['therapist_id', 'provider']);
        });

        Schema::create('therapist_calendar_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('calendar_integration_id')->nullable()->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('source', 20)->default('manual');
            $table->string('reason', 150)->nullable();
            $table->timestamps();
            $table->index(['therapist_id', 'starts_at', 'ends_at']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('therapist_id')->constrained()->restrictOnDelete();
            $table->foreignId('therapist_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('practice_location_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 20);
            $table->string('online_channel', 20)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // starts_at/ends_at plus buffers: the span nobody else may take.
            $table->dateTime('blocked_from');
            $table->dateTime('blocked_until');
            $table->string('timezone', 40)->default('Africa/Johannesburg');
            $table->string('status', 30);
            $table->string('service_name', 150);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedInteger('fee_cents');
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 190)->index();
            $table->string('phone', 30);
            $table->text('message')->nullable();
            $table->unsignedSmallInteger('cancel_notice_hours');
            $table->unsignedSmallInteger('reschedule_notice_hours');
            $table->timestamp('terms_accepted_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->string('external_event_id')->nullable();
            $table->timestamps();
            $table->index(['therapist_id', 'status', 'blocked_from', 'blocked_until'], 'bookings_overlap_index');
            $table->index(['status', 'starts_at']);
            $table->index(['user_id', 'starts_at']);
        });

        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('booking_reschedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('requested_by', 20);
            $table->dateTime('previous_starts_at');
            $table->dateTime('proposed_starts_at');
            $table->string('previous_status', 30);
            $table->string('status', 20)->default('pending');
            $table->string('reason', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        // The unique key is what stops a reminder going out twice.
        Schema::create('booking_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->dateTime('for_starts_at');
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['booking_id', 'type', 'for_starts_at']);
        });

        Schema::create('calendar_sync_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_integration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->string('status', 20);
            $table->string('message', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('waiting_list_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('preferred_mode', 20)->nullable();
            $table->string('status', 20)->default('waiting');
            $table->timestamp('consented_at');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['therapist_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach ([
            'waiting_list_entries', 'calendar_sync_events', 'booking_notifications', 'booking_reschedule_requests',
            'booking_status_history', 'bookings', 'therapist_calendar_blocks', 'calendar_integrations',
            'therapist_availability_exceptions', 'therapist_working_hours', 'therapist_booking_settings',
            'enquiry_notes', 'enquiry_status_history', 'enquiries',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
