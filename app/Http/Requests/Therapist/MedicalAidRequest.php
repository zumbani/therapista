<?php

namespace App\Http\Requests\Therapist;

use App\Enums\ConsultationMode;
use App\Enums\MedicalAidAcceptance;
use App\Enums\PlanScope;
use App\Models\MedicalSchemePlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MedicalAidRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needsSchemes = $this->input('acceptance') !== MedicalAidAcceptance::No->value;

        return [
            'acceptance' => ['required', Rule::enum(MedicalAidAcceptance::class)],
            'schemes' => [$needsSchemes ? 'required' : 'nullable', 'array', 'max:80'],
            'schemes.*.medical_scheme_id' => ['required', 'integer', 'distinct', Rule::exists('medical_schemes', 'id')->where('is_active', true)],
            'schemes.*.plan_scope' => ['required', Rule::enum(PlanScope::class)],
            'schemes.*.plans' => ['array', 'required_if:schemes.*.plan_scope,selected'],
            'schemes.*.plans.*' => ['integer', 'exists:medical_scheme_plans,id'],
            'schemes.*.direct_billing' => ['boolean'], 'schemes.*.client_claims' => ['boolean'], 'schemes.*.referral_required' => ['boolean'],
            'schemes.*.gp_referral_required' => ['boolean'], 'schemes.*.preauthorisation_required' => ['boolean'], 'schemes.*.scheme_rates_accepted' => ['boolean'],
            'schemes.*.covered_mode' => ['nullable', Rule::enum(ConsultationMode::class)],
            'schemes.*.plan_restrictions' => ['nullable', 'string', 'max:500'],
            'schemes.*.conditions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $schemes = MedicalSchemePlan::whereIn('id', collect((array) $this->input('schemes', []))->pluck('plans')->flatten()->filter())->pluck('medical_scheme_id', 'id');

            foreach ($this->input('schemes', []) as $index => $row) {
                foreach ($row['plans'] ?? [] as $plan) {
                    if ((int) ($schemes[$plan] ?? 0) !== (int) $row['medical_scheme_id']) {
                        $validator->errors()->add("schemes.{$index}.plans", 'One of these plans belongs to another scheme.');
                    }
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'schemes.required' => 'Add at least one medical scheme, or choose No.',
            'schemes.*.plans.required_if' => 'Choose the plans you accept.',
        ];
    }
}
