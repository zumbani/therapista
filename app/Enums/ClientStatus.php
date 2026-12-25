<?php

namespace App\Enums;

enum ClientStatus: string
{
    use HasOptions;

    case Accepting = 'accepting';
    case Limited = 'limited';
    case NotAccepting = 'not_accepting';

    public function label(): string
    {
        return match ($this) {
            self::Accepting => 'Accepting new clients',
            self::Limited => 'Limited availability',
            self::NotAccepting => 'Not accepting new clients',
        };
    }
}
