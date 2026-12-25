<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalSchemePlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'reviewed_on' => 'date',
        ];
    }

    /** @return BelongsTo<MedicalScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(MedicalScheme::class, 'medical_scheme_id');
    }
}
