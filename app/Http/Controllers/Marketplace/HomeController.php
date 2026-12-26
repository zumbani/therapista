<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\ArticlePlacement;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticlePresenter;
use App\Http\Presenters\KnowledgePresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Discipline;
use App\Models\Faq;
use App\Models\MedicalScheme;
use App\Models\Province;
use App\Models\Therapist;
use App\Services\Articles\ArticleLibrary;
use App\Services\BotCheck;
use App\Services\Search\SearchOptions;
use App\Services\Search\TherapistSearchService;
use App\Services\SeoService;
use App\Services\SiteContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(TherapistSearchService $search, TherapistPresenter $presenter, ArticlePresenter $articles, SearchOptions $options, SeoService $seo, SiteContent $siteContent, BotCheck $botCheck, ArticleLibrary $library, KnowledgePresenter $knowledge): Response
    {
        // Shared by every visitor and cheap to be five minutes behind.
        $content = Cache::remember('homepage', now()->addMinutes(5), fn () => [
            'popularCategories' => Category::public()->where('is_popular', true)->orderBy('sort_order')->get(['name', 'slug', 'icon', 'description'])->toArray(),
            'specialisations' => Category::public()->withCount(['therapists' => fn (Builder $q) => $q->where('is_listed', true)])
                ->orderByDesc('therapists_count')->orderBy('name')->limit(24)->get()->map->only(['name', 'slug', 'therapists_count'])->all(),
            'disciplines' => Discipline::where('is_active', true)->orderBy('sort_order')->get(['plural_name', 'slug', 'group', 'description'])->toArray(),
            'provinces' => Province::where('is_active', true)->orderBy('sort_order')->get()->map(fn (Province $province) => [
                'name' => $province->name, 'slug' => $province->slug,
                'count' => Therapist::listed()->whereHas('locations', fn (Builder $q) => $q->where('province_id', $province->id)->where('is_active', true))->count(),
            ])->all(),
            'schemes' => MedicalScheme::where('is_active', true)->where('is_popular', true)->orderBy('sort_order')->get(['short_name', 'slug'])->toArray(),
            'online' => $this->cards($presenter, Therapist::listed()->where('offers_online', true)),
            'inPerson' => $this->cards($presenter, Therapist::listed()->where('offers_in_person', true)),
            'medicalAid' => $this->cards($presenter, Therapist::listed()->where('medical_aid_acceptance', '!=', 'no')->has('medicalSchemes')),
            'faqs' => Faq::where('is_active', true)->where('audience', 'clients')->orderBy('sort_order')->get(['question', 'answer'])->toArray(),
            'articles' => BlogPost::published()->with(['category', 'therapist'])->latest('published_at')->limit(3)->get()->map($articles->card(...))->all(),
            'knowledge' => $knowledge->cards($library->placed(ArticlePlacement::Homepage, 3)),
        ]);

        $wording = $siteContent->for('home');

        return Inertia::render('marketplace/Home', [
            ...$content,
            'categories' => $options->all()['categories'],
            'content' => $wording,
            'challenge' => $botCheck->challenge(),
            'featured' => $search->featured('homepage', limit: 4)->map(fn (Therapist $therapist) => $presenter->card($therapist)),
            'seo' => $seo->edited(
                $wording,
                route('home'),
                schema: [
                    ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Therapista', 'url' => route('home')],
                    $seo->faqSchema($content['faqs']),
                ],
            ),
        ]);
    }

    /**
     * Four complete profiles, in an order that changes every day so that everyone gets a turn.
     *
     * @param  Builder<Therapist>  $query
     * @return array<int, mixed>
     */
    private function cards(TherapistPresenter $presenter, Builder $query): array
    {
        return $query->with(TherapistSearchService::CARD_RELATIONS)
            ->orderByDesc('profile_score')->orderByRaw('CRC32(CONCAT(id, ?))', [now()->format('Ymd')])->limit(4)->get()
            ->map(fn (Therapist $therapist) => $presenter->card($therapist))->all();
    }
}
