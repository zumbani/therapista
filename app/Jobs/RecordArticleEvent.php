<?php

namespace App\Jobs;

use App\Services\Articles\ArticleStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Counts something a reader did, after the reader has had their answer. */
class RecordArticleEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        private readonly int $articleId,
        private readonly string $event,
        private readonly string $visitor,
        private readonly string|int|null $value = null,
    ) {}

    public function handle(ArticleStats $stats): void
    {
        match ($this->event) {
            'view' => $stats->view($this->articleId, $this->visitor, (string) $this->value),
            'engagement' => $stats->engagement($this->articleId, $this->visitor, (int) $this->value),
            'helpful', 'not_helpful' => $stats->feedback($this->articleId, $this->visitor, $this->event === 'helpful'),
            default => $stats->add($this->articleId, [$this->event => 1]),
        };
    }
}
