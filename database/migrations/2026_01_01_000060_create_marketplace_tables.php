<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'therapist_id']);
        });

        Schema::create('recently_viewed_therapists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at');
            $table->unique(['user_id', 'therapist_id']);
            $table->index(['user_id', 'viewed_at']);
        });

        Schema::create('therapist_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name', 60);
            $table->unsignedTinyInteger('rating');
            $table->string('body', 1500);
            $table->string('status', 20)->default('pending');
            $table->string('response', 1000)->nullable();
            $table->string('response_status', 20)->nullable();
            $table->string('dispute_reason', 1000)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();
            $table->index(['therapist_id', 'status']);
        });

        Schema::create('review_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });

        Schema::create('featured_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('placement', 20);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('price_cents')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['placement', 'target_id', 'is_active', 'starts_at', 'ends_at'], 'featured_lookup_index');
        });

        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('therapist_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('excerpt', 400)->nullable();
            $table->longText('body');
            $table->string('image_path')->nullable();
            $table->string('author_name', 150)->nullable();
            $table->string('reviewed_by', 150)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('editor_note', 1000)->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamp('consented_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 200);
            $table->longText('body');
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_published')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 20)->default('clients');
            $table->string('question');
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Editorial copy for a landing URL. Pages without a row still work.
        Schema::create('seo_landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 190)->unique();
            $table->string('heading');
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->longText('intro')->nullable();
            $table->boolean('force_noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 190)->unique();
            $table->string('to_path');
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->timestamps();
        });

        Schema::create('search_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('dimension', 30);
            $table->string('value', 160);
            $table->unsignedInteger('searches')->default(0);
            $table->timestamps();
            $table->unique(['date', 'dimension', 'value']);
        });
    }

    public function down(): void
    {
        foreach ([
            'search_daily_stats', 'redirects', 'seo_landing_pages', 'faqs', 'cms_pages', 'newsletter_subscribers',
            'blog_posts', 'blog_categories', 'featured_listings', 'review_reports', 'therapist_reviews',
            'recently_viewed_therapists', 'favourites',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
