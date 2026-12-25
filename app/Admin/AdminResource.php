<?php

namespace App\Admin;

use App\Enums\Permission;
use Closure;
use Illuminate\Database\Eloquent\Model;

/** A table administrators can list, search, add to and edit without its own controller. */
final readonly class AdminResource
{
    /**
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $columns  attribute path => heading
     * @param  Closure(): list<Field>  $fields
     * @param  'asc'|'desc'  $direction
     * @param  list<string>  $search
     * @param  list<string>  $with
     * @param  Closure(Model, bool): void|null  $saved  Runs after saving; the flag says whether the record is new.
     * @param  Closure(Model): string|null  $deleteBlocker  Returns why a record cannot be deleted, or an empty string.
     * @param  Closure(Model): array<string, string>|null  $check  Problems that depend on the record as a whole, keyed by field.
     * @param  Closure(Model): string|null  $address  Where the record appears on the site.
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $singular,
        public string $section,
        public Permission $permission,
        public string $model,
        public array $columns,
        public Closure $fields,
        public array $search,
        public string $order,
        public string $direction = 'asc',
        public array $with = [],
        public bool $canMerge = false,
        public ?Closure $saved = null,
        public ?Closure $deleteBlocker = null,
        public ?string $help = null,
        public bool $canCreate = true,
        public ?Closure $check = null,
        public ?Closure $address = null,
    ) {}
}
