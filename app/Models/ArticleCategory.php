<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Knowledge Hub category, or a subcategory when it has a parent. Specialisations are App\Models\Category. */
class ArticleCategory extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return BelongsTo<ArticleCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<ArticleCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return HasMany<Article, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, $this->parent_id === null ? 'category_id' : 'subcategory_id');
    }

    /**
     * Switched on, along with the category it belongs to.
     *
     * @param  Builder<ArticleCategory>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->where(fn (Builder $either) => $either->whereNull('parent_id')->orWhereHas('parent', fn (Builder $parent) => $parent->where('is_active', true)));
    }
}
