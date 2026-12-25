<?php

namespace App\Enums;

enum AccountType: string
{
    use HasOptions;

    case Client = 'client';
    case Therapist = 'therapist';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Client',
            self::Therapist => 'Therapist',
            self::Staff => 'Staff',
        };
    }
}
