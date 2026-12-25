<?php

namespace App\Enums;

enum PaymentPurpose: string
{
    use HasOptions;

    case Initial = 'initial';
    case Renewal = 'renewal';
    case Upgrade = 'upgrade';
    case CardSetup = 'card_setup';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'New subscription',
            self::Renewal => 'Renewal',
            self::Upgrade => 'Upgrade',
            self::CardSetup => 'Card set-up',
        };
    }
}
