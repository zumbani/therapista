<?php

namespace App\Http\Middleware;

use App\Models\Therapist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the practice area to therapists and hands controllers their own record. */
class EnsureTherapist
{
    public function handle(Request $request, Closure $next): Response
    {
        $therapist = $request->user()?->therapist;
        abort_if($therapist === null, 403, 'This area is for therapist accounts.');

        $therapist->setRelation('user', $request->user());
        app()->instance(Therapist::class, $therapist);

        return $next($request);
    }
}
