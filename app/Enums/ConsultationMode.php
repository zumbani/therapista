<?php

namespace App\Enums;

enum ConsultationMode: string
{
    use HasOptions;

    case Online = 'online';
    case InPerson = 'in_person';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::InPerson => 'Face-to-face',
        };
    }
}
