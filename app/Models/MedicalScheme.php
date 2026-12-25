<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalScheme extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_popular' => 'boolean',
            'effective_from' => 'date',
            'reviewed_on' => 'date',
        ];
    }

    /** @return BelongsTo<MedicalSchemeAdministrator, $this> */
    public function administrator(): BelongsTo
    {
        return $this->belongsTo(MedicalSchemeAdministrator::class, 'administrator_id');
    }

    /** @return BelongsTo<MedicalScheme, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(MedicalScheme::class, 'merged_into_id');
    }

    /** @return HasMany<MedicalSchemeAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(MedicalSchemeAlias::class);
    }

    /** @return HasMany<MedicalSchemePlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(MedicalSchemePlan::class)->orderBy('sort_order')->orderBy('name');
    }
}
