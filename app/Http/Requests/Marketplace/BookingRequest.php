<?php

namespace App\Http\Requests\Marketplace;

use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape only. BookingService decides whether the booking is allowed. */
class BookingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer'],
            'mode' => ['required', Rule::enum(ConsultationMode::class)],
            'location_id' => ['nullable', 'required_if:mode,in_person', 'integer'],
            'channel' => ['nullable', 'required_if:mode,online', Rule::enum(OnlineChannel::class)],
            'starts_at' => ['required', 'date', 'after:now'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', EnquiryRequest::PHONE],
            'message' => ['nullable', 'string', 'max:1000'],
            'terms' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'location_id.required_if' => 'Choose a practice location.',
            'channel.required_if' => 'Choose how you would like to meet online.',
            'phone.regex' => 'Enter a valid telephone number.',
            'terms.accepted' => 'Please accept the booking terms.',
        ];
    }
}
