<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum BillingInterval: string
{
    use HasOptions;

    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Month => 'Monthly',
            self::Year => 'Annual',
        };
    }

    public function addTo(CarbonImmutable $date): CarbonImmutable
    {
        return $this === self::Month ? $date->addMonthNoOverflow() : $date->addYearNoOverflow();
    }
}
