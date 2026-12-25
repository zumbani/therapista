<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/** Administrator-editable settings, with defaults from config/therapista.php. */
class Settings
{
    private const CACHE_KEY = 'system-settings';

    public function get(string $key): string|int|bool
    {
        $definition = config('therapista.settings')[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
        $value = $this->stored()[$key] ?? $definition['default'];

        return match ($definition['type']) {
            'integer' => (int) $value,
            'boolean' => (bool) $value,
            default => (string) $value,
        };
    }

    public function integer(string $key): int
    {
        return (int) $this->get($key);
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, config('therapista.settings'))) {
                SystemSetting::updateOrCreate(['key' => $key], ['value' => $value === null ? '' : (string) $value]);
            }
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, string|null> */
    private function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::pluck('value', 'key')->all());
    }
}
