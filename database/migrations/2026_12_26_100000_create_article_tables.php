<?php

use App\Enums\PostStatus;
use App\Http\Presenters\ArticlePresenter;
use App\Services\Articles\ArticleHtml;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** The Knowledge Hub: articles by practitioners. Therapista's own guides stay in blog_posts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('article_categories')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 140)->unique();
            $table->string('description', 1000)->nullable();
            $table->string('image_path')->nullable();
            $table->string('icon', 50)->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['parent_id', 'name']);
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('article_categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('article_categories')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('subtitle', 250)->nullable();
            $table->string('excerpt', 500)->nullable();
            // Sanitised HTML, and the words alone for searching.
            $table->longText('content');
            $table->longText('content_text');
            $table->string('featured_image')->nullable();
            $table->string('image_caption', 300)->nullable();
            $table->json('suggested_reading')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('ai_use', 20)->default('none');
            $table->unsignedSmallInteger('reading_minutes')->default(1);

            $table->string('status', 20)->default('draft');
            // Changes to a published article wait here, with a status of their own, while readers see the approved text.
            $table->json('pending')->nullable();
            $table->string('pending_status', 20)->nullable();
            $table->string('archived_from', 20)->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->boolean('is_pinned')->default(false);
            // Goes up with every save, so that two open windows cannot overwrite each other.
            $table->unsignedInteger('lock_version')->default(1);
            $table->dateTime('preferred_publish_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('published_at')->nullable();
            // When the text last changed for readers. Counters touch updated_at too.
            $table->dateTime('content_updated_at')->nullable();

            // Totals of article_daily_stats, kept here for sorting.
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->unsignedInteger('shares_count')->default(0);
            $table->unsignedInteger('helpful_count')->default(0);
            $table->unsignedInteger('not_helpful_count')->default(0);

            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
            $table->index(['category_id', 'status', 'published_at']);
            $table->index(['subcategory_id', 'status', 'published_at']);
            $table->index(['therapist_id', 'status']);
            $table->index(['status', 'scheduled_at']);
            $table->index('pending_status');
            $table->fullText(['title', 'subtitle', 'excerpt', 'content_text']);
        });

        Schema::create('article_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('slug', 60)->unique();
            $table->timestamps();
        });

        Schema::create('article_tag_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_tag_id')->constrained()->cascadeOnDelete();
            $table->unique(['article_id', 'article_tag_id']);
        });

        // The author's own services, and the specialisations from the directory.
        Schema::create('article_service_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapist_service_id')->constrained()->cascadeOnDelete();
            $table->unique(['article_id', 'therapist_service_id']);
        });

        Schema::create('article_specialisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->unique(['article_id', 'category_id']);
        });

        Schema::create('article_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            // What a citation in the text points to. It survives reordering.
            $table->string('key', 12);
            $table->string('title', 300);
            $table->string('author', 300)->nullable();
            $table->string('publication', 200)->nullable();
            $table->string('published_on', 40)->nullable();
            $table->string('doi', 150)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['article_id', 'key']);
        });

        Schema::create('article_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('editor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('kind', 20);
            $table->json('revision_content');
            $table->timestamps();
            $table->unique(['article_id', 'revision_number']);
        });

        Schema::create('article_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('article_revision_id')->nullable()->constrained()->nullOnDelete();
            $table->string('review_status', 20);
            $table->text('comments')->nullable();
            $table->dateTime('reviewed_at');
            $table->timestamps();
        });

        Schema::create('article_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            // Whether this was about changes to an article that stayed online.
            $table->boolean('is_update')->default(false);
            $table->string('note', 300)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('article_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->string('placement', 20);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['article_id', 'placement']);
            $table->index(['placement', 'sort_order']);
        });

        Schema::create('article_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['article_id', 'user_id']);
        });

        Schema::create('article_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 30);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('outcome')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // One row per reader and day, under a keyed fingerprint that cannot be traced to a person. Kept for 90 days.
        Schema::create('article_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->char('visitor', 64);
            $table->date('date');
            $table->string('source', 20);
            $table->unsignedSmallInteger('seconds')->default(0);
            $table->boolean('is_helpful')->nullable();
            $table->timestamp('viewed_at');
            $table->unique(['article_id', 'visitor', 'date']);
            $table->index('date');
        });

        Schema::create('article_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->date('date');

            foreach ([
                'views', 'visitors', 'engaged_visits', 'engaged_seconds', 'shares', 'bookmarks', 'helpful', 'not_helpful',
                'profile_clicks', 'booking_clicks', 'service_clicks', 'enquiries', 'bookings',
                // Other practitioners reached through the article. Only administrators see these.
                'other_profile_clicks', 'other_enquiries', 'other_bookings',
                'from_search', 'from_social', 'from_site', 'from_other', 'from_direct',
            ] as $metric) {
                $table->unsignedInteger($metric)->default(0);
            }

            $table->timestamps();
            $table->unique(['article_id', 'date']);
            $table->index('date');
        });

        Schema::create('article_contributors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_paused')->default(false);
            $table->text('pause_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('contributor_recognitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['therapist_id', 'type']);
        });

        Schema::table('media_files', function (Blueprint $table) {
            // Set for a picture a practitioner uploaded for an article.
            $table->foreignId('therapist_id')->nullable()->after('uploaded_by')->constrained()->cascadeOnDelete();
            $table->string('caption', 300)->nullable()->after('alt');
            $table->string('credit', 200)->nullable()->after('caption');
            $table->dateTime('licence_confirmed_at')->nullable()->after('credit');
        });

        $this->categories();
        $this->submissions();
    }

    private function categories(): void
    {
        $order = 0;

        foreach (require database_path('seeders/data/article_categories.php') as $slug => [$name, $prefix, $icon, $description, $children]) {
            $parent = DB::table('article_categories')->insertGetId([
                'name' => $name, 'slug' => $slug, 'description' => $description, 'icon' => $icon, 'sort_order' => $order++, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($children as $position => $child) {
                $short = Str::slug(str_replace("'", '', $child));
                $isTaken = DB::table('article_categories')->where('slug', $short)->exists();
                DB::table('article_categories')->insert([
                    'parent_id' => $parent, 'name' => $child, 'slug' => $isTaken ? "{$prefix}-{$short}" : $short, 'sort_order' => $position, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** What practitioners wrote before this module existed. */
    private function submissions(): void
    {
        $statuses = [PostStatus::Draft->value => 'draft', PostStatus::Submitted->value => 'submitted', PostStatus::Published->value => 'published', PostStatus::Rejected->value => 'changes_requested'];

        foreach (DB::table('blog_posts')->whereNotNull('therapist_id')->whereNull('deleted_at')->orderBy('id')->get() as $post) {
            $content = app(ArticleHtml::class)->clean(ArticlePresenter::html($post->body));
            $words = ArticleHtml::words($content);
            // Categories now have addresses under /articles/ too.
            $slug = DB::table('article_categories')->where('slug', $post->slug)->exists() ? "{$post->slug}-article" : $post->slug;
            $article = DB::table('articles')->insertGetId([
                'therapist_id' => $post->therapist_id, 'title' => $post->title, 'slug' => $slug, 'excerpt' => $post->excerpt, 'content' => $content, 'content_text' => $words,
                'featured_image' => $post->image_path, 'seo_title' => $post->seo_title, 'seo_description' => $post->seo_description, 'reading_minutes' => ArticleHtml::minutes($words),
                'status' => $statuses[$post->status], 'published_at' => $post->published_at, 'approved_at' => $post->status === PostStatus::Published->value ? $post->published_at : null, 'content_updated_at' => $post->updated_at,
                'submitted_at' => $post->status === PostStatus::Draft->value ? null : $post->updated_at, 'created_at' => $post->created_at, 'updated_at' => $post->updated_at,
            ]);

            if (filled($post->editor_note)) {
                DB::table('article_reviews')->insert(['article_id' => $article, 'review_status' => 'changes_requested', 'comments' => encrypt($post->editor_note, false), 'reviewed_at' => $post->updated_at, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('blog_posts')->where('id', $post->id)->update(['deleted_at' => now()]);
            DB::table('redirects')->updateOrInsert(['from_path' => "/resources/{$post->slug}"], ['to_path' => "/articles/{$slug}", 'status_code' => 301, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('therapist_id');
            $table->dropColumn(['caption', 'credit', 'licence_confirmed_at']);
        });

        foreach ([
            'contributor_recognitions', 'article_contributors', 'article_daily_stats', 'article_views', 'article_reports', 'article_bookmarks', 'article_placements',
            'article_status_changes', 'article_reviews', 'article_revisions', 'article_references', 'article_specialisations', 'article_service_links',
            'article_tag_assignments', 'article_tags', 'articles', 'article_categories',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
