<?php

namespace App\Console\Commands;

use App\Enums\ArticleStatus;
use App\Models\Article;
use App\Services\Articles\ArticleWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('articles:publish-scheduled')]
#[Description('Publish approved articles whose time has come')]
class PublishScheduledArticles extends Command
{
    public function handle(ArticleWorkflow $workflow): int
    {
        $published = 0;

        Article::where('status', ArticleStatus::Scheduled)->where('scheduled_at', '<=', now())->eachById(function (Article $article) use ($workflow, &$published): void {
            try {
                $workflow->publish($article, null);
                $published++;
            } catch (Throwable $problem) {
                // One article that cannot be published must not hold up the others.
                report($problem);
            }
        });
        $this->line("{$published} articles published");

        return self::SUCCESS;
    }
}
