<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionEntitlementService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * What the public layout needs when nothing else can be loaded.
     *
     * @return array<string, mixed>
     */
    public static function withoutDatabase(): array
    {
        $settings = fn (string $key) => config('therapista.settings')[$key]['default'];

        return [
            'name' => config('app.name'),
            'auth' => ['user' => null, 'area' => null, 'permissions' => [], 'unread' => 0],
            'features' => null,
            'site' => [
                'email' => $settings('contact.email'),
                'phone' => $settings('contact.phone'),
                'suicide_line' => $settings('crisis.suicide_line'),
                'mental_health_line' => $settings('crisis.mental_health_line'),
            ],
            'sidebarOpen' => true,
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $settings = app(Settings::class);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'first_name', 'last_name', 'email', 'phone', 'email_verified_at']),
                'area' => match (true) {
                    $user === null => null,
                    $user->isStaff() => 'admin',
                    $user->therapist !== null => 'therapist',
                    default => 'client',
                },
                'permissions' => $user?->isStaff() ? $user->getAllPermissions()->pluck('name') : [],
                'unread' => $user?->unreadNotifications()->count() ?? 0,
            ],
            // What the therapist's package includes, so menus never offer what it does not.
            'features' => fn () => $user?->therapist === null ? null : app(SubscriptionEntitlementService::class)->summary($user->therapist),
            'site' => [
                'email' => $settings->string('contact.email'),
                'phone' => $settings->string('contact.phone'),
                'suicide_line' => $settings->string('crisis.suicide_line'),
                'mental_health_line' => $settings->string('crisis.mental_health_line'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
