<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The built-in unique rule compares columns directly, which encrypted addresses do not allow. */
class UnusedEmail implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && User::withTrashed()->where('email', $value)->whereKeyNot($this->ignoreUserId)->exists()) {
            $fail('validation.unique')->translate();
        }
    }
}
