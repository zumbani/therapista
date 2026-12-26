<?php

namespace App\Services;

use App\Enums\ArticleStatus;
use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Enums\VerificationStatus;
use App\Models\Article;
use App\Models\ArticleReport;
use App\Models\ContactMessage;
use App\Models\DataSubjectRequest;
use App\Models\Enquiry;
use App\Models\SubscriptionPayment;
use App\Models\Therapist;
use App\Models\TherapistReview;
use App\Models\TherapistVerification;
use App\Models\User;

/** Work that waits for the person who is signed in. */
class WorkQueue
{
    /** @return list<array{label: string, count: int, href: string}>|null */
    public function for(?User $user): ?array
    {
        return match (true) {
            $user === null => null,
            $user->isStaff() => $this->staff($user),
            $user->therapist !== null => $this->therapist($user->therapist),
            default => [['label' => 'Unread replies', 'count' => Enquiry::forClient($user)->where('client_unread', true)->count(), 'href' => '/account/enquiries?show=unread']],
        };
    }

    /** @return list<array{label: string, count: int, href: string}> */
    private function therapist(Therapist $therapist): array
    {
        return [
            ['label' => 'Unread enquiries', 'count' => $therapist->enquiries()->where('therapist_unread', true)->where('is_spam', false)->count(), 'href' => '/practice/enquiries?status=unread'],
            ['label' => 'Appointments to answer', 'count' => $therapist->bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::RescheduleRequested])->count(), 'href' => '/practice/bookings'],
            ['label' => 'Articles to change', 'count' => $therapist->articles()->where(fn ($q) => $q->where('status', ArticleStatus::ChangesRequested)->orWhere('pending_status', ArticleStatus::ChangesRequested))->count(), 'href' => '/practice/articles?show=changes_requested'],
        ];
    }

    /**
     * Limited to what this member of staff may do.
     *
     * @return list<array{label: string, count: int, href: string}>
     */
    private function staff(User $user): array
    {
        $jobs = [
            [Permission::ReviewVerifications, 'Verifications to review', '/admin/verifications', fn () => TherapistVerification::whereIn('status', [VerificationStatus::Pending, VerificationStatus::UnderReview])->count()],
            [Permission::ModerateReviews, 'Reviews to moderate', '/admin/reviews', fn () => TherapistReview::where(fn ($q) => $q->whereIn('status', ['pending', 'disputed'])->orWhere('response_status', 'pending'))->count()],
            [Permission::ManageContent, 'Articles to approve', '/admin/articles', fn () => Article::inQueue()->count()],
            [Permission::ManageContent, 'Reported articles', '/admin/articles/reports', fn () => ArticleReport::where('status', 'open')->count()],
            [Permission::ManageSubscriptions, 'Payments to check', '/admin/payments?status=processing', fn () => SubscriptionPayment::where('status', 'processing')->where('last_attempt_at', '<', now()->subHour())->count()],
            [Permission::ManageSupport, 'Contact messages', '/admin/support', fn () => ContactMessage::where('status', 'new')->count()],
            [Permission::ManagePrivacy, 'Privacy requests', '/admin/privacy', fn () => DataSubjectRequest::whereNull('completed_at')->count()],
        ];
        $queue = [];

        foreach ($jobs as [$permission, $label, $href, $count]) {
            if ($user->can($permission->value)) {
                $queue[] = ['label' => $label, 'count' => $count(), 'href' => $href];
            }
        }

        return $queue;
    }
}
