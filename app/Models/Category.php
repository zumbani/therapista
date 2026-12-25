<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** @property-read Pivot $pivot */
class Category extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_searchable' => 'boolean',
        'is_popular' => 'boolean',
    ];

    /** @return BelongsToMany<CategoryType, $this> */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(CategoryType::class, 'category_category_type');
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'merged_into_id');
    }

    /** @return HasMany<CategoryFaq, $this> */
    public function faqs(): HasMany
    {
        return $this->hasMany(CategoryFaq::class)->orderBy('sort_order');
    }

    /** @return BelongsToMany<Therapist, $this> */
    public function therapists(): BelongsToMany
    {
        return $this->belongsToMany(Therapist::class, 'therapist_category')->withPivot('is_primary')->withTimestamps();
    }

    /** @param Builder<Category> $query */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_active', true)->where('is_searchable', true);
    }
}
