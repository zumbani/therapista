<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

/** Signing out also makes the pages kept in this browser's history unreadable. */
class LogoutResponse implements LogoutResponseContract
{
    /** @param Request $request */
    public function toResponse($request): RedirectResponse
    {
        Inertia::clearHistory();

        return redirect(Fortify::redirects('logout', '/'));
    }
}
