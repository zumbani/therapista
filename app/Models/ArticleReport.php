<?php

namespace App\Models;

use App\Enums\ArticleReportReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleReport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reason' => ArticleReportReason::class, 'description' => 'encrypted', 'outcome' => 'encrypted', 'handled_at' => 'datetime'];

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by')->withTrashed();
    }
}
