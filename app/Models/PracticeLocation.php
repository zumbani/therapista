<?php

namespace App\Models;

use App\Enums\PremisesType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PracticeLocation extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hide_address' => 'boolean',
            'has_parking' => 'boolean',
            'wheelchair_accessible' => 'boolean',
            'near_public_transport' => 'boolean',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'premises_type' => PremisesType::class,
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return BelongsTo<Suburb, $this> */
    public function suburb(): BelongsTo
    {
        return $this->belongsTo(Suburb::class);
    }

    public function areaLabel(): string
    {
        return collect([$this->suburb?->name, $this->city?->name])->filter()->unique()->implode(', ');
    }

    /** The full address, for the therapist and for clients with an agreed appointment. */
    public function fullAddress(): string
    {
        return collect([
            $this->floor_suite, $this->building, $this->street_address, $this->areaLabel(), $this->postal_code,
        ])->filter()->implode(', ');
    }
}
