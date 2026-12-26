<?php

namespace App\Services;

use App\Support\BlindIndex;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;

/**
 * Brings stored information up to the current key: plain values are encrypted,
 * values under a previous key are encrypted again. Safe to run more than once.
 */
class PersonalDataEncrypter
{
    private readonly Encrypter $current;

    public function __construct()
    {
        $this->current = new Encrypter(Crypt::getKey(), config('app.cipher'));
    }

    /**
     * @param  list<string>  $columns
     * @return int The number of rows changed.
     */
    public function table(string $table, array $columns): int
    {
        $changed = 0;

        DB::table($table)->select(['id', ...$columns])->chunkById(500, function ($rows) use ($table, $columns, &$changed): void {
            DB::transaction(function () use ($rows, $table, $columns, &$changed): void {
                foreach ($rows as $row) {
                    $values = $this->changes($row, $columns);

                    if ($values !== []) {
                        // Only if nobody saved the row since it was read, so a newer value is never overwritten.
                        $changed += DB::table($table)->where('id', $row->id)->where(array_intersect_key((array) $row, $values))->update($values);
                    }
                }
            });
        });

        return $changed;
    }

    /** @return int The number of verification documents changed. */
    public function documents(): int
    {
        $disk = Storage::disk(DocumentVault::DISK);
        $changed = 0;

        foreach (DB::table('therapist_verification_documents')->pluck('path') as $path) {
            $contents = $disk->exists($path) ? $this->upgrade((string) $disk->get($path)) : null;

            if ($contents !== null) {
                // Written beside the original first, so a full disk cannot destroy it.
                $disk->put("{$path}.new", $contents);
                $disk->move("{$path}.new", $path);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, string>
     */
    private function changes(stdClass $row, array $columns): array
    {
        $values = [];

        foreach ($columns as $column) {
            $value = $row->{$column} === null ? null : $this->upgrade((string) $row->{$column});

            if ($value !== null) {
                $values[$column] = $value;
            }
        }

        if (isset($values['email'])) {
            $values['email_hash'] = BlindIndex::of($this->current->decryptString($values['email']));
        }

        return $values;
    }

    /** The value under the current key, or null when it already is. */
    private function upgrade(string $value): ?string
    {
        if (! Encrypter::appearsEncrypted($value)) {
            return $this->current->encryptString($value);
        }

        try {
            $this->current->decryptString($value);

            return null;
        } catch (DecryptException) {
            // Under a previous key. An unknown key throws here: encrypting it again would hide the loss.
            return $this->current->encryptString(Crypt::decryptString($value));
        }
    }
}
