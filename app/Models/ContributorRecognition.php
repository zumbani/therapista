<?php

namespace App\Models;

use App\Enums\Recognition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributorRecognition extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['type' => Recognition::class];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
