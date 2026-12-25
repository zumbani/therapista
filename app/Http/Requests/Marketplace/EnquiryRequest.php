<?php

namespace App\Http\Requests\Marketplace;

use App\Enums\ConsultationMode;
use App\Models\Therapist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnquiryRequest extends FormRequest
{
    public const PHONE = 'regex:/^\+?[0-9 ()-]{9,20}$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Therapist $therapist */
        $therapist = $this->route('therapist');

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'required_if:contact_method,telephone,whatsapp', 'string', self::PHONE],
            'preferred_mode' => ['nullable', Rule::enum(ConsultationMode::class)],
            'practice_location_id' => ['nullable', 'integer', Rule::exists('practice_locations', 'id')->where('therapist_id', $therapist->id)->whereNull('deleted_at')],
            'contact_method' => ['required', 'in:email,telephone,whatsapp'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'consent' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.required_if' => 'Add a number so the practitioner can reach you that way.',
            'phone.regex' => 'Enter a valid telephone number.',
            'consent.accepted' => 'We need your permission to pass your details to the practitioner.',
        ];
    }
}
