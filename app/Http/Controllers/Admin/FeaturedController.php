<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\City;
use App\Models\FeaturedListing;
use App\Models\MedicalScheme;
use App\Models\Therapist;
use App\Services\AuditLogger;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Puts therapists in the labelled strip on the homepage, in search and on the pages built on it. */
class FeaturedController extends Controller
{
    private const DAYS = [7, 14, 30, 90, 180, 365];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $current = FeaturedListing::has('therapist')->with('therapist')->where('is_active', true)->where('ends_at', '>', now())->orderBy('ends_at')->get();
        $past = FeaturedListing::has('therapist')->with('therapist')->where(fn (Builder $q) => $q->where('is_active', false)->orWhere('ends_at', '<=', now()))->latest('ends_at')->limit(20)->get();
        $therapists = Therapist::listed()->with('disciplines')->orderBy('display_name')->get();
        $names = $this->targetNames($current->concat($past));
        $chosen = $request->integer('therapist');

        return Inertia::render('admin/Featured', [
            'current' => $current->map(fn (FeaturedListing $row) => $this->row($row, $names)),
            'past' => $past->map(fn (FeaturedListing $row) => $this->row($row, $names)),
            'therapists' => $therapists->map(fn (Therapist $row) => ['value' => $row->id, 'label' => $row->display_name, 'description' => $row->primaryDiscipline()?->name]),
            'chosen' => $therapists->contains('id', $chosen) ? $chosen : null,
            'placements' => collect(FeaturedListing::PLACEMENTS)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'targets' => [
                'category' => $this->options(Category::public()->orderBy('name')->get(['id', 'name'])),
                'location' => $this->options(City::where('is_active', true)->orderBy('name')->get(['id', 'name'])),
                'medical_aid' => $this->options(MedicalScheme::where('is_active', true)->orderBy('name')->get(['id', 'name'])),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $timezone = config('therapista.timezone');
        $today = CarbonImmutable::now($timezone);
        $data = $request->validate([
            'therapist_id' => ['required', Rule::exists('therapists', 'id')->where('is_listed', true)],
            'placement' => ['required', Rule::in(array_keys(FeaturedListing::PLACEMENTS))],
            'target_id' => ['nullable', 'integer', Rule::requiredIf(fn () => isset(FeaturedListing::TARGETS[$request->string('placement')->toString()]))],
            'days' => ['required', Rule::in(self::DAYS)],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->format('Y-m-d')],
            'price' => ['nullable', 'numeric', 'between:0,1000000'],
        ], [
            'therapist_id.required' => 'Choose a therapist.',
            'therapist_id.exists' => 'Only a listed therapist can be featured.',
            'target_id.required' => 'Choose which page.',
            'starts_on.after_or_equal' => 'Choose today or a later day.',
        ]);
        $target = FeaturedListing::TARGETS[$data['placement']] ?? null;

        if ($target !== null && $target::query()->whereKey($data['target_id'])->doesntExist()) {
            throw ValidationException::withMessages(['target_id' => 'Choose which page.']);
        }

        // A later day starts at midnight in South Africa. Today starts at once.
        $starts = ($data['starts_on'] ?? null) === null || $data['starts_on'] === $today->format('Y-m-d') ? $today->utc() : CarbonImmutable::parse($data['starts_on'], $timezone)->utc();
        $place = ['therapist_id' => $data['therapist_id'], 'placement' => $data['placement'], 'target_id' => $target === null ? null : $data['target_id']];
        $existing = FeaturedListing::where($place)->where('is_active', true)->where('ends_at', '>', $starts)->orderByDesc('ends_at')->first();

        if ($existing !== null) {
            throw ValidationException::withMessages(['therapist_id' => 'Already featured there until '.$this->date($existing->ends_at).'. Add time to that one instead.']);
        }

        $row = FeaturedListing::create([...$place, 'starts_at' => $starts, 'ends_at' => $starts->addDays((int) $data['days']), 'price_cents' => Money::fromRand($data['price'] ?? 0), 'is_active' => true]);

        return $this->done($row, 'created', "{$row->therapist->display_name} is ".($starts->isFuture() ? 'booked to be featured.' : 'now featured.'));
    }

    public function extend(Request $request, FeaturedListing $listing): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        abort_unless($listing->is_active && $listing->ends_at->isFuture(), 404);
        $days = (int) $request->validate(['days' => ['required', Rule::in(self::DAYS)]])['days'];
        $listing->update(['ends_at' => $listing->ends_at->addDays($days)]);

        return $this->done($listing, 'extended', 'Featured until '.$this->date($listing->ends_at).'.');
    }

    /** Ends it now. The record stays, because reports count what was charged. */
    public function stop(FeaturedListing $listing): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $listing->update(['is_active' => false]);

        return $this->done($listing, 'stopped', "{$listing->therapist->display_name} is no longer featured there.");
    }

    private function done(FeaturedListing $row, string $event, string $message): RedirectResponse
    {
        $this->audit->record("featured.{$event}", $row, $row->therapist->display_name.', '.FeaturedListing::PLACEMENTS[$row->placement]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * @param  array<string, array<int, string>>  $names
     * @return array<string, mixed>
     */
    private function row(FeaturedListing $row, array $names): array
    {
        $therapist = $row->therapist;
        [$state, $label] = match (true) {
            ! $row->is_active => ['stopped', 'Stopped'],
            $row->ends_at->isPast() => ['ended', 'Ended'],
            ! $therapist->is_listed => ['suspended', 'Hidden, not listed'],
            $row->starts_at->isFuture() => ['waiting', 'Starts later'],
            default => ['active', 'Showing now'],
        };

        return [
            'id' => $row->id, 'state' => $state, 'state_label' => $label,
            'therapist' => ['id' => $therapist->id, 'name' => $therapist->display_name, 'photo' => $therapist->photoUrl()],
            'place' => FeaturedListing::PLACEMENTS[$row->placement], 'target' => $names[$row->placement][$row->target_id] ?? null,
            'from' => $this->date($row->starts_at), 'until' => $this->date($row->ends_at),
            'days_left' => $row->starts_at->isFuture() ? null : max(0, (int) ceil(now()->diffInDays($row->ends_at))),
            'price' => $row->price_cents === 0 ? null : Money::format($row->price_cents),
        ];
    }

    /**
     * @param  Collection<int, FeaturedListing>  $rows
     * @return array<string, array<int, string>>
     */
    private function targetNames(Collection $rows): array
    {
        $names = [];

        foreach (FeaturedListing::TARGETS as $placement => $model) {
            $names[$placement] = $model::query()->whereKey($rows->where('placement', $placement)->pluck('target_id'))->pluck('name', 'id')->all();
        }

        return $names;
    }

    /**
     * @param  Collection<int, covariant Category|City|MedicalScheme>  $rows
     * @return list<array{value: int, label: string}>
     */
    private function options(Collection $rows): array
    {
        return array_values($rows->map(fn (Category|City|MedicalScheme $row) => ['value' => $row->id, 'label' => $row->name])->all());
    }

    private function date(\DateTimeInterface $at): string
    {
        return CarbonImmutable::parse($at)->setTimezone(config('therapista.timezone'))->format('j M Y');
    }
}
