<?php

namespace App\Models;

use App\Enums\ArticleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An administrator's decision or comment, private to the author and the editors. */
class ArticleReview extends Model
{
    /** A comment without a decision. */
    public const COMMENT = 'comment';

    protected $guarded = ['id'];

    protected $casts = ['comments' => 'encrypted', 'reviewed_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id')->withTrashed();
    }

    public function label(): string
    {
        return $this->review_status === self::COMMENT ? 'Comment' : ArticleStatus::from($this->review_status)->label();
    }
}
