<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What a practitioner is qualified and registered as. Deliberately separate
 * from Category, which describes what they work with and how.
 */
class Discipline extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected $casts = [
        'is_protected_title' => 'boolean',
        'requires_registration' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return BelongsToMany<ProfessionalAuthority, $this> */
    public function authorities(): BelongsToMany
    {
        return $this->belongsToMany(ProfessionalAuthority::class, 'discipline_authority')->withPivot('is_required')->withTimestamps();
    }

    /** @return BelongsToMany<Therapist, $this> */
    public function therapists(): BelongsToMany
    {
        return $this->belongsToMany(Therapist::class, 'therapist_disciplines');
    }
}
