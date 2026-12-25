<?php

namespace App\Enums;

enum MedicalAidAcceptance: string
{
    use HasOptions;

    case Yes = 'yes';
    case No = 'no';
    case Selected = 'selected';

    public function label(): string
    {
        return match ($this) {
            self::Yes => 'Accepts medical aid',
            self::No => 'Does not accept medical aid',
            self::Selected => 'Selected schemes only',
        };
    }
}
