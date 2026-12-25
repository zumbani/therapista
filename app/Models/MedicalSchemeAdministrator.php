<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalSchemeAdministrator extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<MedicalScheme, $this> */
    public function schemes(): HasMany
    {
        return $this->hasMany(MedicalScheme::class, 'administrator_id');
    }
}
