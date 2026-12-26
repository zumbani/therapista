<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\ArticleDailyStat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Reading figures. Authors get their own articles only, and never what readers did with other practitioners. */
class ArticleReports
{
    private const AUTHOR = ['views', 'visitors', 'engaged_visits', 'engaged_seconds', 'shares', 'bookmarks', 'helpful', 'not_helpful', 'profile_clicks', 'booking_clicks', 'service_clicks', 'enquiries', 'bookings'];

    private const OTHERS = ['other_profile_clicks', 'other_enquiries', 'other_bookings'];

    private const SOURCES = ['from_search' => 'Search engines', 'from_social' => 'Social media and WhatsApp', 'from_site' => 'Therapista', 'from_other' => 'Other websites', 'from_direct' => 'Direct or unknown'];

    /** Written out, so that no name from outside can ever reach the query. */
    private const SUMS = 'SUM(views) AS views, SUM(visitors) AS visitors, SUM(engaged_visits) AS engaged_visits, SUM(engaged_seconds) AS engaged_seconds, SUM(shares) AS shares, SUM(bookmarks) AS bookmarks,
        SUM(helpful) AS helpful, SUM(not_helpful) AS not_helpful, SUM(profile_clicks) AS profile_clicks, SUM(booking_clicks) AS booking_clicks, SUM(service_clicks) AS service_clicks,
        SUM(enquiries) AS enquiries, SUM(bookings) AS bookings, SUM(other_profile_clicks) AS other_profile_clicks, SUM(other_enquiries) AS other_enquiries, SUM(other_bookings) AS other_bookings,
        SUM(from_search) AS from_search, SUM(from_social) AS from_social, SUM(from_site) AS from_site, SUM(from_other) AS from_other, SUM(from_direct) AS from_direct';

    public const GROUPS = ['category' => 'Category', 'author' => 'Author', 'profession' => 'Profession', 'province' => 'Province', 'month' => 'Month published'];

    /**
     * @param  Builder<Article>|HasMany<Article, *>  $articles  A query for article ids.
     * @return array<string, int|string|null>
     */
    public function totals(Builder|HasMany $articles, ?int $days = null): array
    {
        return $this->present($this->stats($articles, $days)->selectRaw(self::SUMS)->first());
    }

    /**
     * @param  Builder<Article>|HasMany<Article, *>  $articles
     * @return array<string, mixed>
     */
    public function forAuthor(Builder|HasMany $articles, int $days): array
    {
        $sources = $this->stats($articles, $days)->selectRaw(self::SUMS)->first();
        $byDay = $this->stats($articles, $days)->groupBy('date')->selectRaw('date, SUM(views) AS views')->pluck('views', 'date')
            ->mapWithKeys(fn ($views, $date) => [substr((string) $date, 0, 10) => (int) $views]);
        $today = now(config('therapista.timezone'))->startOfDay();
        $best = $this->stats($articles, $days)->join('articles', 'articles.id', '=', 'article_daily_stats.article_id')->groupBy('articles.id', 'articles.title')
            ->selectRaw(self::SUMS)->addSelect(['articles.id', 'articles.title'])->orderByDesc('views')->limit(10)->get();

        return [
            'totals' => $this->totals($articles, $days),
            'series' => array_map(fn (int $ago) => ['date' => $today->subDays($ago)->format('j M'), 'views' => $byDay->get($today->subDays($ago)->format('Y-m-d'), 0)], range($days - 1, 0)),
            'sources' => array_map(fn (string $key) => ['label' => self::SOURCES[$key], 'value' => (int) ($sources->{$key} ?? 0)], array_keys(self::SOURCES)),
            'best' => $best->map(fn (object $row) => ['id' => $row->id, 'title' => $row->title, ...$this->present($row)])->all(),
        ];
    }

    /**
     * For administrators: every article, grouped one way.
     *
     * @return list<array<string, mixed>>
     */
    public function grouped(string $group, int $days): array
    {
        $query = $this->stats(Article::withTrashed()->select('id'), $days)->join('articles', 'articles.id', '=', 'article_daily_stats.article_id');

        $label = match ($group) {
            'author' => $this->label($query->join('therapists', 'therapists.id', '=', 'articles.therapist_id'), 'therapists.display_name', 'therapists.id'),
            'profession' => $this->label($query->leftJoin('therapist_disciplines', fn ($join) => $join->on('therapist_disciplines.therapist_id', '=', 'articles.therapist_id')->where('therapist_disciplines.is_primary', true))
                ->leftJoin('disciplines', 'disciplines.id', '=', 'therapist_disciplines.discipline_id'), 'disciplines.name'),
            'province' => $this->label($query->leftJoin('practice_locations', fn ($join) => $join->on('practice_locations.therapist_id', '=', 'articles.therapist_id')->where('practice_locations.is_primary', true)->whereNull('practice_locations.deleted_at'))
                ->leftJoin('provinces', 'provinces.id', '=', 'practice_locations.province_id'), 'provinces.name'),
            'month' => $this->label($query, "DATE_FORMAT(articles.published_at, '%Y-%m')"),
            default => $this->label($query->leftJoin('article_categories', 'article_categories.id', '=', 'articles.category_id'), 'article_categories.name'),
        };

        return array_values($label->selectRaw(self::SUMS)->selectRaw('COUNT(DISTINCT articles.id) AS articles')->orderByDesc('views')->limit(100)->get()
            ->map(fn (object $row) => ['label' => $row->label ?? 'Not known', 'articles' => (int) $row->articles, ...$this->present($row, others: true)])->all());
    }

    /** @return array<string, mixed> Totals over everything, with what readers did beyond the author. */
    public function overall(int $days): array
    {
        return $this->present($this->stats(Article::withTrashed()->select('id'), $days)->selectRaw(self::SUMS)->first(), others: true);
    }

    /** @param literal-string $expression */
    private function label(QueryBuilder $query, string $expression, ?string $id = null): QueryBuilder
    {
        return $query->selectRaw("{$expression} AS label")->groupByRaw($expression)->when($id, fn (QueryBuilder $q) => $q->groupBy($id));
    }

    /** @param Builder<Article>|HasMany<Article, *> $articles */
    private function stats(Builder|HasMany $articles, ?int $days): QueryBuilder
    {
        return ArticleDailyStat::query()->toBase()->whereIn('article_daily_stats.article_id', $articles->toBase())
            ->when($days, fn (QueryBuilder $query) => $query->where('date', '>', now(config('therapista.timezone'))->subDays((int) $days)->format('Y-m-d')));
    }

    /** @return array<string, int|string|null> */
    private function present(?object $row, bool $others = false): array
    {
        $figures = [];

        foreach ([...self::AUTHOR, ...($others ? self::OTHERS : [])] as $metric) {
            $figures[$metric] = (int) ($row->{$metric} ?? 0);
        }

        $seconds = $figures['engaged_visits'] > 0 ? intdiv($figures['engaged_seconds'], $figures['engaged_visits']) : null;

        return [...array_diff_key($figures, ['engaged_seconds' => 0, 'engaged_visits' => 0]), 'average_time' => $seconds === null ? null : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60)];
    }
}
