<?php

namespace App\Enums;

enum ArticleStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case ChangesRequested = 'changes_requested';
    case Resubmitted = 'resubmitted';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Rejected = 'rejected';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::UnderReview => 'Under review',
            self::ChangesRequested => 'Changes requested',
            self::Resubmitted => 'Resubmitted',
            self::Approved => 'Approved',
            self::Scheduled => 'Scheduled',
            self::Published => 'Published',
            self::Rejected => 'Rejected',
            self::Archived => 'Archived',
        };
    }

    /** @return list<self> Waiting for an administrator. */
    public static function queue(): array
    {
        return [self::Submitted, self::Resubmitted, self::UnderReview];
    }

    public function isInQueue(): bool
    {
        return in_array($this, self::queue(), true);
    }

    /** The author may change the text now. */
    public function isWithAuthor(): bool
    {
        return in_array($this, [self::Draft, self::ChangesRequested], true);
    }
}
