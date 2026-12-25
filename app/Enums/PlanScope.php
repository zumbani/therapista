<?php

namespace App\Enums;

enum PlanScope: string
{
    use HasOptions;

    case All = 'all';
    case Selected = 'selected';
    case Unconfirmed = 'unconfirmed';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All plans',
            self::Selected => 'Selected plans only',
            self::Unconfirmed => 'Plans not confirmed',
        };
    }
}
