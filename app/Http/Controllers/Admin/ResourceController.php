<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminResource;
use App\Admin\Field;
use App\Admin\ResourceRegistry;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\AuditLogger;
use App\Services\MergeService;
use App\Services\Search\SearchOptions;
use App\Support\Money;
use App\Support\SpreadsheetCell;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** List, add, edit, merge and delete for everything in the ResourceRegistry. */
class ResourceController extends Controller
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly AuditLogger $audit,
        private readonly SearchOptions $options,
    ) {}

    public function index(Request $request, string $resource): Response|StreamedResponse
    {
        $definition = $this->authorized($resource);
        $term = $request->string('q')->trim()->toString();
        $query = $definition->model::query()->with($definition->with)
            ->when($term !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($definition, $term) {
                foreach ($definition->search as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column);
                        $query->orWhereHas($relation, fn (Builder $q) => $q->whereLike($field, "%{$term}%"));
                    } elseif ($definition->model === NewsletterSubscriber::class && $column === 'email') {
                        $query->orWhereIn('id', NewsletterSubscriber::query()->idsContaining([$column], $term));
                    } else {
                        $query->orWhereLike($column, "%{$term}%");
                    }
                }
            }))
            ->orderBy($definition->order, $definition->direction)->orderBy('id');

        if ($request->string('format')->toString() === 'csv') {
            return $this->export($definition, $query);
        }

        $rows = $query->paginate(25)->withQueryString();

        return Inertia::render('admin/Resource', [
            'resource' => [
                'key' => $definition->key, 'label' => $definition->label, 'singular' => $definition->singular, 'section' => $definition->section,
                'help' => $definition->help, 'can_create' => $definition->canCreate, 'can_merge' => $definition->canMerge,
            ],
            'columns' => array_values($definition->columns),
            'rows' => $rows->through(fn (Model $row) => [
                'id' => $row->getKey(),
                'cells' => array_map(fn (string $path) => $this->display(data_get($row, $path)), array_keys($definition->columns)),
            ]),
            'q' => $term,
            'siblings' => array_values(array_map(fn (AdminResource $other) => ['key' => $other->key, 'label' => $other->label], array_filter($this->registry->all(), fn (AdminResource $other) => $other->section === $definition->section && $request->user()->can($other->permission->value)))),
        ]);
    }

    public function create(string $resource): Response
    {
        $definition = $this->authorized($resource);
        abort_unless($definition->canCreate, 404);

        return $this->form($definition, null);
    }

    public function edit(string $resource, int $id): Response
    {
        $definition = $this->authorized($resource);

        return $this->form($definition, $definition->model::query()->findOrFail($id));
    }

    public function store(Request $request, string $resource): RedirectResponse
    {
        $definition = $this->authorized($resource);
        abort_unless($definition->canCreate, 404);

        return $this->save($request, $definition, new $definition->model);
    }

    public function update(Request $request, string $resource, int $id): RedirectResponse
    {
        $definition = $this->authorized($resource);

        return $this->save($request, $definition, $definition->model::query()->findOrFail($id));
    }

    public function destroy(string $resource, int $id): RedirectResponse
    {
        $definition = $this->authorized($resource);
        $row = $definition->model::query()->findOrFail($id);
        $blocker = $definition->deleteBlocker === null ? '' : ($definition->deleteBlocker)($row);

        if ($blocker !== '') {
            throw ValidationException::withMessages(['delete' => $blocker]);
        }

        $row->delete();
        $this->audit->record("{$definition->key}.deleted", $row, $this->title($row));
        $this->options->flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::ucfirst($definition->singular).' deleted.']);

        return to_route('admin.resources.index', $definition->key);
    }

    public function merge(Request $request, MergeService $merge, string $resource, int $id): RedirectResponse
    {
        $definition = $this->authorized($resource);
        abort_unless($definition->canMerge, 404);
        $into = $definition->model::query()->whereKey($request->validate(['into' => ['required', 'integer']])['into'])->firstOrFail();
        $merge->merge($definition->model::query()->findOrFail($id), $into);
        $this->options->flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Merged. The old address now redirects.']);

        return to_route('admin.resources.index', $definition->key);
    }

    /** @param Builder<Model> $query */
    private function export(AdminResource $definition, Builder $query): StreamedResponse
    {
        $this->audit->record("{$definition->key}.exported");

        return response()->streamDownload(function () use ($definition, $query) {
            $file = fopen('php://output', 'w') ?: throw new RuntimeException('Cannot write the export.');
            fputcsv($file, ['Number', ...array_values($definition->columns)], escape: '');

            foreach ($query->lazy() as $row) {
                fputcsv($file, [$row->getKey(), ...array_map(fn (string $path) => SpreadsheetCell::safe($this->plain(data_get($row, $path))), array_keys($definition->columns))], escape: '');
            }

            fclose($file);
        }, "therapista-{$definition->key}.csv", ['Content-Type' => 'text/csv']);
    }

    private function plain(mixed $value): string
    {
        $shown = $this->display($value);

        return is_bool($shown) ? ($shown ? 'Yes' : 'No') : (string) $shown;
    }

    private function authorized(string $key): AdminResource
    {
        $definition = $this->registry->find($key);
        Gate::authorize($definition->permission->value);

        return $definition;
    }

    private function form(AdminResource $definition, ?Model $row): Response
    {
        $fields = ($definition->fields)();
        $values = [];

        foreach ($fields as $field) {
            $values[$field->name] = $row === null ? $field->toArray()['default'] ?? ($field->type === 'relation' ? [] : null) : $this->formValue($row, $field);
        }

        return Inertia::render('admin/ResourceForm', [
            'resource' => ['key' => $definition->key, 'label' => $definition->label, 'singular' => $definition->singular, 'can_merge' => $definition->canMerge && $row !== null],
            'id' => $row?->getKey(),
            'title' => $row === null ? null : $this->title($row),
            'address' => $row === null || $definition->address === null ? null : ($definition->address)($row),
            'versions' => $row !== null && method_exists($row, 'versionList') ? $row->versionList() : [],
            'fields' => array_map(fn (Field $field) => $field->toArray(), $fields),
            'values' => $values,
            'mergeOptions' => $definition->canMerge && $row !== null
                ? $definition->model::query()->whereKeyNot($row->getKey())->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name'])->map(fn (Model $other) => ['value' => $other->getKey(), 'label' => $other->getAttribute('name')]) : [],
        ]);
    }

    private function save(Request $request, AdminResource $definition, Model $row): RedirectResponse
    {
        $fields = collect(($definition->fields)());
        $data = $request->validate($this->rules($fields, $row));
        $isNew = ! $row->exists;
        $attributes = [];

        foreach ($fields->where('type', '!=', 'relation') as $field) {
            if (array_key_exists($field->name, $data)) {
                $attributes[$field->name] = $this->storedValue($row, $field, $data[$field->name]);
            }
        }

        $row->fill($attributes);
        $problems = $definition->check === null ? [] : ($definition->check)($row);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        DB::transaction(function () use ($row, $fields, $data) {
            $row->save();

            foreach ($fields->where('type', 'relation') as $field) {
                $row->{$field->name}()->sync(collect((array) ($data[$field->name] ?? []))->mapWithKeys(fn ($id) => [$id => $field->pivotValues()]));
            }
        });

        if ($definition->saved !== null) {
            ($definition->saved)($row, $isNew);
        }

        $this->audit->record("{$definition->key}.".($isNew ? 'created' : 'updated'), $row, $this->title($row), $isNew ? null : array_keys($row->getChanges()));
        $this->options->flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::ucfirst($definition->singular).' saved.']);

        // Someone writing usually wants to look at the page and carry on.
        return $definition->address === null ? to_route('admin.resources.index', $definition->key) : to_route('admin.resources.edit', [$definition->key, $row->getKey()]);
    }

    /**
     * Unique columns are read from the database, so a duplicate is a form error
     * rather than a failed query.
     *
     * @param  Collection<int, Field>  $fields
     * @return array<string, mixed>
     */
    private function rules(Collection $fields, Model $row): array
    {
        $unique = collect(Schema::getIndexes($row->getTable()))->filter(fn (array $index) => $index['unique'] && ! $index['primary'] && count($index['columns']) === 1)->pluck('columns')->flatten();
        $rules = [];

        foreach ($fields as $field) {
            $rules[$field->name] = $field->validation();

            if ($unique->contains($field->name)) {
                $rules[$field->name][] = Rule::unique($row->getTable(), $field->name)->ignore($row);
            }

            if ($field->type === 'relation') {
                $rules["{$field->name}.*"] = [Rule::in($field->allowedValues())];
            } elseif ($field->allowedValues() !== null) {
                $rules[$field->name][] = Rule::in($field->allowedValues());
            }
        }

        return $rules;
    }

    private function storedValue(Model $row, Field $field, mixed $value): mixed
    {
        if ($value === null) {
            $column = collect(Schema::getColumns($row->getTable()))->firstWhere('name', $field->name);

            return match (true) {
                $column === null || $column['nullable'] || $field->name === 'slug' => null,
                default => trim((string) $column['default'], "'"),
            };
        }

        return match ($field->type) {
            'money' => Money::fromRand($value),
            'datetime' => CarbonImmutable::parse($value, config('therapista.timezone'))->utc(),
            default => $value,
        };
    }

    private function formValue(Model $row, Field $field): mixed
    {
        if ($field->type === 'relation') {
            return $row->{$field->name}()->pluck($row->{$field->name}()->getRelated()->getQualifiedKeyName());
        }

        $value = $row->getAttribute($field->name);

        return match (true) {
            $value === null => null,
            $field->type === 'money' => $value / 100,
            $value instanceof BackedEnum => $value->value,
            $field->type === 'date' => CarbonImmutable::parse($value)->format('Y-m-d'),
            $field->type === 'datetime' => CarbonImmutable::parse($value)->setTimezone(config('therapista.timezone'))->format('Y-m-d\TH:i'),
            default => $value,
        };
    }

    private function display(mixed $value): string|bool|null
    {
        return match (true) {
            is_bool($value), $value === null => $value,
            is_array($value) => implode(', ', $value),
            $value instanceof BackedEnum => method_exists($value, 'label') ? $value->label() : (string) $value->value,
            $value instanceof DateTimeInterface => CarbonImmutable::parse($value)->setTimezone(config('therapista.timezone'))->format('j M Y'),
            default => Str::limit((string) $value, 90),
        };
    }

    private function title(Model $row): string
    {
        foreach (['name', 'title', 'question', 'code', 'alias', 'path', 'from_path', 'email'] as $attribute) {
            if (filled($row->getAttribute($attribute))) {
                return Str::limit((string) $row->getAttribute($attribute), 120);
            }
        }

        return "#{$row->getKey()}";
    }
}
