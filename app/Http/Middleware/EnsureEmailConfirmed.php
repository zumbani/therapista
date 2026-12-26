<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;

/** An administrator can prepare a therapist's profile before the therapist has confirmed their address. */
class EnsureEmailConfirmed extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null)
    {
        return app(Impersonation::class)->active() ? $next($request) : parent::handle($request, $next, $redirectToRoute);
    }
}
