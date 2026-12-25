<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wording that differs from config/content.php, one row for each page of the public site.
        Schema::create('site_contents', function (Blueprint $table) {
            $table->id();
            $table->string('page', 60)->unique();
            $table->json('published')->nullable();
            $table->json('draft')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_revisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->json('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index();
            $table->string('path')->unique();
            $table->string('name', 150);
            // Read aloud in place of a picture.
            $table->string('alt')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cms_pages', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('body');
            $table->timestamp('published_at')->nullable()->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('cms_pages', fn (Blueprint $table) => $table->dropColumn(['image_path', 'published_at']));
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('site_contents');
    }
};
