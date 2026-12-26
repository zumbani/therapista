<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewReport extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'reason' => 'encrypted',
    ];

    /** @return BelongsTo<TherapistReview, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(TherapistReview::class, 'therapist_review_id');
    }
}
