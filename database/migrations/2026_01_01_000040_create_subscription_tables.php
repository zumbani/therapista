<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->string('tagline')->nullable();
            $table->unsignedInteger('monthly_cents');
            $table->unsignedInteger('annual_cents');
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('rank')->default(0);
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscription_features', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->string('type', 10)->default('flag');
            $table->boolean('is_visible')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscription_plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_feature_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['subscription_plan_id', 'subscription_feature_id'], 'plan_feature_unique');
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 20);
            $table->unsignedInteger('value')->default(0);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('duration_payments')->nullable()->default(1);
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('billing_interval', 10)->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            // One live subscription per therapist; its past is in subscription_history.
            $table->foreignId('therapist_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('pending_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('billing_interval', 10);
            $table->string('pending_interval', 10)->nullable();
            $table->string('status', 20)->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable()->index();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('gateway', 20)->nullable();
            $table->text('gateway_token')->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('coupon_payments_left')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignId('from_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['event', 'created_at']);
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('therapist_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('billing_interval', 10);
            $table->string('purpose', 20);
            $table->unsignedInteger('list_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('credit_cents')->default(0);
            $table->unsignedInteger('amount_cents');
            $table->string('status', 20)->index();
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_payment_id', 60)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->string('failure_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 20);
            $table->string('type', 30);
            $table->string('gateway_reference', 100)->nullable()->index();
            $table->integer('amount_cents')->nullable();
            $table->integer('fee_cents')->nullable();
            $table->string('status', 30);
            $table->string('message', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('subscription_payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('therapist_id')->constrained()->restrictOnDelete();
            $table->string('billed_to');
            $table->string('billed_email');
            $table->string('description');
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('vat_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->timestamp('issued_at');
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['coupon_id', 'therapist_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_key', 120);
            $table->string('status', 20)->default('received')->index();
            $table->text('payload');
            $table->string('error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_key']);
        });

        // Administrative override of one entitlement for one therapist.
        Schema::create('entitlement_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_feature_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_enabled');
            $table->unsignedInteger('limit_value')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('reason');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['therapist_id', 'subscription_feature_id'], 'override_unique');
        });
    }

    public function down(): void
    {
        foreach ([
            'entitlement_overrides', 'webhook_events', 'coupon_redemptions', 'invoices', 'payment_transactions',
            'subscription_payments', 'subscription_history', 'subscriptions', 'coupons',
            'subscription_plan_features', 'subscription_features', 'subscription_plans',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
