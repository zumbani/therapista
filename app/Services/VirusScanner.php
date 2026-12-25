<?php

namespace App\Services;

/** Sends a file to clamd over TCP (INSTREAM). Optional: see CLAMAV_HOST. */
class VirusScanner
{
    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    public const NOT_SCANNED = 'not_scanned';

    public function scan(string $path): string
    {
        $host = config('therapista.clamav.host');

        if (blank($host)) {
            return self::NOT_SCANNED;
        }

        $socket = @fsockopen($host, config('therapista.clamav.port'), $code, $message, 5);
        $file = fopen($path, 'rb');

        if ($socket === false || $file === false) {
            report(new \RuntimeException("Virus scanner unavailable: {$message}"));

            return self::NOT_SCANNED;
        }

        stream_set_timeout($socket, 30);
        fwrite($socket, "zINSTREAM\0");

        while (! feof($file)) {
            $chunk = (string) fread($file, 8192);

            if ($chunk !== '') {
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
        }

        fwrite($socket, pack('N', 0));
        $reply = trim((string) stream_get_contents($socket), "\0\n ");
        fclose($socket);
        fclose($file);

        return match (true) {
            str_ends_with($reply, 'FOUND') => self::INFECTED,
            str_ends_with($reply, 'OK') => self::CLEAN,
            default => self::NOT_SCANNED,
        };
    }
}
