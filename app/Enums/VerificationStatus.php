<?php

namespace App\Enums;

enum VerificationStatus: string
{
    use HasOptions;

    case NotSubmitted = 'not_submitted';
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Verified = 'verified';
    case InformationRequired = 'information_required';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => 'Not submitted',
            self::Pending => 'Pending',
            self::UnderReview => 'Under review',
            self::Verified => 'Verified',
            self::InformationRequired => 'More information needed',
            self::Rejected => 'Rejected',
            self::Expired => 'Expired',
            self::Suspended => 'Suspended',
        };
    }

    /** Statuses in which a complete submission is waiting on the review team. */
    public function isAwaitingReview(): bool
    {
        return in_array($this, [self::Pending, self::UnderReview], true);
    }
}
