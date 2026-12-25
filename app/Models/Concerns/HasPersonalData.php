<?php

namespace App\Models\Concerns;

use App\Models\Builders\PersonalDataBuilder;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * For models with encrypted columns. List them in $casts as 'encrypted'. A table
 * with an email column also needs email_hash, which this keeps up to date and
 * where('email', ...) searches instead.
 *
 * @mixin Model
 */
trait HasPersonalData
{
    public function initializeHasPersonalData(): void
    {
        $this->mergeHidden(['email_hash']);
    }

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        $result = parent::setAttribute($key, $value);

        if ($key === 'email') {
            $this->attributes['email_hash'] = $value === null ? null : BlindIndex::of((string) $value);
        }

        return $result;
    }

    public function isPersonal(string $column): bool
    {
        return $this->isEncryptedCastable($column);
    }

    /**
     * @param  QueryBuilder  $query
     * @return PersonalDataBuilder<*>
     */
    public function newEloquentBuilder($query): PersonalDataBuilder
    {
        return new PersonalDataBuilder($query);
    }
}
