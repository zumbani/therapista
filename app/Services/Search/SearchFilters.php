<?php

namespace App\Services\Search;

use App\Enums\ConsultationMode;
use App\Models\Category;
use App\Models\City;
use App\Models\ClientPopulation;
use App\Models\Discipline;
use App\Models\Language;
use App\Models\MedicalScheme;
use App\Models\MedicalSchemePlan;
use App\Models\ProfessionalAuthority;
use App\Models\Province;
use App\Models\Suburb;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * A search as the person expressed it, resolved from readable URL parameters.
 * Unknown slugs are dropped rather than failing, since links get old.
 */
final class SearchFilters
{
    public const SORTS = ['relevance', 'nearest', 'fee_low', 'fee_high', 'newest', 'verified', 'available'];

    public ?string $name = null;

    /** @var Collection<int, Discipline> */
    public Collection $disciplines;

    /** @var Collection<int, Category> */
    public Collection $categories;

    /** @var Collection<int, Language> */
    public Collection $languages;

    /** @var Collection<int, ClientPopulation> */
    public Collection $populations;

    public ?Province $province = null;

    public ?City $city = null;

    public ?Suburb $suburb = null;

    public ?int $radiusKm = null;

    /** "both" means the therapist offers online and face-to-face. */
    public ?string $mode = null;

    public bool $acceptsMedicalAid = false;

    public ?MedicalScheme $scheme = null;

    public ?MedicalSchemePlan $plan = null;

    public ?ProfessionalAuthority $authority = null;

    public ?string $gender = null;

    public ?int $minFeeCents = null;

    public ?int $maxFeeCents = null;

    public bool $acceptingClients = false;

    public bool $verified = false;

    public bool $bookable = false;

    public ?string $available = null;

    public string $sort = 'relevance';

    public function __construct()
    {
        $this->disciplines = collect();
        $this->categories = collect();
        $this->languages = collect();
        $this->populations = collect();
    }

    /** @param array<string, mixed> $input */
    public static function from(array $input): self
    {
        $filters = new self;
        $text = fn (string $key): ?string => is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;
        $list = fn (string $key): array => array_slice(array_values(array_filter(is_array($input[$key] ?? null)
            ? array_filter($input[$key], is_string(...)) : explode(',', (string) $text($key)))), 0, 15);
        $flag = fn (string $key): bool => filter_var($text($key) ?? ($input[$key] ?? false), FILTER_VALIDATE_BOOL);

        $filters->name = $text('name') === null ? null : mb_substr($text('name'), 0, 80);
        $filters->disciplines = Discipline::where('is_active', true)->whereIn('slug', $list('discipline'))->get()->toBase();
        $filters->categories = Category::public()->whereIn('slug', $list('specialisation'))->get()->toBase();
        $filters->languages = Language::whereIn('slug', $list('language'))->get()->toBase();
        $filters->populations = ClientPopulation::whereIn('slug', $list('for'))->get()->toBase();

        $filters->suburb = $text('suburb') ? Suburb::with('city.province')->where('slug', $text('suburb'))->first() : null;
        $filters->city = $filters->suburb->city ?? ($text('city') ? City::with('province')->where('slug', $text('city'))->first() : null);
        $filters->province = $filters->city->province ?? ($text('province') ? Province::where('slug', $text('province'))->first() : null);
        $filters->radiusKm = in_array((int) $text('radius'), [5, 10, 25, 50, 100], true) ? (int) $text('radius') : null;

        $filters->mode = in_array($text('mode'), [...ConsultationMode::values(), 'both'], true) ? $text('mode') : null;

        $filters->plan = $text('plan') ? MedicalSchemePlan::with('scheme')->where('is_active', true)->find((int) $text('plan')) : null;
        $filters->scheme = $filters->plan->scheme ?? ($text('scheme') ? MedicalScheme::where('is_active', true)->where('slug', $text('scheme'))->first() : null);
        $filters->acceptsMedicalAid = $flag('medical_aid') || $filters->scheme !== null;

        $filters->authority = $text('registered_with') ? ProfessionalAuthority::where('abbreviation', $text('registered_with'))->first() : null;
        $filters->gender = in_array($text('gender'), ['female', 'male', 'non_binary'], true) ? $text('gender') : null;
        $filters->minFeeCents = is_numeric($text('min_fee')) ? max(0, Money::fromRand($text('min_fee'))) : null;
        $filters->maxFeeCents = is_numeric($text('max_fee')) ? max(0, Money::fromRand($text('max_fee'))) : null;
        $filters->acceptingClients = $flag('accepting');
        $filters->verified = $flag('verified');
        $filters->bookable = $flag('bookable');
        $filters->available = in_array($text('available'), ['today', 'week'], true) ? $text('available') : null;

        $sort = (string) $text('sort');
        $filters->sort = in_array($sort, self::SORTS, true) ? $sort : 'relevance';

        if ($filters->sort === 'nearest' && $filters->origin() === null) {
            $filters->sort = 'relevance';
        }

        return $filters;
    }

    /** @return array{latitude: float, longitude: float}|null */
    public function origin(): ?array
    {
        foreach ([$this->suburb, $this->city] as $place) {
            if ($place?->latitude !== null && $place->longitude !== null) {
                return ['latitude' => $place->latitude, 'longitude' => $place->longitude];
            }
        }

        return null;
    }

    /** Online sessions reach the whole country, so an online search ignores place. */
    public function usesLocation(): bool
    {
        return $this->province !== null && $this->mode !== ConsultationMode::Online->value;
    }

    /** @return array<string, mixed> The same search as URL parameters. */
    public function toQuery(): array
    {
        return array_filter([
            'name' => $this->name,
            'discipline' => $this->disciplines->pluck('slug')->implode(','),
            'specialisation' => $this->categories->pluck('slug')->implode(','),
            'language' => $this->languages->pluck('slug')->implode(','),
            'for' => $this->populations->pluck('slug')->implode(','),
            'province' => $this->province?->slug,
            'city' => $this->city?->slug,
            'suburb' => $this->suburb?->slug,
            'radius' => $this->radiusKm,
            'mode' => $this->mode,
            'medical_aid' => $this->acceptsMedicalAid && $this->scheme === null ? '1' : null,
            'scheme' => $this->scheme?->slug,
            'plan' => $this->plan?->id,
            'registered_with' => $this->authority?->abbreviation,
            'gender' => $this->gender,
            'min_fee' => $this->minFeeCents === null ? null : (string) ($this->minFeeCents / 100),
            'max_fee' => $this->maxFeeCents === null ? null : (string) ($this->maxFeeCents / 100),
            'accepting' => $this->acceptingClients ? '1' : null,
            'verified' => $this->verified ? '1' : null,
            'bookable' => $this->bookable ? '1' : null,
            'available' => $this->available,
            'sort' => $this->sort === 'relevance' ? null : $this->sort,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /** @return array<string, list<string>> What to count in the anonymous search statistics. */
    public function statistics(): array
    {
        return array_filter([
            'specialisation' => array_values($this->categories->pluck('name')->all()),
            'discipline' => array_values($this->disciplines->pluck('name')->all()),
            'medical_scheme' => $this->scheme ? [$this->scheme->name] : [],
            'medical_plan' => $this->plan ? ["{$this->plan->scheme->short_name}: {$this->plan->name}"] : [],
            'province' => $this->province ? [$this->province->name] : [],
            'city' => $this->city ? [$this->city->name] : [],
            'mode' => $this->mode ? [$this->mode] : [],
        ]);
    }
}
