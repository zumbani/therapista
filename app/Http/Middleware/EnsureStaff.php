<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Staff see personal information, so two-factor sign-in is not optional for them. */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->can(Permission::AccessAdmin->value), 403);

        if (! $user->hasEnabledTwoFactorAuthentication() && ! app()->environment('local')) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Turn on two-factor authentication to open the administration area.']);

            return to_route('security.edit');
        }

        return $next($request);
    }
}
