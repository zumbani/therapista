<?php

namespace App\Logging;

use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

/** Log files are read by people and copied around, so contact details never reach them. */
class RedactingFormatter extends LineFormatter
{
    public function format(LogRecord $record): string
    {
        return self::redact(parent::format($record));
    }

    public static function redact(string $text): string
    {
        return (string) preg_replace([
            '/[\w.+\-]+(?:@|%40)[\w\-]+(?:\.[\w\-]+)+/u',
            // South African numbers, written with or without spaces.
            '/(?<![\w.\-])(?:\+?27|0)[ \-]?\d{2}[ \-]?\d{3}[ \-]?\d{4}(?![\w\-])/',
        ], ['[email]', '[phone]'], $text);
    }
}
