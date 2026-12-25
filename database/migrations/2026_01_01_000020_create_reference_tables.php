<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Locations ---------------------------------------------------------
        Schema::create('provinces', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('code', 5)->unique();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->string('type', 20)->default('local');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['province_id', 'name']);
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['province_id', 'name']);
        });

        Schema::create('suburbs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 160)->unique();
            $table->string('postal_code', 10)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['city_id', 'name']);
        });

        // Other names people search for, such as Tshwane for Pretoria.
        Schema::create('location_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('alias', 150)->index();
            $table->morphs('locatable');
            $table->timestamps();
            $table->unique(['alias', 'locatable_type', 'locatable_id']);
        });

        // Professional disciplines, kept apart from specialisations ----------
        Schema::create('disciplines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('plural_name', 120);
            $table->string('slug', 140)->unique();
            $table->string('group', 60)->index();
            $table->text('description')->nullable();
            $table->boolean('is_protected_title')->default(false);
            $table->boolean('requires_registration')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('professional_authorities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200)->unique();
            $table->string('abbreviation', 30)->unique();
            $table->boolean('is_statutory')->default(false);
            $table->string('website')->nullable();
            $table->string('register_url')->nullable();
            $table->string('number_hint')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('discipline_authority', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discipline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('professional_authority_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_required')->default(false);
            $table->timestamps();
            $table->unique(['discipline_id', 'professional_authority_id'], 'discipline_authority_unique');
        });

        // Specialisation taxonomy --------------------------------------------
        Schema::create('category_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 120)->unique();
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('icon', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_searchable')->default(true);
            $table->boolean('is_popular')->default(false);
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->longText('landing_content')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'is_searchable']);
        });

        Schema::create('category_category_type', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_type_id')->constrained()->cascadeOnDelete();
            $table->unique(['category_id', 'category_type_id']);
        });

        Schema::create('category_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('question');
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('client_populations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('kind', 20);
            $table->string('age_range', 40)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('slug', 90)->unique();
            $table->boolean('is_official')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Medical aid directory ----------------------------------------------
        Schema::create('medical_scheme_administrators', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('website')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('medical_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('administrator_id')->nullable()->constrained('medical_scheme_administrators')->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->constrained('medical_schemes')->nullOnDelete();
            $table->string('name', 150)->unique();
            $table->string('short_name', 80);
            $table->string('slug', 160)->unique();
            $table->string('membership_type', 20)->default('open')->index();
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->string('source_url')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });

        Schema::create('medical_scheme_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_scheme_id')->constrained()->cascadeOnDelete();
            $table->string('alias', 150)->unique();
            $table->timestamps();
        });

        Schema::create('medical_scheme_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_scheme_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('series', 80)->nullable();
            $table->string('network', 120)->nullable();
            $table->string('benefit_category', 80)->nullable();
            $table->unsignedSmallInteger('benefit_year')->nullable();
            $table->boolean('is_active')->default(true);
            $table->date('reviewed_on')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['medical_scheme_id', 'name']);
        });

        Schema::create('public_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'public_holidays', 'medical_scheme_plans', 'medical_scheme_aliases', 'medical_schemes',
            'medical_scheme_administrators', 'languages', 'client_populations', 'category_faqs',
            'category_category_type', 'categories', 'category_types', 'discipline_authority',
            'professional_authorities', 'disciplines', 'location_aliases', 'suburbs', 'cities',
            'municipalities', 'provinces',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
