<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PersonalDataEncrypter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use ReflectionClass;

#[Signature('privacy:encrypt')]
#[Description('Encrypt stored personal information with the current APP_KEY. Run it after changing the key.')]
class EncryptPersonalData extends Command
{
    public function handle(PersonalDataEncrypter $encrypter): int
    {
        foreach (self::columns() as $table => $columns) {
            $changed = $encrypter->table($table, $columns);
            $this->line("{$table}: {$changed} updated");
        }

        $this->line("documents: {$encrypter->documents()} updated");
        $this->info('Everything is encrypted with the current key.');

        return self::SUCCESS;
    }

    /** @return array<string, list<string>> The encrypted columns of each table, read from the models. */
    public static function columns(): array
    {
        $tables = [];

        foreach (File::files(app_path('Models')) as $file) {
            $class = 'App\\Models\\'.$file->getFilenameWithoutExtension();

            if (! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $model = new $class;
            $columns = array_keys(array_filter($model->getCasts(), fn (string $cast) => str_starts_with($cast, 'encrypted')));

            if ($class === User::class) {
                // Fortify encrypts these itself, without a cast.
                array_push($columns, 'two_factor_secret', 'two_factor_recovery_codes');
            }

            if ($columns !== []) {
                $tables[$model->getTable()] = $columns;
            }
        }

        return $tables;
    }
}
