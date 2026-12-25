<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalSchemeAlias extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<MedicalScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(MedicalScheme::class, 'medical_scheme_id');
    }
}
