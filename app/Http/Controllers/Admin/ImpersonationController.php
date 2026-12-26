<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Therapist;
use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ImpersonationController extends Controller
{
    public function __construct(private readonly Impersonation $impersonation) {}

    public function start(Request $request, Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ImpersonateTherapists->value);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:400']])['reason'];
        $obstacle = $this->impersonation->obstacle($record);

        if ($obstacle !== null) {
            throw ValidationException::withMessages(['reason' => $obstacle]);
        }

        $this->impersonation->start($request, $record, $reason);

        return to_route('therapist.dashboard');
    }

    /** Not in the administration area, because the request still arrives as the therapist. */
    public function stop(Request $request): RedirectResponse
    {
        $therapist = $this->impersonation->therapist();

        if ($therapist === null) {
            return to_route('dashboard');
        }

        $this->impersonation->stop($request);

        return to_route('admin.therapists.show', $therapist->id);
    }
}
