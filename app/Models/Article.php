<?php

namespace App\Models;

use App\Enums\ArticleStatus;
use App\Enums\TherapistStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A practitioner's article. ArticleWriter changes the text and ArticleWorkflow the status; nothing else should. */
class Article extends Model
{
    use SoftDeletes;

    /** The start of an address nobody has chosen yet. */
    private const NO_ADDRESS = 'draft-';

    protected $guarded = ['id'];

    protected $casts = [
        'status' => ArticleStatus::class,
        'pending_status' => ArticleStatus::class,
        'archived_from' => ArticleStatus::class,
        'pending' => 'array',
        'suggested_reading' => 'array',
        'is_urgent' => 'boolean',
        'is_pinned' => 'boolean',
        'preferred_publish_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
        'content_updated_at' => 'datetime',
    ];

    protected $attributes = ['status' => 'draft', 'title' => '', 'content' => '', 'content_text' => '', 'lock_version' => 1];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<ArticleCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'category_id');
    }

    /** @return BelongsTo<ArticleCategory, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'subcategory_id');
    }

    /** @return BelongsToMany<ArticleTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ArticleTag::class, 'article_tag_assignments')->orderBy('name');
    }

    /** @return BelongsToMany<TherapistService, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(TherapistService::class, 'article_service_links');
    }

    /** @return BelongsToMany<Category, $this> */
    public function specialisations(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'article_specialisations')->orderBy('name');
    }

    /** @return HasMany<ArticleReference, $this> */
    public function references(): HasMany
    {
        return $this->hasMany(ArticleReference::class)->orderBy('sort_order');
    }

    /** @return HasMany<ArticleRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class);
    }

    /** @return HasMany<ArticleReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ArticleReview::class);
    }

    /** @return HasMany<ArticleStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(ArticleStatusChange::class);
    }

    /** @return HasMany<ArticlePlacementRow, $this> */
    public function placements(): HasMany
    {
        return $this->hasMany(ArticlePlacementRow::class);
    }

    /** @return HasMany<ArticleReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ArticleReport::class);
    }

    /** @return HasMany<ArticleDailyStat, $this> */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(ArticleDailyStat::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function bookmarkedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'article_bookmarks')->withTimestamps();
    }

    /**
     * What readers may see.
     *
     * @param  Builder<Article>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('articles.status', ArticleStatus::Published)->where('articles.published_at', '<=', now())
            ->whereHas('therapist', fn (Builder $therapist) => $therapist->where('status', '!=', TherapistStatus::Suspended));
    }

    /**
     * Waiting for an administrator, whether a new article or changes to one.
     *
     * @param  Builder<Article>  $query
     */
    public function scopeInQueue(Builder $query): void
    {
        $query->where('status', '!=', ArticleStatus::Archived)
            ->where(fn (Builder $either) => $either->whereIn('status', ArticleStatus::queue())->orWhereIn('pending_status', ArticleStatus::queue()));
    }

    public function isLive(): bool
    {
        return $this->status === ArticleStatus::Published && $this->published_at?->isPast() === true && $this->therapist?->status !== TherapistStatus::Suspended;
    }

    /** Where the text being worked on stands: the changes if there are any, otherwise the article. */
    public function workingStatus(): ArticleStatus
    {
        return $this->pending_status ?? $this->status;
    }

    /** The address, or null while the author has not chosen one. */
    public function address(): ?string
    {
        return Str::startsWith($this->slug, self::NO_ADDRESS) ? null : $this->slug;
    }

    public static function placeholderAddress(): string
    {
        return self::NO_ADDRESS.Str::lower(Str::random(12));
    }

    public function name(): string
    {
        return $this->title !== '' ? $this->title : 'Untitled article';
    }

    public function url(): string
    {
        return route('articles.show', $this->slug);
    }
}
