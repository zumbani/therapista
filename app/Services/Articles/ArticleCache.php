<?php

namespace App\Services\Articles;

use Closure;
use Illuminate\Support\Facades\Cache;

/** Published pages of the Knowledge Hub. Any editorial change starts a new generation, so nothing old is shown. */
class ArticleCache
{
    private const GENERATION = 'articles:generation';

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function remember(string $key, Closure $build): mixed
    {
        $generation = Cache::rememberForever(self::GENERATION, fn () => 1);

        return Cache::remember("articles:{$generation}:{$key}", now()->addMinutes(15), $build);
    }

    public function flush(): void
    {
        Cache::rememberForever(self::GENERATION, fn () => 1);
        Cache::increment(self::GENERATION);
        Cache::forget('sitemap');
        Cache::forget('homepage');
    }
}
