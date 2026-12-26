<?php

namespace App\Rules;

use App\Models\Discipline;
use App\Models\Therapist;
use App\Support\RichText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Free text must not claim a title protected by law unless the therapist chose
 * the matching discipline, which is then checked against the register.
 */
class HonestProfessionalTitle implements ValidationRule
{
    /** Words that name a protected profession, and what the discipline name must contain. */
    private const PROTECTED = [
        'psychologist' => 'psychologist',
        'psychiatrist' => 'psychiatrist',
        'psychometrist' => 'psychometrist',
        'social worker' => 'social worker',
        'occupational therapist' => 'occupational therapist',
        'registered counsellor' => 'registered counsellor',
        'registered counselor' => 'registered counsellor',
        'psychiatric nurse' => 'nurse',
        'speech therapist' => 'speech',
        'arts therapist' => 'arts therapist',
    ];

    public function __construct(private readonly Therapist $therapist) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = Str::lower(RichText::plain((string) $value));
        $held = Str::lower($this->therapist->disciplines()->pluck('name')->implode(' | '));

        foreach (self::PROTECTED as $claim => $needed) {
            if (preg_match('/\b'.preg_quote($claim, '/').'s?\b/', $text) === 1 && ! Str::contains($held, $needed)) {
                $fail("\"{$claim}\" is a protected title. Choose the matching professional discipline first, or use a title that describes your registration.");

                return;
            }
        }

        foreach (Discipline::where('is_protected_title', true)->pluck('name') as $name) {
            if (Str::contains($text, Str::lower($name)) && ! Str::contains($held, Str::lower($name))) {
                $fail("\"{$name}\" is a protected title that does not match your professional discipline.");

                return;
            }
        }
    }
}
