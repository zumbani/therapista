<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use App\Enums\PlanScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A therapist accepting a scheme says nothing about its plans until plan_scope
 * is confirmed, so search can tell the three cases apart.
 */
class TherapistMedicalScheme extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'direct_billing' => 'boolean',
            'client_claims' => 'boolean',
            'referral_required' => 'boolean',
            'gp_referral_required' => 'boolean',
            'preauthorisation_required' => 'boolean',
            'scheme_rates_accepted' => 'boolean',
            'plan_scope' => PlanScope::class,
            'covered_mode' => ConsultationMode::class,
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<MedicalScheme, $this> */
    public function scheme(): BelongsTo
    {
        return $this->belongsTo(MedicalScheme::class, 'medical_scheme_id');
    }

    /** @return BelongsToMany<MedicalSchemePlan, $this> */
    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(MedicalSchemePlan::class, 'therapist_medical_scheme_plans');
    }
}
