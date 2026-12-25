<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TherapistService extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'accepts_medical_aid' => 'boolean',
            'accepts_new_clients' => 'boolean',
            'is_bookable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return HasMany<ServiceMode, $this> */
    public function modes(): HasMany
    {
        return $this->hasMany(ServiceMode::class);
    }

    /** @return BelongsToMany<PracticeLocation, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(PracticeLocation::class, 'service_locations');
    }

    /** @return BelongsToMany<ClientPopulation, $this> */
    public function populations(): BelongsToMany
    {
        return $this->belongsToMany(ClientPopulation::class, 'service_populations');
    }

    /** @return HasMany<ServiceAvailabilityRule, $this> */
    public function availabilityRules(): HasMany
    {
        return $this->hasMany(ServiceAvailabilityRule::class);
    }

    public function mode(ConsultationMode $mode): ?ServiceMode
    {
        return $this->modes->firstWhere('mode', $mode);
    }
}
