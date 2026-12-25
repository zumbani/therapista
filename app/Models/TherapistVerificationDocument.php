<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistVerificationDocument extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['path', 'sha256'];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<TherapistVerification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(TherapistVerification::class, 'therapist_verification_id');
    }
}
