<?php

namespace App\Http\Requests\Therapist;

use App\Models\Therapist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Each consultation mode of a service has its own fee, length and, face-to-face, its own places. */
class ServiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(Therapist $therapist): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1500'],
            'accepts_medical_aid' => ['boolean'], 'accepts_new_clients' => ['boolean'], 'is_bookable' => ['boolean'], 'is_active' => ['boolean'],
            'populations' => ['array'],
            'populations.*' => ['integer', 'distinct', 'exists:client_populations,id'],

            'online' => ['nullable', 'array:fee,duration_minutes,video,telephone,other'],
            'online.fee' => ['required_with:online', 'numeric', 'min:0', 'max:50000'],
            'online.duration_minutes' => ['required_with:online', 'integer', 'between:10,480'],
            'online.video' => ['boolean'], 'online.telephone' => ['boolean'], 'online.other' => ['boolean'],

            'in_person' => ['nullable', 'array:fee,duration_minutes,locations'],
            'in_person.fee' => ['required_with:in_person', 'numeric', 'min:0', 'max:50000'],
            'in_person.duration_minutes' => ['required_with:in_person', 'integer', 'between:10,480'],
            'in_person.locations' => ['required_with:in_person', 'array', 'min:1'],
            'in_person.locations.*' => ['integer', 'distinct', Rule::exists('practice_locations', 'id')->where('therapist_id', $therapist->id)->whereNull('deleted_at')],

            'buffer_minutes' => ['nullable', 'integer', 'between:0,240'],
            'min_notice_hours' => ['nullable', 'integer', 'between:0,720'],
            'max_window_days' => ['nullable', 'integer', 'between:1,365'],
            'availability' => ['array', 'max:28'],
            'availability.*.weekday' => ['required', 'integer', 'between:1,7'],
            'availability.*.start_time' => ['required', 'date_format:H:i'],
            'availability.*.end_time' => ['required', 'date_format:H:i', 'after:availability.*.start_time'],
            'availability.*.mode' => ['nullable', 'in:online,in_person'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->filled('online') && ! $this->filled('in_person')) {
                $validator->errors()->add('modes', 'Choose online, face-to-face, or both.');
            }

            if ($this->filled('online') && ! $this->boolean('online.video') && ! $this->boolean('online.telephone') && ! $this->boolean('online.other')) {
                $validator->errors()->add('online.video', 'Choose how online sessions take place.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'in_person.locations.required_with' => 'Choose where this service takes place. Add a location first if you have none.',
            'in_person.locations.min' => 'Choose where this service takes place. Add a location first if you have none.',
            'online.fee.required_with' => 'Enter the online fee.',
            'in_person.fee.required_with' => 'Enter the face-to-face fee.',
        ];
    }
}
