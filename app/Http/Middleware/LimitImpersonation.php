<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * What an administrator may do while signed in as a therapist: the practice area
 * and public pages, without the therapist's login, money or voice. Pages behind a
 * login are refused unless they are listed, so a new one starts out closed.
 */
class LimitImpersonation
{
    /** Pages outside the practice area that are part of the therapist's work. */
    private const PAGES = ['dashboard', 'notifications', 'invoices.show', 'documents.show'];

    /** Changes in the practice area that only the therapist makes. */
    private const PERSONAL = [
        'therapist.enquiries.*' => 'Only the therapist can answer or change enquiries.',
        'therapist.reviews.respond' => 'Only the therapist can answer a review.',
        'therapist.subscription*' => 'Only the therapist can change or pay for their package. You can give a package from the administration area.',
        'therapist.google.*' => 'Only the therapist can connect their own Google Calendar.',
    ];

    /** Pages in the practice area with the same limits. */
    private const PERSONAL_PAGES = ['therapist.subscription.checkout', 'therapist.google.callback'];

    /** Pages that show one client, so opening them is recorded. */
    private const CLIENT_PAGES = ['therapist.enquiries.*', 'therapist.bookings.*', 'therapist.waiting-list'];

    public function __construct(private readonly Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active() || $request->routeIs('impersonation.stop')) {
            return $next($request);
        }

        $refusal = $this->refusal($request);

        if ($refusal !== null) {
            return $this->refuse($request, $refusal);
        }

        $response = $next($request);

        if ($response->getStatusCode() < 400) {
            if (! $request->isMethodSafe()) {
                $this->impersonation->note($request, 'impersonation.changed');
            } elseif ($request->routeIs(...self::CLIENT_PAGES)) {
                $this->impersonation->note($request, 'impersonation.viewed');
            }
        }

        return $response;
    }

    private function refusal(Request $request): ?string
    {
        $isRead = $request->isMethodSafe();

        if ($request->routeIs('therapist.*') || $this->isPractice($request)) {
            if ($isRead && ! $request->routeIs(...self::PERSONAL_PAGES)) {
                return null;
            }

            foreach (self::PERSONAL as $route => $message) {
                if ($request->routeIs($route)) {
                    return $message;
                }
            }

            return null;
        }

        if ($request->routeIs('admin.*')) {
            return 'You are signed in as a therapist. Return to the administration area first.';
        }

        $needsLogin = in_array('auth', $request->route()?->gatherMiddleware() ?? [], true) || $request->is('user/*');

        return $isRead && (! $needsLogin || $request->routeIs(...self::PAGES))
            ? null
            : 'You cannot do this while you are signed in as a therapist.';
    }

    /** Some delete routes in the practice area have no name. */
    private function isPractice(Request $request): bool
    {
        return Str::startsWith((string) $request->route()?->uri(), 'practice');
    }

    private function refuse(Request $request, string $message): Response
    {
        $isPage = $request->hasHeader('X-Inertia') || ! $request->expectsJson();

        if ($request->isMethodSafe() || ! $isPage) {
            abort(403, $message);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back(303)->withErrors(['form' => $message]);
    }
}
