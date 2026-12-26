<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\Therapist;
use App\Services\SeoService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

class SitemapController extends Controller
{
    public function __invoke(SeoService $seo): Response
    {
        $xml = Cache::remember('sitemap', now()->addHour(), fn () => view('sitemap', ['urls' => $this->urls($seo)])->render());

        return response($xml, headers: ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /practice', 'Disallow: /account', 'Disallow: /settings', 'Disallow: /bookings', 'Disallow: /compare', 'Disallow: /api', '', 'Sitemap: '.route('sitemap')]
            // Test copies of the site must never compete with the real one.
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", headers: ['Content-Type' => 'text/plain']);
    }

    /** @return list<array{loc: string, lastmod: string|null}> Only pages that are allowed to be indexed. */
    private function urls(SeoService $seo): array
    {
        $urls = [];
        $add = function (string $loc, mixed $date = null) use (&$urls): void {
            $urls[] = ['loc' => $loc, 'lastmod' => $date === null ? null : Carbon::parse($date)->format('Y-m-d')];
        };

        foreach (['home', 'therapists.index', 'specialisations.index', 'medical-aid.index', 'join', 'match', 'resources.index', 'articles.index', 'contribute', 'contact'] as $name) {
            $add(route($name));
        }

        foreach (Therapist::listed()->get(['slug', 'updated_at']) as $therapist) {
            $add((string) $therapist->profileUrl(), $therapist->updated_at);
        }

        foreach (BlogPost::published()->get(['slug', 'updated_at']) as $post) {
            $add(route('resources.show', $post), $post->updated_at);
        }

        $dates = [];

        foreach (Article::live()->with(['therapist:id,slug', 'category:id,slug,is_active', 'subcategory:id,slug,is_active'])->get(['articles.id', 'slug', 'therapist_id', 'category_id', 'subcategory_id', 'published_at', 'content_updated_at']) as $article) {
            $changed = max($article->published_at, $article->content_updated_at);
            $add($article->url(), $changed);

            // Pages that list articles are as new as the newest article on them, and left out while they are empty.
            foreach ([$article->category, $article->category?->is_active ? $article->subcategory : null] as $category) {
                if ($category?->is_active) {
                    $dates[route('articles.show', $category->slug)] = max($dates[route('articles.show', $category->slug)] ?? null, $changed);
                }
            }

            $author = route('articles.author', $article->therapist);
            $dates[$author] = max($dates[$author] ?? null, $changed);
        }

        array_map($add, array_keys($dates), $dates);

        foreach (CmsPage::published()->get(['slug', 'updated_at']) as $page) {
            $add(url($page->slug), $page->updated_at);
        }

        $listed = DB::table('therapists')->where('is_listed', true)->whereNull('deleted_at');
        $places = DB::table('practice_locations')->where('practice_locations.is_active', true)->whereNull('practice_locations.deleted_at')
            ->joinSub($listed->clone()->select('id'), 'listed', 'listed.id', '=', 'practice_locations.therapist_id')
            ->join('cities', 'cities.id', '=', 'practice_locations.city_id')->join('provinces', 'provinces.id', '=', 'practice_locations.province_id');
        $count = 'COUNT(DISTINCT practice_locations.therapist_id) total';

        $groups = [
            [$places->clone()->groupBy('provinces.slug')->selectRaw("provinces.slug a, {$count}"), fn (stdClass $row) => route('locations.show', $row->a)],
            [$places->clone()->groupBy('provinces.slug', 'cities.slug')->selectRaw("provinces.slug a, cities.slug b, {$count}"), fn (stdClass $row) => route('locations.show', [$row->a, $row->b])],
            [$places->clone()->join('therapist_category', 'therapist_category.therapist_id', '=', 'practice_locations.therapist_id')->join('categories', 'categories.id', '=', 'therapist_category.category_id')
                ->where('categories.is_active', true)->where('categories.is_searchable', true)
                ->groupBy('categories.slug', 'cities.slug')->selectRaw("categories.slug a, cities.slug b, {$count}"), fn (stdClass $row) => route('specialisations.show', [$row->a, $row->b])],
            [$places->clone()->join('therapist_disciplines', 'therapist_disciplines.therapist_id', '=', 'practice_locations.therapist_id')->join('disciplines', 'disciplines.id', '=', 'therapist_disciplines.discipline_id')
                ->groupBy('disciplines.slug', 'cities.slug')->selectRaw("disciplines.slug a, cities.slug b, {$count}"), fn (stdClass $row) => route('disciplines.show', [$row->a, $row->b])],
            [DB::table('therapist_category')->joinSub($listed->clone()->select('id'), 'listed', 'listed.id', '=', 'therapist_category.therapist_id')->join('categories', 'categories.id', '=', 'therapist_category.category_id')
                ->where('categories.is_active', true)->where('categories.is_searchable', true)->groupBy('categories.slug')->selectRaw('categories.slug a, COUNT(*) total'), fn (stdClass $row) => route('specialisations.show', $row->a)],
            [DB::table('therapist_disciplines')->joinSub($listed->clone()->select('id'), 'listed', 'listed.id', '=', 'therapist_disciplines.therapist_id')->join('disciplines', 'disciplines.id', '=', 'therapist_disciplines.discipline_id')
                ->groupBy('disciplines.slug')->selectRaw('disciplines.slug a, COUNT(*) total'), fn (stdClass $row) => route('disciplines.show', $row->a)],
            [DB::table('therapist_medical_schemes')->joinSub($listed->clone()->where('medical_aid_acceptance', '!=', 'no')->select('id'), 'listed', 'listed.id', '=', 'therapist_medical_schemes.therapist_id')->join('medical_schemes', 'medical_schemes.id', '=', 'therapist_medical_schemes.medical_scheme_id')
                ->where('medical_schemes.is_active', true)->groupBy('medical_schemes.slug')->selectRaw('medical_schemes.slug a, COUNT(*) total'), fn (stdClass $row) => route('medical-aid.show', $row->a)],
        ];

        foreach ($groups as [$query, $url]) {
            foreach ($query->get() as $row) {
                if ($seo->hasEnoughInventory((int) $row->total)) {
                    $add($url($row));
                }
            }
        }

        if ($seo->hasEnoughInventory($listed->clone()->where('offers_online', true)->count())) {
            $add(route('online'));
        }

        if ($seo->hasEnoughInventory($listed->clone()->where('offers_in_person', true)->count())) {
            $add(route('in-person'));
        }

        return $urls;
    }
}
