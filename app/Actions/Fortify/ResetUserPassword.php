<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\ConsentRecord;
use App\Models\User;
use App\Services\ConsentService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly ConsentService $consents) {}

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        // The link was sent to this address, so whoever used it can read its email.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));

            // Someone who signed up themselves accepted these on the form. The invitation says that this accepts them.
            if ($user->therapist !== null && ConsentRecord::where('user_id', $user->id)->where('purpose', 'terms')->doesntExist()) {
                foreach (['terms', 'privacy'] as $purpose) {
                    $this->consents->record($user->email, $purpose, $user, request()->ip());
                }
            }
        }
    }
}
