<?php

namespace App\Support;

final class Money
{
    public static function format(int $cents): string
    {
        $decimals = $cents % 100 === 0 ? 0 : 2;

        return 'R'.number_format($cents / 100, $decimals, '.', ',');
    }

    public static function fromRand(string|float|int $rand): int
    {
        return (int) round(((float) $rand) * 100);
    }
}
