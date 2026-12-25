<?php

namespace App\Services\Search;

use App\Models\City;
use App\Models\LocationAlias;
use App\Models\Province;
use App\Models\Suburb;
use Illuminate\Support\Collection;

/** Type-ahead over provinces, cities, suburbs and their other names. */
class LocationSearch
{
    /** @return list<array{label: string, detail: string, province: string, city: string|null, suburb: string|null, ids: array{province_id: int, city_id: int|null, suburb_id: int|null}}> */
    public function suggest(string $term, int $limit = 10): array
    {
        $like = addcslashes(trim($term), '%_\\').'%';
        $results = new Collection;

        foreach (LocationAlias::where('alias', 'like', $like)->with('locatable')->limit(5)->get() as $alias) {
            $results->push($this->present($alias->locatable, $alias->alias));
        }

        foreach (Province::where('is_active', true)->where('name', 'like', $like)->limit(3)->get() as $province) {
            $results->push($this->present($province));
        }

        foreach (City::with('province')->where('is_active', true)->where('name', 'like', $like)->orderByDesc('is_popular')->orderBy('name')->limit($limit)->get() as $city) {
            $results->push($this->present($city));
        }

        foreach (Suburb::with('city.province')->where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('postal_code', 'like', $like))
            ->orderBy('name')->limit($limit)->get() as $suburb) {
            $results->push($this->present($suburb));
        }

        return array_values($results->filter()->unique(fn (array $row) => $row['province'].$row['city'].$row['suburb'])->take($limit)->all());
    }

    /** @return array{label: string, detail: string, province: string, city: string|null, suburb: string|null, ids: array{province_id: int, city_id: int|null, suburb_id: int|null}}|null */
    private function present(mixed $place, ?string $alias = null): ?array
    {
        $name = fn (string $own) => $alias === null ? $own : "{$own} ({$alias})";

        return match (true) {
            $place instanceof Province => ['label' => $name($place->name), 'detail' => 'Province', 'province' => $place->slug, 'city' => null, 'suburb' => null, 'ids' => ['province_id' => $place->id, 'city_id' => null, 'suburb_id' => null]],
            $place instanceof City => ['label' => $name($place->name), 'detail' => $place->province->name, 'province' => $place->province->slug, 'city' => $place->slug, 'suburb' => null, 'ids' => ['province_id' => $place->province_id, 'city_id' => $place->id, 'suburb_id' => null]],
            $place instanceof Suburb => ['label' => $name($place->name), 'detail' => "{$place->city->name}, {$place->city->province->name}", 'province' => $place->city->province->slug, 'city' => $place->city->slug, 'suburb' => $place->slug, 'ids' => ['province_id' => $place->city->province_id, 'city_id' => $place->city_id, 'suburb_id' => $place->id]],
            default => null,
        };
    }
}
