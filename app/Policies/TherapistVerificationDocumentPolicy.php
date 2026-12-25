<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\TherapistVerificationDocument;
use App\Models\User;

class TherapistVerificationDocumentPolicy
{
    public function view(User $user, TherapistVerificationDocument $document): bool
    {
        return $this->owns($user, $document) || $user->can(Permission::ReviewVerifications->value);
    }

    /** Evidence already submitted has to stay with the decision it supports. */
    public function delete(User $user, TherapistVerificationDocument $document): bool
    {
        return $this->owns($user, $document) && $document->therapist_verification_id === null;
    }

    private function owns(User $user, TherapistVerificationDocument $document): bool
    {
        return $user->therapist !== null && $user->therapist->id === $document->therapist_id;
    }
}
