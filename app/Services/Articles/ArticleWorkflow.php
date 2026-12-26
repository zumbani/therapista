<?php

namespace App\Services\Articles;

use App\Enums\ArticleStatus as Status;
use App\Models\Article;
use App\Models\ArticleReview;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ConsentService;
use App\Services\NotificationCentre;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only code that changes where an article stands. Each step checks the status it
 * starts from while the row is locked, and leaves a line in the history.
 *
 * A published article that is being changed has two statuses: its own, which stays
 * "published", and that of the changes in pending_status.
 */
class ArticleWorkflow
{
    public function __construct(
        private readonly ArticleWriter $writer,
        private readonly ArticleChecks $checks,
        private readonly ArticleCache $cache,
        private readonly NotificationCentre $notifications,
        private readonly AuditLogger $audit,
        private readonly ConsentService $consents,
    ) {}

    // The author ------------------------------------------------------------------

    public function submit(Article $article, User $author, ?string $ip = null): void
    {
        $again = $this->step($article, function (Article $row) use ($author) {
            $this->require($row->workingStatus()->isWithAuthor(), 'This article is already with our editors.');
            $problems = $this->checks->missing($row);

            if ($problems !== []) {
                throw ValidationException::withMessages($problems);
            }

            $again = $row->workingStatus() === Status::ChangesRequested;
            $document = $this->writer->document($row);
            $document['slug'] ??= $this->writer->makeAddress($document['title'], $row);

            if ($row->pending === null) {
                $this->writer->apply($row, $document);
            } else {
                $row->pending = $document;
            }

            $row->fill(['submitted_at' => now()]);
            $row->lock_version++;
            $this->writer->record($row, $document, $author, 'submitted');
            $this->move($row, $again ? Status::Resubmitted : Status::Submitted, $author);

            return $again;
        });

        // The licence and the author's declarations are agreed to with every submission.
        $this->consents->record($author->email, 'article_licence', $author, $ip);
        $this->notifications->articleSubmitted($article, $again);
    }

    /** Throws away unsent changes to a published article. */
    public function discardChanges(Article $article, User $author): void
    {
        $this->step($article, function (Article $row) use ($author) {
            $this->require($row->pending_status?->isWithAuthor() === true, 'There are no changes to discard.');
            $this->history($row, $row->pending_status, Status::Published, $author, 'Changes discarded');
            $row->fill(['pending' => null, 'pending_status' => null]);
            $row->lock_version++;
        });
    }

    // The editors -----------------------------------------------------------------

    public function startReview(Article $article, User $editor): void
    {
        $this->step($article, function (Article $row) use ($editor) {
            $this->require(in_array($row->workingStatus(), [Status::Submitted, Status::Resubmitted], true), 'This article is not waiting for a review.');
            $this->move($row, Status::UnderReview, $editor);
        });
        $this->notifications->articleInReview($article);
    }

    public function requestChanges(Article $article, User $editor, string $comments): void
    {
        $this->step($article, function (Article $row) use ($editor, $comments) {
            $this->requireInQueue($row);
            $this->review($row, $editor, Status::ChangesRequested->value, $comments);
            $this->move($row, Status::ChangesRequested, $editor);
        });
        $this->notifications->articleNeedsChanges($article, $comments);
    }

    /** Refuses a new article, or the changes to a published one, which then stays as it was. */
    public function reject(Article $article, User $editor, string $comments): void
    {
        $isUpdate = $this->step($article, function (Article $row) use ($editor, $comments) {
            $this->requireInQueue($row);
            $isUpdate = $row->pending !== null;
            $this->review($row, $editor, Status::Rejected->value, $comments);
            $this->move($row, Status::Rejected, $editor);

            if ($isUpdate) {
                $row->fill(['pending' => null, 'pending_status' => null]);
                $row->lock_version++;
            }

            return $isUpdate;
        });
        $this->notifications->articleRejected($article, $comments, $isUpdate);
    }

    /** Approves a new article, or puts approved changes to a published one online. */
    public function approve(Article $article, User $editor, ?string $comments = null): void
    {
        $isUpdate = $this->step($article, function (Article $row) use ($editor, $comments) {
            $this->requireInQueue($row);
            $isUpdate = $row->pending !== null;
            $document = $this->writer->document($row);
            $this->review($row, $editor, Status::Approved->value, $comments);
            $this->move($row, Status::Approved, $editor);

            if ($isUpdate) {
                $this->writer->apply($row, $document);
                $row->fill(['pending' => null, 'pending_status' => null]);
                $row->lock_version++;
            }

            $row->approved_at = now();
            $row->is_urgent = false;
            $this->writer->record($row, $document, $editor, 'approved');

            return $isUpdate;
        });
        $this->notifications->articleApproved($article, $comments, $isUpdate);
    }

    public function comment(Article $article, User $editor, string $comments): void
    {
        $this->step($article, fn (Article $row) => $this->review($row, $editor, ArticleReview::COMMENT, $comments));
        $this->notifications->articleCommented($article, $comments);
    }

    /** Puts an approved article online now. $editor is null when the schedule does it. */
    public function publish(Article $article, ?User $editor): void
    {
        $this->step($article, function (Article $row) use ($editor) {
            $this->require(in_array($row->status, [Status::Approved, Status::Scheduled], true) && $row->approved_at !== null, 'Approve the article before publishing it.');
            $this->move($row, Status::Published, $editor, $editor === null ? 'Published on schedule' : null);
            // An article that comes back keeps the date it first appeared.
            $row->fill(['published_at' => $row->published_at ?? now(), 'scheduled_at' => null]);
        });
        $this->notifications->articlePublished($article);
    }

