<?php

namespace App\Models;

use App\Enums\ArticlePlacement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An article an administrator put in one of the featured positions. */
class ArticlePlacementRow extends Model
{
    protected $table = 'article_placements';

    protected $guarded = ['id'];

    protected $casts = ['placement' => ArticlePlacement::class, 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /** @param Builder<ArticlePlacementRow> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
