<?php

namespace App\Services;

use App\Enums\Permission;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * An administrator working in a therapist's own area. The session stays the
 * administrator's: each request checks their rights again and then acts as the
 * therapist until the response is ready. No password or login of the therapist
 * is involved.
 */
class Impersonation
{
    public const MINUTES = 60;

    private const KEY = 'impersonation';

    private ?User $admin = null;

    private ?Therapist $therapist = null;

    public function __construct(private readonly AuditLogger $audit) {}

    public function active(): bool
    {
        return $this->admin !== null;
    }

    public function admin(): ?User
    {
        return $this->admin;
    }

    public function therapist(): ?Therapist
    {
        return $this->therapist;
    }

    /** What clients write can reveal their health, so it stays between them and the therapist. */
    public function hidesClientMessages(): bool
    {
        return $this->active();
    }

    /** Why nobody may sign in as this therapist, or null when it is possible. */
    public function obstacle(Therapist $therapist): ?string
    {
        return match (true) {
            $therapist->trashed() || $therapist->user->trashed() => 'This account is closed.',
            $therapist->user->isSuspended() => 'Activate this account before you sign in as this therapist.',
            $therapist->user->isStaff() => 'You cannot sign in as a member of staff.',
            default => null,
        };
    }

    public function start(Request $request, Therapist $therapist, string $reason): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, ['admin' => $request->user()->id, 'therapist' => $therapist->id, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp(), 'noted' => []]);
        // Pages of the administration area must not come back with the Back button, nor the other way round.
        Inertia::clearHistory();
        $this->audit->record('impersonation.started', $therapist, $reason);
    }

    public function stop(Request $request, string $why = 'Returned to the administration area'): void
    {
        $therapist = $this->therapist ?? Therapist::withTrashed()->whereKey($request->session()->get(self::KEY)['therapist'] ?? null)->first();
        $this->release();
        $request->session()->forget(self::KEY);
        $request->session()->regenerate();
        Inertia::clearHistory();
        $this->audit->record('impersonation.ended', $therapist, $why);
    }

    public function isRequested(Request $request): bool
    {
        return $request->session()->has(self::KEY);
    }

    /** Acts as the therapist for this request. Returns why that is no longer allowed, if so. */
    public function apply(Request $request): ?string
    {
        $state = $request->session()->get(self::KEY);
        $admin = $request->user();
        $therapist = Therapist::with('user')->whereKey($state['therapist'])->first();

        $problem = match (true) {
            $admin === null || $admin->id !== $state['admin'] || $admin->isSuspended() || ! $admin->can(Permission::ImpersonateTherapists->value) => 'You can no longer sign in as this therapist.',
            $state['until'] <= now()->getTimestamp() => 'You were signed in as a therapist for an hour, so we brought you back. Sign in again if you need more time.',
            $therapist === null => 'This account is closed.',
            default => $this->obstacle($therapist),
        };

        if ($problem !== null) {
            return $problem;
        }

        $this->admin = $admin;
        $this->therapist = $therapist;
        $therapist->user->setRelation('therapist', $therapist);
        Auth::setUser($therapist->user);

        return null;
    }

    /** Gives the request back to the administrator, so the session is stored as theirs. */
    public function release(): void
    {
        if ($this->admin !== null) {
            Auth::setUser($this->admin);
        }

        $this->admin = $this->therapist = null;
    }

    /**
     * Records one step taken as the therapist. An article saves itself every few
     * seconds while someone types, so that is written down once per article.
     */
    public function note(Request $request, string $action): void
    {
        $route = $request->route();
        $name = (string) $route?->getName();
        $details = ['page' => $name === '' ? $request->path() : $name, 'method' => $request->method(), ...array_filter($route?->originalParameters() ?? [])];

        if ($name === 'therapist.articles.update') {
            $key = self::KEY.'.noted';
            $noted = $request->session()->get($key, []);

            if (in_array($request->path(), $noted, true)) {
                return;
            }

            $request->session()->put($key, [...$noted, $request->path()]);
        }

        $this->audit->record($action, $this->therapist, implode(' ', $details), $details);
    }
}
