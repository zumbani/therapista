<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * A keyed fingerprint of a value, stored beside its encrypted form so that an
 * exact match can still be found. Without the application key it cannot be
 * reversed or checked against a list of guesses.
 */
class BlindIndex
{
    public static function of(string $value): string
    {
        return self::hash($value, Crypt::getKey());
    }

    /**
     * The fingerprint under the current key and under each previous one, so
     * lookups keep working between changing APP_KEY and running privacy:encrypt.
     *
     * @return list<string>
     */
    public static function candidates(string $value): array
    {
        return array_values(array_map(fn (string $key) => self::hash($value, $key), Crypt::getAllKeys()));
    }

    private static function hash(string $value, string $key): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($value)), hash_hkdf('sha256', $key, 32, 'therapista-blind-index'));
    }
}
