<?php

namespace App\Models\Builders;

use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;
use LogicException;

/**
 * The database cannot compare or sort encrypted columns: it would quietly find
 * nothing. An exact email match goes through its fingerprint, and anything else
 * on an encrypted column fails loudly.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class PersonalDataBuilder extends Builder
{
    /** How many of the newest rows a partial search reads. */
    private const SEARCHED = 10000;

    /**
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     * @param  string  $boolean
     * @return $this
     */
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_array($column)) {
            return parent::where(function (Builder $query) use ($column): void {
                foreach ($column as $key => $item) {
                    is_int($key) && is_array($item) ? $query->where(...array_values($item)) : $query->where($key, '=', $item);
                }
            }, boolean: $boolean);
        }

        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        if (! is_string($column) || $value === null || ! $this->isPersonal($column)) {
            return parent::where($column, $operator, $value, $boolean);
        }

        if ($operator !== '=' || ! is_string($value) || Str::afterLast($column, '.') !== 'email') {
            throw $this->unsupported($column);
        }

        $this->query->whereIn("{$column}_hash", BlindIndex::candidates($value), $boolean);

        return $this;
    }

    /**
     * Rows where one of the encrypted columns contains the term, found by
     * decrypting the newest ones. For staff searches, not for public pages.
     *
     * @param  list<string>  $columns
     * @return list<int>
     */
    public function idsContaining(array $columns, string $term): array
    {
        $ids = [];

        foreach ($this->latest('id')->limit(self::SEARCHED)->select(['id', ...$columns])->cursor() as $row) {
            foreach ($columns as $column) {
                if (Str::contains((string) $row->getAttribute($column), $term, ignoreCase: true)) {
                    $ids[] = (int) $row->getKey();

                    break;
                }
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return int
     */
    public function update(array $values)
    {
        foreach ($values as $column => $value) {
            // Saving a model arrives here with encrypted values. A bulk update does not.
            if ($value !== null && $this->isPersonal($column) && ! Encrypter::appearsEncrypted($value)) {
                throw new LogicException("Bulk updates skip encryption. Set {$column} on each model instead.");
            }
        }

        return parent::update($values);
    }

    /**
     * @param  string  $method
     * @param  array<int, mixed>  $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        $column = $parameters[0] ?? null;

        if (is_string($column) && preg_match('/^(or)?where(?!(Not)?Null$)|^(orderBy|groupBy|reorder)/i', $method) === 1 && $this->isPersonal($column)) {
            throw $this->unsupported($column);
        }

        return parent::__call($method, $parameters);
    }

    private function isPersonal(string $column): bool
    {
        // Every model with this builder uses HasPersonalData.
        return method_exists($this->model, 'isPersonal') && $this->model->isPersonal(Str::afterLast($column, '.'));
    }

    private function unsupported(string $column): LogicException
    {
        return new LogicException("{$column} is encrypted, so the database cannot search or sort by it. Use where('email', ...) for an exact email, or idsContaining().");
    }
}