    /** Schedules an approved article, or moves one that is already scheduled. */
    public function schedule(Article $article, User $editor, CarbonImmutable $at): void
    {
        $this->step($article, function (Article $row) use ($editor, $at) {
            $this->require(in_array($row->status, [Status::Approved, Status::Scheduled], true) && $row->approved_at !== null, 'Approve the article before scheduling it.');

            if ($at->isPast()) {
                throw ValidationException::withMessages(['scheduled_at' => 'Choose a time in the future.']);
            }

            $this->move($row, Status::Scheduled, $editor, 'For '.$at->setTimezone(config('therapista.timezone'))->format('j F Y, H:i'));
            $row->scheduled_at = $at;
        });
        $this->notifications->articleScheduled($article);
    }

    public function cancelSchedule(Article $article, User $editor): void
    {
        $this->step($article, function (Article $row) use ($editor) {
            $this->require($row->status === Status::Scheduled, 'This article is not scheduled.');
            $this->move($row, Status::Approved, $editor, 'Schedule cancelled');
            $row->scheduled_at = null;
        });
    }

    /** Takes an article offline. It stays approved unless its text has to change first. */
    public function unpublish(Article $article, User $editor, string $reason, bool $needsChanges = false): void
    {
        $this->step($article, function (Article $row) use ($editor, $reason, $needsChanges) {
            $this->require($row->status === Status::Published, 'This article is not published.');
            $this->review($row, $editor, $needsChanges ? Status::ChangesRequested->value : ArticleReview::COMMENT, $reason);

            // The waiting changes become the text to work on, so that nothing the author wrote is lost.
            if ($needsChanges && $row->pending !== null) {
                $document = $this->writer->document($row);
                $row->fill(['pending' => null, 'pending_status' => null]);
                $this->writer->apply($row, $document);
            }

            $this->move($row, $needsChanges ? Status::ChangesRequested : Status::Approved, $editor, 'Unpublished');
            $row->lock_version++;
        });
        $this->notifications->articleUnpublished($article, $reason);
    }

    // Both ------------------------------------------------------------------------

    public function archive(Article $article, User $user): void
    {
        $this->step($article, function (Article $row) use ($user) {
            $this->require($row->status !== Status::Archived && ! $row->workingStatus()->isInQueue(), 'Decide on the review before archiving this article.');
            $row->archived_from = $row->status;
            $row->fill(['pending_status' => null, 'scheduled_at' => null]);
            $this->move($row, Status::Archived, $user);
            // The words stay in the versions.
            $row->pending = null;
        });
    }

    /** Back to where it was. An article that was online comes back approved, for an editor to publish. */
    public function restore(Article $article, User $user): void
    {
        $this->step($article, function (Article $row) use ($user) {
            $this->require($row->status === Status::Archived, 'This article is not archived.');
            $to = match ($row->archived_from) {
                Status::Published, Status::Scheduled, Status::Approved => Status::Approved,
                null => Status::Draft,
                default => $row->archived_from,
            };
            $this->move($row, $to, $user, 'Restored from the archive');
            $row->archived_from = null;
        });
    }

    public function delete(Article $article, User $user): void
    {
        $this->step($article, function (Article $row) use ($user) {
            $row->placements()->delete();
            $this->history($row, $row->status, $row->status, $user, 'Deleted');
            $row->delete();
        });
        $this->audit->record('article.deleted', $article, $article->name());
    }

    /** A deleted article comes back into the archive, from where an editor decides. */
    public function undelete(Article $article, User $editor): void
    {
        DB::transaction(function () use ($article, $editor) {
            $row = Article::onlyTrashed()->whereKey($article->id)->lockForUpdate()->firstOrFail();
            $row->restore();

            if ($row->status !== Status::Archived) {
                $row->archived_from = $row->status;
                $row->pending_status = null;
                $this->move($row, Status::Archived, $editor, 'Deletion undone');
                $row->fill(['pending' => null, 'scheduled_at' => null])->save();
            }
        });
        $article->refresh();
        $this->audit->record('article.undeleted', $article, $article->name());
        $this->cache->flush();
    }

    // Helpers ---------------------------------------------------------------------

    /**
     * @template T
     *
     * @param  Closure(Article): T  $change
     * @return T
     */
    private function step(Article $article, Closure $change): mixed
    {
        $result = DB::transaction(function () use ($article, $change) {
            $row = Article::whereKey($article->id)->lockForUpdate()->firstOrFail();
            $result = $change($row);

            if (! $row->trashed()) {
                $row->save();
            }

            return $result;
        });
        $article->refresh();
        $this->cache->flush();

        return $result;
    }

    private function move(Article $row, Status $to, ?User $user, ?string $note = null): void
    {
        $isUpdate = $row->pending !== null && $row->pending_status !== null;
        $from = $isUpdate ? $row->pending_status : $row->status;
        $row->setAttribute($isUpdate ? 'pending_status' : 'status', $to);
        $this->history($row, $from, $to, $user, $note, $isUpdate);
        $this->audit->record("article.{$to->value}", $row, $row->name());
    }

    private function history(Article $row, ?Status $from, Status $to, ?User $user, ?string $note = null, bool $isUpdate = false): void
    {
        $row->statusChanges()->create(['user_id' => $user?->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'is_update' => $isUpdate]);
    }

    private function review(Article $row, User $editor, string $status, ?string $comments): void
    {
        $row->reviews()->create([
            'reviewer_id' => $editor->id, 'article_revision_id' => $row->revisions()->latest('revision_number')->value('id'),
            'review_status' => $status, 'comments' => $comments, 'reviewed_at' => now(),
        ]);
    }

    private function requireInQueue(Article $row): void
    {
        $this->require($row->status !== Status::Archived && $row->workingStatus()->isInQueue(), 'This article is not waiting for a review.');
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['form' => $message]);
        }
    }
}
