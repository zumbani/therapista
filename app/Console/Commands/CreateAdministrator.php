<?php

namespace App\Console\Commands;

use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\User;
use App\Rules\UnusedEmail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('therapista:admin {email} {first_name} {last_name}')]
#[Description('Create the first administrator. The password is asked for and never shown.')]
class CreateAdministrator extends Command
{
    public function handle(): int
    {
        $data = [...$this->arguments(), 'password' => $this->secret('Password')];
        $validator = Validator::make($data, ['email' => ['required', 'email', new UnusedEmail], 'password' => ['required', Password::min(12)->letters()->numbers()]]);

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        $user = new User($validator->safe()->only(['email', 'password']) + ['first_name' => $data['first_name'], 'last_name' => $data['last_name']]);
        $user->forceFill(['account_type' => AccountType::Staff, 'email_verified_at' => now()])->save();
        $user->assignRole(Role::Administrator->value);
        $this->info('Administrator created. Sign in and turn on two-factor authentication to open /admin.');

        return self::SUCCESS;
    }
}
