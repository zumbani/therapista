<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfessionalQualification extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
