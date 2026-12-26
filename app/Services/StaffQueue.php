<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\VerificationStatus;
use App\Models\BlogPost;
use App\Models\ContactMessage;
use App\Models\DataSubjectRequest;
use App\Models\SubscriptionPayment;
use App\Models\TherapistReview;
use App\Models\TherapistVerification;
use App\Models\User;

/** Work that waits for a staff member, limited to what that person may do. */
class StaffQueue
{
    /** @return list<array{label: string, count: int, href: string}> */
    public function for(User $user): array
    {
        $jobs = [
            [Permission::ReviewVerifications, 'Verifications to review', '/admin/verifications', fn () => TherapistVerification::whereIn('status', [VerificationStatus::Pending, VerificationStatus::UnderReview])->count()],
            [Permission::ModerateReviews, 'Reviews to moderate', '/admin/reviews', fn () => TherapistReview::where(fn ($q) => $q->whereIn('status', ['pending', 'disputed'])->orWhere('response_status', 'pending'))->count()],
            [Permission::ManageContent, 'Articles to approve', '/admin/data/articles', fn () => BlogPost::where('status', 'submitted')->count()],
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
