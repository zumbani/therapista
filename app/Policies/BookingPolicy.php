<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    /** Run the appointment: confirm, decline, move, complete. */
    public function manage(User $user, Booking $booking): bool
    {
        return $user->therapist !== null && $user->therapist->id === $booking->therapist_id;
    }
}
