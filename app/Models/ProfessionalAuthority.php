<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProfessionalAuthority extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_statutory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Discipline, $this> */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'discipline_authority')->withPivot('is_required')->withTimestamps();
    }
}
