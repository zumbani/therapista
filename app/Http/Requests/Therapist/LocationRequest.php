<?php

namespace App\Http\Requests\Therapist;

use App\Enums\PremisesType;
use App\Http\Requests\Marketplace\EnquiryRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LocationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'premises_type' => ['required', Rule::enum(PremisesType::class)],
            'province_id' => ['required', 'integer', Rule::exists('provinces', 'id')->where('is_active', true)],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('province_id', $this->input('province_id'))->where('is_active', true)],
            'suburb_id' => ['nullable', 'integer', Rule::exists('suburbs', 'id')->where('city_id', $this->input('city_id'))->where('is_active', true)],
            'street_address' => ['required', 'string', 'max:255'],
            'building' => ['nullable', 'string', 'max:150'],
            'floor_suite' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'digits:4'],
            'telephone' => ['nullable', 'string', EnquiryRequest::PHONE],
            'hide_address' => ['boolean'], 'has_parking' => ['boolean'], 'wheelchair_accessible' => ['boolean'], 'near_public_transport' => ['boolean'],
            'accessibility_notes' => ['nullable', 'string', 'max:500'],
            'directions' => ['nullable', 'string', 'max:1000'],
            'is_primary' => ['boolean'], 'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'city_id.exists' => 'Choose a city in the selected province.',
            'suburb_id.exists' => 'Choose a suburb in the selected city.',
            'postal_code.digits' => 'South African postal codes have four digits.',
        ];
    }
}
