<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\User;
use App\Services\ConsentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly ConsentService $consents) {}

    /** @param array<string, mixed> $input */
    public function create(array $input): User
    {
        $isTherapist = ($input['account_type'] ?? null) === AccountType::Therapist->value;
        $rules = $this->profileRules();

        $data = Validator::make($input, [
            ...$rules,
            'phone' => [$isTherapist ? 'required' : 'nullable', ...array_slice($rules['phone'], 1)],
            // Staff accounts are only made inside the administration area.
            'account_type' => ['required', 'in:client,therapist'],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
            'privacy' => ['accepted'],
        ], ['terms.accepted' => 'Please accept the terms.', 'privacy.accepted' => 'Please confirm that you have read the privacy policy.'])->validate();

        return DB::transaction(function () use ($data, $isTherapist) {
            $user = new User(collect($data)->only(['first_name', 'last_name', 'email', 'phone', 'password'])->all());
            $user->account_type = $isTherapist ? AccountType::Therapist : AccountType::Client;
            $user->save();
            $user->assignRole($isTherapist ? Role::Therapist->value : Role::Client->value);

            foreach (['terms', 'privacy'] as $purpose) {
                $this->consents->record($user->email, $purpose, $user, request()->ip());
            }

            if ($isTherapist) {
                $user->therapist()->create(['display_name' => $user->name]);
            }

            return $user;
        });
    }
}
