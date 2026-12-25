<?php

namespace App\Policies;

use App\Models\Enquiry;
use App\Models\User;

class EnquiryPolicy
{
    /** Only the therapist it was sent to. Staff have no route to an enquiry's message. */
    public function manage(User $user, Enquiry $enquiry): bool
    {
        return $user->therapist !== null && $user->therapist->id === $enquiry->therapist_id;
    }
}
