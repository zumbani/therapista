<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\TherapistReview;
use App\Models\User;

/** One review per completed appointment, always moderated before it is public. */
class ReviewService
{
    public function __construct(
        private readonly NotificationCentre $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function canReview(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Completed && $booking->review()->doesntExist() && $booking->ends_at->greaterThan(now()->subDays(60));
    }

    public function submit(Booking $booking, int $rating, string $body, string $displayName, ?User $user): TherapistReview
    {
        if (! $this->canReview($booking)) {
            throw new BookingException('A review can only be left once, within 60 days of a completed appointment.');
        }

        return $booking->review()->create([
            'rating' => $rating, 'body' => $body, 'display_name' => $displayName, 'therapist_id' => $booking->therapist_id, 'user_id' => $user?->id, 'status' => ReviewStatus::Pending,
        ]);
    }

    public function moderate(TherapistReview $review, ReviewStatus $status, User $moderator): void
    {
        $wasPublic = $review->status === ReviewStatus::Approved;
        $review->update(['status' => $status, 'moderated_by' => $moderator->id, 'moderated_at' => now()]);
        $review->reports()->where('status', 'open')->update(['status' => 'closed']);
        $this->audit->record("review.{$status->value}", $review);

        if ($status === ReviewStatus::Approved && ! $wasPublic) {
            $this->notifications->reviewPublished($review);
        }
    }

    public function respond(TherapistReview $review, string $response): void
    {
        $review->update(['response' => $response, 'response_status' => ReviewStatus::Pending]);
    }

    /** A disputed review is hidden while an administrator looks at it. */
    public function dispute(TherapistReview $review, string $reason): void
    {
        $review->update(['status' => ReviewStatus::Disputed, 'dispute_reason' => $reason]);
        $this->audit->record('review.disputed', $review);
        $this->notifications->operations('Review disputed', "Review {$review->id} was disputed and needs a decision.");
    }
}
