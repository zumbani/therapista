<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryType;
use App\Models\Faq;
use App\Models\MedicalScheme;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use App\Services\SeoService;
use App\Support\Money;
use Inertia\Inertia;
use Inertia\Response;

class DirectoryController extends Controller
{
    public function __construct(private readonly SeoService $seo) {}

    public function specialisations(): Response
    {
        return Inertia::render('marketplace/Specialisations', [
            'groups' => CategoryType::orderBy('sort_order')->with(['categories' => fn ($query) => $query->where('is_active', true)->where('is_searchable', true)->orderBy('name')])->get()
                ->map(fn (CategoryType $type) => [
                    'name' => $type->name, 'description' => $type->description,
                    'items' => $type->categories->map(fn (Category $category) => $category->only(['name', 'slug', 'description', 'icon']))->values(),
                ]),
            'seo' => $this->seo->page('Therapy Specialisations | Therapista', 'Browse every concern, therapy approach and client group covered by practitioners on Therapista, from anxiety and trauma to CBT, EMDR and play therapy.',
                breadcrumbs: [['name' => 'Home', 'url' => route('home')], ['name' => 'Specialisations', 'url' => route('specialisations.index')]]),
        ]);
    }

    public function medicalAid(): Response
    {
        return Inertia::render('marketplace/MedicalAid', [
            'schemes' => MedicalScheme::where('is_active', true)->with(['administrator', 'plans' => fn ($query) => $query->where('is_active', true)])
                ->withCount(['plans as active_plans' => fn ($query) => $query->where('is_active', true)])
                ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('short_name')->get()->map(fn (MedicalScheme $scheme) => [
                    'name' => $scheme->name, 'short_name' => $scheme->short_name, 'slug' => $scheme->slug, 'membership' => $scheme->membership_type,
                    'administrator' => $scheme->administrator?->name, 'popular' => $scheme->is_popular,
                    'plans' => $scheme->plans->map(fn ($plan) => ['value' => (string) $plan->id, 'label' => $plan->name, 'group' => $plan->series]),
                ]),
            'seo' => $this->seo->page('Therapists That Accept Your Medical Aid | Therapista', 'Search for therapists by medical scheme and plan, including Discovery Health, Bonitas, GEMS, Momentum, Bestmed, Medihelp, Medshield and Fedhealth.',
                breadcrumbs: [['name' => 'Home', 'url' => route('home')], ['name' => 'Medical aid', 'url' => route('medical-aid.index')]]),
        ]);
    }

    public function join(): Response
    {
        $faqs = Faq::where('is_active', true)->where('audience', 'therapists')->orderBy('sort_order')->get(['question', 'answer'])->toArray();

        return Inertia::render('marketplace/Join', [
            'plans' => self::plans(),
            'faqs' => $faqs,
            'seo' => $this->seo->page('List Your Practice on Therapista', 'Create a professional profile, choose the medical aid plans you accept and receive enquiries or online bookings. No commission on your consultations.',
                schema: [$this->seo->faqSchema($faqs)]),
        ]);
    }

    /** @return array{plans: list<array<string, mixed>>, features: list<array<string, mixed>>} The comparison table, straight from the plan settings. */
    public static function plans(): array
    {
        $plans = SubscriptionPlan::where('is_active', true)->where('is_public', true)->orderBy('rank')->with('features')->get();

        return [
            'plans' => array_values($plans->map(fn (SubscriptionPlan $plan) => [
                'key' => $plan->key, 'name' => $plan->name, 'tagline' => $plan->tagline, 'trial_days' => $plan->trial_days, 'rank' => $plan->rank,
                'monthly' => Money::format($plan->monthly_cents), 'annual' => Money::format($plan->annual_cents),
                'annual_saving' => Money::format(max(0, $plan->monthly_cents * 12 - $plan->annual_cents)),
            ])->all()),
            'features' => array_values(SubscriptionFeature::where('is_visible', true)->orderBy('sort_order')->get()->map(fn (SubscriptionFeature $feature) => [
                'name' => $feature->name, 'description' => $feature->description,
                'values' => $plans->mapWithKeys(function (SubscriptionPlan $plan) use ($feature) {
                    $pivot = $plan->features->firstWhere('id', $feature->id)?->pivot;
                    $enabled = (bool) $pivot?->getAttribute('is_enabled');

                    return [$plan->key => ! $enabled ? false : ($feature->type === 'limit' ? (string) ($pivot->getAttribute('limit_value') ?? 'Unlimited') : true)];
                }),
            ])->all()),
        ];
    }
}
