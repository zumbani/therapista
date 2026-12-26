<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Only for practitioners whose writing access an administrator has changed. */
class ArticleContributor extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_paused' => 'boolean', 'pause_reason' => 'encrypted'];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
