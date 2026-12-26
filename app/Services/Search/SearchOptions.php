<?php

namespace App\Services\Search;

use App\Models\Category;
use App\Models\CategoryType;
use App\Models\ClientPopulation;
use App\Models\Discipline;
use App\Models\Language;
use App\Models\MedicalScheme;
use App\Models\ProfessionalAuthority;
use App\Models\Province;
use App\Support\RichText;
use Illuminate\Support\Facades\Cache;

/** The lists behind the filters and selectors. Admin edits clear the cache. */
class SearchOptions
{
    private const CACHE_KEY = 'search-options';

    /** @return array<string, array<int, array<string, mixed>>> */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), fn () => [
            'categories' => $this->categories(),
            'disciplines' => Discipline::where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (Discipline $row) => ['value' => $row->slug, 'label' => $row->plural_name, 'group' => $row->group])->all(),
            'languages' => Language::orderBy('sort_order')->get()->map(fn (Language $row) => ['value' => $row->slug, 'label' => $row->name])->all(),
            'populations' => ClientPopulation::orderBy('sort_order')->get()
                ->map(fn (ClientPopulation $row) => ['value' => $row->slug, 'label' => $row->name.($row->age_range ? " ({$row->age_range})" : ''), 'kind' => $row->kind])->all(),
            'provinces' => Province::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Province $row) => ['value' => $row->slug, 'label' => $row->name])->all(),
            'authorities' => ProfessionalAuthority::where('is_active', true)->where('is_statutory', true)->orderBy('abbreviation')->get()
                ->map(fn (ProfessionalAuthority $row) => ['value' => $row->abbreviation, 'label' => "{$row->abbreviation} registered"])->all(),
            'schemes' => MedicalScheme::where('is_active', true)->with(['aliases', 'plans' => fn ($query) => $query->where('is_active', true)])
                ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('short_name')->get()
                ->map(fn (MedicalScheme $row) => [
                    'value' => $row->slug, 'label' => $row->short_name,
                    'keywords' => $row->aliases->pluck('alias')->push($row->name)->implode(' '),
                    'group' => $row->is_popular ? 'Most searched' : ($row->membership_type === 'open' ? 'Other open schemes' : 'Restricted schemes'),
                    'plans' => $row->plans->map(fn ($plan) => ['value' => (string) $plan->id, 'label' => $plan->name, 'group' => $plan->series])->all(),
                ])->all(),
        ]);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('homepage');
    }

    /** @return list<array<string, mixed>> */
    private function categories(): array
    {
        return array_values(CategoryType::orderBy('sort_order')->with(['categories' => fn ($query) => $query->where('is_active', true)->where('is_searchable', true)->orderBy('name')])->get()
            ->flatMap(fn (CategoryType $type) => $type->categories->map(fn (Category $category) => [
                'value' => $category->slug, 'label' => $category->name, 'group' => $type->name, 'description' => RichText::plain($category->description),
            ]))->unique('value')->all());
    }
}
