<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Everything an article said at one moment. */
class ArticleRevision extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['revision_content' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_user_id')->withTrashed();
    }
}
