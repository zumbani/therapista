<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticlePresenter;
use App\Http\Presenters\TherapistPresenter;
use App\Models\Category;
use App\Models\CategoryFaq;
use App\Models\City;
use App\Models\Discipline;
use App\Models\MediaFile;
use App\Models\MedicalScheme;
use App\Models\Province;
use App\Models\Suburb;
use App\Models\Therapist;
use App\Services\AnalyticsService;
use App\Services\Search\LocationSearch;
use App\Services\Search\SearchFilters;
use App\Services\Search\SearchOptions;
use App\Services\Search\TherapistSearchService;
use App\Services\SeoService;
use App\Services\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The search page, and the landing pages that are a search with an introduction. */
class SearchController extends Controller
{
    public function __construct(
        private readonly TherapistSearchService $search,
        private readonly TherapistPresenter $presenter,
        private readonly SearchOptions $options,
        private readonly SeoService $seo, private readonly SiteContent $content,
        private readonly AnalyticsService $analytics,
    ) {}

    public function index(Request $request): Response
    {
        $filters = SearchFilters::from($request->query());
        $content = $this->content->for('search');

        return $this->page($request, $filters, $this->seo->edited(
            $content,
            route('therapists.index'),
            // Filter combinations are endless, so only the bare page is indexed.
            index: $filters->toQuery() === [] && $request->integer('page', 1) === 1,
        ), ['heading' => $content['text']['intro']['heading'], 'intro' => ArticlePresenter::html($content['text']['intro']['text']), 'faqs' => []]);
    }

    public function specialisation(Request $request, Category $category, ?City $city = null): Response
    {
        if ($category->mergedInto !== null) {
            abort(redirect()->route('specialisations.show', $category->mergedInto, 301));
        }

        abort_unless($category->is_active && $category->is_searchable, 404);

        return $this->landing($request, ['specialisation' => $category->slug, 'city' => $city?->slug],
            heading: "{$category->name} therapists".$this->in($city),
            intro: $category->landing_content ?: $category->description,
            title: $category->seo_title, description: $category->seo_description ?: $category->description,
            crumbs: [['Specialisations', route('specialisations.index')], [$category->name, route('specialisations.show', $category)], ...($city ? [[$city->name, url()->current()]] : [])],
            faqs: array_values($category->faqs()->get()->map(fn (CategoryFaq $faq) => ['question' => $faq->question, 'answer' => $faq->answer])->all()),
            featured: ['category', $category->id], image: $category->image_path,
        );
    }

    public function discipline(Request $request, Discipline $discipline, ?City $city = null): Response
    {
        abort_unless($discipline->is_active, 404);

        return $this->landing($request, ['discipline' => $discipline->slug, 'city' => $city?->slug],
            heading: $discipline->plural_name.($city ? $this->in($city) : ' in South Africa'),
            intro: $discipline->description, description: $discipline->description,
            crumbs: [['Find a therapist', route('therapists.index')], [$discipline->plural_name, route('disciplines.show', $discipline)], ...($city ? [[$city->name, url()->current()]] : [])],
        );
    }

    public function location(Request $request, Province $province, ?City $city = null, ?Suburb $suburb = null): Response
    {
        abort_if($city !== null && $city->province_id !== $province->id, 404);
        abort_if($suburb !== null && $suburb->city_id !== $city?->id, 404);
        $place = $suburb ?? $city ?? $province;
        $crumbs = [['Find a therapist', route('therapists.index')], [$province->name, route('locations.show', $province)]];

        if ($city !== null) {
            $crumbs[] = [$city->name, route('locations.show', [$province, $city])];
        }

        if ($suburb !== null) {
            $crumbs[] = [$suburb->name, url()->current()];
        }

        return $this->landing($request, ['province' => $province->slug, 'city' => $city?->slug, 'suburb' => $suburb?->slug],
            heading: "Therapists in {$place->name}",
            intro: ($suburb === null ? $place->getAttribute('description') : null) ?? "Psychologists, counsellors, social workers and other practitioners with rooms in {$place->name}. Many also consult online.",
            crumbs: $crumbs,
            featured: ['location', $city->id ?? null],
        );
    }

    public function scheme(Request $request, MedicalScheme $scheme): Response
    {
        if ($scheme->mergedInto !== null) {
            abort(redirect()->route('medical-aid.show', $scheme->mergedInto, 301));
        }

        abort_unless($scheme->is_active, 404);

        return $this->landing($request, ['scheme' => $scheme->slug],
            heading: "Therapists accepting {$scheme->short_name}",
            intro: $scheme->description ?: "These practitioners say they accept {$scheme->name}. Choose your plan to see who has confirmed it, because accepting a scheme does not always mean accepting every plan or network.",
            crumbs: [['Medical aid', route('medical-aid.index')], [$scheme->short_name, url()->current()]],
            featured: ['medical_aid', $scheme->id],
        );
    }

