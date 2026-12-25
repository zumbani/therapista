<?php

namespace App\Http\Requests\Therapist;

use App\Enums\ClientStatus;
use App\Http\Requests\Marketplace\EnquiryRequest;
use App\Models\Therapist;
use App\Rules\HonestProfessionalTitle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    public const PLATFORMS = ['linkedin', 'facebook', 'instagram', 'youtube', 'x', 'tiktok'];

    /** @return array<string, mixed> */
    public function rules(Therapist $therapist): array
    {
        $title = new HonestProfessionalTitle($therapist);

        return [
            'display_name' => ['required', 'string', 'max:150', $title],
            'professional_title' => ['nullable', 'string', 'max:150', $title],
            'short_intro' => ['nullable', 'string', 'max:300', $title],
            'biography' => ['nullable', 'string', 'max:6000'],
            'philosophy' => ['nullable', 'string', 'max:3000'],
            'treatment_approach' => ['nullable', 'string', 'max:3000'],
            'online_session_details' => ['nullable', 'string', 'max:2000'],
            'payment_arrangements' => ['nullable', 'string', 'max:2000'],
            'gender' => ['nullable', 'string', 'in:female,male,non-binary'],
            'years_experience' => ['nullable', 'integer', 'between:0,70'],
            'client_status' => ['required', Rule::enum(ClientStatus::class)],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'telephone' => ['nullable', 'required_if_accepted:show_telephone', 'string', EnquiryRequest::PHONE],
            'whatsapp' => ['nullable', 'required_if_accepted:show_whatsapp', 'string', EnquiryRequest::PHONE],
            'show_telephone' => ['boolean'], 'show_whatsapp' => ['boolean'],
            'languages' => ['array'], 'languages.*' => ['integer', 'distinct', 'exists:languages,id'],
            'populations' => ['array'], 'populations.*' => ['integer', 'distinct', 'exists:client_populations,id'],
            'social_links' => ['array', 'max:6'],
            'social_links.*.platform' => ['required', 'distinct', Rule::in(self::PLATFORMS)],
            'social_links.*.url' => ['required', 'url:https,http', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'telephone.required_if_accepted' => 'Enter the number to show.',
            'whatsapp.required_if_accepted' => 'Enter the WhatsApp number to show.',
        ];
    }
}
