<?php

namespace App\Listeners;

use App\Models\EnquiryMessage;
use App\Notifications\EnquiryReply;
use Illuminate\Notifications\Events\NotificationSent;

/** Lets the therapist see that a reply really left by email. */
class RecordEnquiryEmail
{
    public function handle(NotificationSent $event): void
    {
        if ($event->notification instanceof EnquiryReply && $event->channel === 'mail') {
            EnquiryMessage::whereKey($event->notification->messageId)->update(['emailed_at' => now()]);
        }
    }
}
