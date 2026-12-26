<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Lets an administrator act as a therapist for the length of one request. Runs before anything looks at the user. */
class ApplyImpersonation
{
    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->isRequested($request)) {
            return $next($request);
        }

        // Logging out ends both, and must end the administrator's login rather than the therapist's.
        if ($request->routeIs('logout')) {
            $this->impersonation->stop($request, 'Logged out');

            return $next($request);
        }

        $problem = $this->impersonation->apply($request);

        if ($problem !== null) {
            $this->impersonation->stop($request, $problem);

            if ($request->user() === null) {
                return $next($request);
            }

            Inertia::flash('toast', ['type' => 'info', 'message' => $problem]);

            return $request->expectsJson() && ! $request->hasHeader('X-Inertia')
                ? response()->json(['message' => $problem], 403)
                : redirect('/dashboard', 303);
        }

        try {
            return $next($request);
        } finally {
            $this->impersonation->release();
        }
    }
}
