<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewReport extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<TherapistReview, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(TherapistReview::class, 'therapist_review_id');
    }
}
