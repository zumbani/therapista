<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\ArticleDailyStat;
use App\Models\ArticleView;
use App\Models\Therapist;
use App\Support\BlindIndex;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Counts what happens on articles. Only daily totals are kept for good. A reader is a
 * keyed fingerprint of their session that changes every day, kept for 90 days, so
 * nobody can be followed from one day to the next.
 */
class ArticleStats
{
    /** Opening the same article again within this time is one view. */
    private const SAME_VIEW_MINUTES = 30;

    private const KEEP_DAYS = 90;

    private const SESSION_KEY = 'article_visit';

    /** Totals that are also kept on the article, for sorting. */
    private const COUNTERS = ['views', 'bookmarks', 'shares', 'helpful', 'not_helpful'];

    private const SOURCES = [
        'search' => '/(^|\.)(google|bing|duckduckgo|yahoo|ecosia|yandex|baidu)\./',
        'social' => '/(^|\.)(facebook|instagram|linkedin|twitter|whatsapp|pinterest|reddit|youtube|tiktok)\.|^(t\.co|x\.com|lnkd\.in|wa\.me|fb\.me)$/',
    ];

    public function visitor(Request $request): string
    {
        return BlindIndex::of('article-reader|'.$this->today().'|'.$request->session()->getId());
    }

    /** Where a reader came from, from the address their browser gives. Only the kind of site is kept. */
    public function source(?string $referrer): string
    {
        $host = mb_strtolower((string) parse_url((string) $referrer, PHP_URL_HOST));

        if ($host === '') {
            return 'direct';
        }

        if ($host === parse_url((string) config('app.url'), PHP_URL_HOST) || $host === request()->getHost()) {
            return 'site';
        }

        foreach (self::SOURCES as $source => $pattern) {
            if (preg_match($pattern, $host) === 1) {
                return $source;
            }
        }

        return 'other';
    }

    public function view(int $articleId, string $visitor, string $source): void
    {
        $isNew = ArticleView::insertOrIgnore(['article_id' => $articleId, 'visitor' => $visitor, 'date' => $this->today(), 'source' => $source, 'viewed_at' => now()]) === 1;
        $isAgain = ! $isNew && ArticleView::where(['article_id' => $articleId, 'visitor' => $visitor, 'date' => $this->today()])
            ->where('viewed_at', '<', now()->subMinutes(self::SAME_VIEW_MINUTES))->update(['viewed_at' => now()]) === 1;

        if ($isNew || $isAgain) {
            $this->add($articleId, ['views' => 1, 'visitors' => (int) $isNew, "from_{$source}" => 1]);
        }
    }

    /** Seconds the article was on screen, reported when the reader leaves. */
    public function engagement(int $articleId, string $visitor, int $seconds): void
    {
        DB::transaction(function () use ($articleId, $visitor, $seconds) {
            $view = ArticleView::where(['article_id' => $articleId, 'visitor' => $visitor, 'date' => $this->today()])->lockForUpdate()->first();

            if ($view === null || $seconds < 1) {
                return;
            }

            $before = $view->seconds;
            // An hour is long for one article. A forgotten tab should not distort the average.
            $view->update(['seconds' => min(3600, $before + $seconds)]);
            $this->add($articleId, ['engaged_seconds' => $view->seconds - $before, 'engaged_visits' => (int) ($before === 0)]);
        });
    }

    public function feedback(int $articleId, string $visitor, bool $isHelpful): void
    {
        DB::transaction(function () use ($articleId, $visitor, $isHelpful) {
            $view = ArticleView::where(['article_id' => $articleId, 'visitor' => $visitor, 'date' => $this->today()])->lockForUpdate()->first();

            // One answer from each reader.
            if ($view !== null && $view->is_helpful === null) {
                $view->update(['is_helpful' => $isHelpful]);
                $this->add($articleId, [$isHelpful ? 'helpful' : 'not_helpful' => 1]);
            }
        });
    }

    /** @param array<string, int> $amounts Metric => how much to add. */
    public function add(int $articleId, array $amounts): void
    {
        $amounts = array_filter($amounts);

        if ($amounts === []) {
            return;
        }

        ArticleDailyStat::insertOrIgnore(['article_id' => $articleId, 'date' => $this->today()]);
        $this->count(ArticleDailyStat::where(['article_id' => $articleId, 'date' => $this->today()])->toBase(), $amounts);

        $totals = array_intersect_key($amounts, array_flip(self::COUNTERS));

        if ($totals !== []) {
            // The query builder leaves updated_at alone, which readers and search engines take as "text changed".
            $this->count(DB::table('articles')->where('id', $articleId), array_combine(array_map(fn (string $metric) => "{$metric}_count", array_keys($totals)), $totals));
        }
    }

    /** @param array<string, int> $amounts */
    private function count(Builder $row, array $amounts): void
    {
        $up = array_filter($amounts, fn (int $amount) => $amount > 0);

        if ($up !== []) {
            $row->clone()->incrementEach($up);
        }

        // Taking a bookmark back can fall on a day without any.
        foreach (array_filter($amounts, fn (int $amount) => $amount < 0) as $column => $amount) {
            $row->clone()->where($column, '>=', -$amount)->decrement($column, -$amount);
        }
    }

    // From reading to contacting --------------------------------------------------

    /** Remembers the article in the reader's session, which ends by itself after two hours. */
    public function remember(Request $request, Article $article): void
    {
        $request->session()->put(self::SESSION_KEY, ['article' => $article->id, 'therapist' => $article->therapist_id]);
    }

    /**
     * Counts an enquiry or a booking for the article read before it. Nothing about the
     * person or the appointment is stored with the article.
     *
     * @param  'enquiries'|'bookings'|'profile_clicks'  $what
     */
    public function credit(Request $request, Therapist $therapist, string $what): void
    {
        $visit = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (is_array($visit) && Article::whereKey($visit['article'])->exists()) {
            $this->add($visit['article'], [($visit['therapist'] === $therapist->id ? '' : 'other_').$what => 1]);
        }
    }

    // Lists ------------------------------------------------------------------------

    /** @return list<int> Articles with real readers in this period, most read first. */
    public function mostRead(int $days, int $limit = 12): array
    {
        return Cache::remember("articles:most-read:{$days}:{$limit}", now()->addMinutes(15), fn () => array_values(ArticleDailyStat::query()
            ->where('date', '>', now()->subDays($days)->format('Y-m-d'))->groupBy('article_id')
            ->selectRaw('article_id, SUM(visitors) + SUM(engaged_visits) + 3 * SUM(bookmarks) + 2 * SUM(shares) AS score')->having('score', '>', 0)
            ->whereIn('article_id', Article::live()->select('articles.id'))
            ->orderByDesc('score')->orderByDesc('article_id')->limit($limit)->pluck('article_id')->map(intval(...))->all()));
    }

    public function prune(): int
    {
        return ArticleView::where('date', '<', now()->subDays(self::KEEP_DAYS)->format('Y-m-d'))->delete();
    }

    private function today(): string
    {
        return now(config('therapista.timezone'))->format('Y-m-d');
    }
}
