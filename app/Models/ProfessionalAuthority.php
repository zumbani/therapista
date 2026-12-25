<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** @property-read Pivot $pivot */
class ProfessionalAuthority extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_statutory' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return BelongsToMany<Discipline, $this> */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'discipline_authority')->withPivot('is_required')->withTimestamps();
    }
}