    public function online(Request $request): Response
    {
        $content = $this->content->for('online')['text'];

        return $this->landing($request, ['mode' => 'online'],
            heading: $content['intro']['heading'], intro: $content['intro']['text'], title: $content['seo']['title'], description: $content['seo']['description'],
            crumbs: [['Online therapy', url()->current()]],
        );
    }

    public function inPerson(Request $request, ?City $city = null): Response
    {
        $content = $this->content->for('in_person')['text'];

        return $this->landing($request, ['mode' => 'in_person', 'city' => $city?->slug],
            heading: $city ? 'Face-to-face therapists'.$this->in($city) : $content['intro']['heading'], intro: $content['intro']['text'],
            title: $city ? null : $content['seo']['title'], description: $city ? null : $content['seo']['description'],
            crumbs: [['Face-to-face therapy', route('in-person')], ...($city ? [[$city->name, url()->current()]] : [])],
        );
    }

    public function suggestLocations(Request $request, LocationSearch $locations): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:60']]);

        return response()->json($locations->suggest($request->string('q')->toString()));
    }

    /**
     * @param  array<string, string|null>  $preset
     * @param  list<array{0: string, 1: string}>  $crumbs
     * @param  list<array{question: string, answer: string}>  $faqs
     * @param  array{0: string, 1: int|null}|null  $featured
     */
    private function landing(Request $request, array $preset, string $heading, ?string $intro, array $crumbs, ?string $title = null, ?string $description = null, array $faqs = [], ?array $featured = null, ?string $image = null): Response
    {
        $filters = SearchFilters::from([...$request->query(), ...array_filter($preset)]);
        $copy = $this->seo->landingCopy($request->path());
        $total = $this->search->count(SearchFilters::from(array_filter($preset)));
        $heading = $copy->heading ?? $heading;

        $seo = $this->seo->page(
            $copy->seo_title ?? $title ?? "{$heading} | Therapista",
            $copy->seo_description ?? $description ?? "{$heading}. Compare fees, medical aid, online and face-to-face options, and contact the practitioner directly.",
            url()->current(),
            index: $request->query() === [] && ! ($copy->force_noindex ?? false) && $this->seo->hasEnoughInventory($total),
            breadcrumbs: [['name' => 'Home', 'url' => route('home')], ...array_map(fn (array $crumb) => ['name' => $crumb[0], 'url' => $crumb[1]], $crumbs)],
            schema: $faqs === [] ? [] : [$this->seo->faqSchema($faqs)],
            image: MediaFile::url($image),
        );

        return $this->page($request, $filters, $seo, [
            'heading' => $heading,
            'intro' => ArticlePresenter::html($copy->intro ?? $intro),
            'faqs' => $faqs,
            'image' => MediaFile::url($image),
            'image_alt' => MediaFile::altFor($image),
        ], $featured);
    }

    /**
     * @param  array<string, mixed>  $seo
     * @param  array<string, mixed>|null  $landing
     * @param  array{0: string, 1: int|null}|null  $featured
     */
    private function page(Request $request, SearchFilters $filters, array $seo, ?array $landing = null, ?array $featured = null): Response
    {
        $results = $this->search->search($filters);

        if ($results->currentPage() === 1 && $filters->toQuery() !== []) {
            $this->analytics->recordSearch($filters->statistics());
        }

        return Inertia::render('marketplace/Search', [
            'landing' => $landing,
            'filters' => (object) $filters->toQuery(),
            'locationLabel' => $filters->suburb->name ?? $filters->city->name ?? $filters->province?->name,
            'locationIgnored' => $filters->province !== null && ! $filters->usesLocation(),
            'options' => fn () => $this->options->all(),
            'results' => $results->through(fn (Therapist $therapist) => $this->presenter->card($therapist, $filters)),
            'featured' => $results->currentPage() === 1
                ? $this->search->featured($featured[0] ?? 'search', $featured[1] ?? null, filters: $filters)->map(fn (Therapist $therapist) => $this->presenter->card($therapist, $filters)) : [],
            'favourites' => $request->user()?->favourites()->pluck('therapists.id') ?? [],
            'seo' => $seo,
        ]);
    }

    private function in(?City $city): string
    {
        return $city === null ? '' : " in {$city->name}";
    }
}
