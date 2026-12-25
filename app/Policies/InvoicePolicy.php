<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool
    {
        return ($user->therapist !== null && $user->therapist->id === $invoice->therapist_id)
            || $user->can(Permission::ViewSubscriptions->value);
    }
}
