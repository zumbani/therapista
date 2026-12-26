<?php

namespace App\Admin;

use App\Models\MediaFile;
use Closure;
use Illuminate\Validation\Rule;

/** One input on an admin form: how it looks, how it is checked and how it is stored. */
final class Field
{
    /** @var list<mixed> */
    private array $rules = ['nullable'];

    private ?string $help = null;

    private ?Closure $options = null;

    /** @var array<string, mixed> */
    private array $pivot = [];

    private mixed $default = null;

    private function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type,
    ) {}

    public static function text(string $name, string $label, int $max = 255): self
    {
        return (new self($name, $label, 'text'))->rules('nullable', 'string', "max:{$max}");
    }

    public static function area(string $name, string $label, int $max = 1000): self
    {
        return (new self($name, $label, 'textarea'))->rules('nullable', 'string', "max:{$max}");
    }

    /** Where formatting cannot be shown, such as search results. */
    public static function plain(string $name, string $label, int $max = 320): self
    {
        return (new self($name, $label, 'plain'))->rules('nullable', 'string', "max:{$max}");
    }

    public static function markdown(string $name, string $label): self
    {
        return (new self($name, $label, 'markdown'))->rules('nullable', 'string', 'max:100000');
    }

    /** A picture from the media library. */
    public static function image(string $name, string $label): self
    {
        return (new self($name, $label, 'image'))->rules('nullable', Rule::exists(MediaFile::class, 'path')->where('kind', 'image'));
    }

    public static function number(string $name, string $label, int $min = 0, int $max = 1000000): self
    {
        return (new self($name, $label, 'number'))->rules('nullable', 'numeric', "between:{$min},{$max}");
    }

    /** Typed in rand, stored in cents. */
    public static function money(string $name, string $label): self
    {
        return (new self($name, $label, 'money'))->rules('required', 'numeric', 'between:0,1000000');
    }

    public static function toggle(string $name, string $label, bool $default = true): self
    {
        $field = (new self($name, $label, 'toggle'))->rules('boolean');
        $field->default = $default;

        return $field;
    }

    public static function date(string $name, string $label): self
    {
        return (new self($name, $label, 'date'))->rules('nullable', 'date');
    }

    /** Local time on screen, UTC in the database. */
    public static function dateTime(string $name, string $label): self
    {
        return (new self($name, $label, 'datetime'))->rules('nullable', 'date');
    }

    /** @param Closure(): array<int, array{value: mixed, label: string}> $options */
    public static function select(string $name, string $label, Closure $options): self
    {
        $field = (new self($name, $label, 'select'))->rules('nullable');
        $field->options = $options;

        return $field;
    }

    /**
     * A many-to-many relation, edited as a list of ticks.
     *
     * @param  Closure(): array<int, array{value: mixed, label: string}>  $options
     * @param  array<string, mixed>  $pivot
     */
    public static function relation(string $name, string $label, Closure $options, array $pivot = []): self
    {
        $field = (new self($name, $label, 'relation'))->rules('array');
        $field->options = $options;
        $field->pivot = $pivot;

        return $field;
    }

    public function rules(mixed ...$rules): self
    {
        $this->rules = array_values($rules);

        return $this;
    }

    public function required(): self
    {
        $this->rules = ['required', ...array_filter($this->rules, fn ($rule) => $rule !== 'nullable' && $rule !== 'required')];

        return $this;
    }

    public function also(mixed ...$rules): self
    {
        array_push($this->rules, ...$rules);

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    /** @return list<mixed> */
    public function validation(): array
    {
        return $this->rules;
    }

    /** @return array<string, mixed> */
    public function pivotValues(): array
    {
        return $this->pivot;
    }

    /** @return list<mixed>|null */
    public function allowedValues(): ?array
    {
        return $this->options === null ? null : array_column(($this->options)(), 'value');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name, 'label' => $this->label, 'type' => $this->type, 'help' => $this->help,
            'required' => in_array('required', $this->rules, true), 'default' => $this->default,
            'options' => $this->options === null ? null : ($this->options)(),
        ];
    }
}
