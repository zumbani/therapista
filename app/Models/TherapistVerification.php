<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TherapistVerification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'expires_on' => 'date',
            'register_checked' => 'boolean',
            'qualification_checked' => 'boolean',
            'title_checked' => 'boolean',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return HasMany<TherapistVerificationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(TherapistVerificationDocument::class);
    }
}
