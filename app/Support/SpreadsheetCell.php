<?php

namespace App\Support;

class SpreadsheetCell
{
    /** Text that starts like a formula would run when the export is opened, so it is quoted. */
    public static function safe(string|int|float $value): string|int|float
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
    }
}
