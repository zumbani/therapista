<?php

namespace App\Http\Requests\Therapist;

use App\Models\Therapist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(Therapist $therapist): array
    {
        return [
            'professional_authority_id' => ['required', 'integer', Rule::exists('professional_authorities', 'id')->where('is_active', true)],
            'discipline_id' => ['nullable', 'integer', Rule::exists('therapist_disciplines', 'discipline_id')->where('therapist_id', $therapist->id)],
            'category' => ['nullable', 'string', 'max:150'],
            'registration_number' => [
                'required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 .\/-]+$/',
                Rule::unique('professional_registrations')->where('professional_authority_id', $this->input('professional_authority_id'))->ignore($this->route('id')),
            ],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'registration_number.unique' => 'This registration number is already used on Therapista. Contact support if it is yours.',
            'expires_on.after' => 'This registration has expired. Add your renewed registration.',
        ];
    }
}
