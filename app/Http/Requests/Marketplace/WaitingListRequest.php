<?php

namespace App\Http\Requests\Marketplace;

use App\Enums\ConsultationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaitingListRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', EnquiryRequest::PHONE],
            'preferred_mode' => ['nullable', Rule::enum(ConsultationMode::class)],
            'consent' => ['accepted'],
        ];
    }
}
