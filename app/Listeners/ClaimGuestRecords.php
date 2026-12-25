<?php

namespace App\Listeners;

use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

/**
 * Adds bookings and enquiries made as a guest to the account. This waits for
 * the email to be confirmed, so nobody can collect another person's bookings.
 */
class ClaimGuestRecords
{
    public function handle(Verified $event): void
    {
        if ($event->user instanceof User) {
            Booking::whereNull('user_id')->where('email', $event->user->email)->update(['user_id' => $event->user->id]);
            Enquiry::whereNull('user_id')->where('email', $event->user->email)->update(['user_id' => $event->user->id]);
        }
    }
}
