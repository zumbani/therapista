<?php

namespace App\Providers;

use App\Admin\ResourceRegistry;
use App\Models\User;
use App\Services\Billing\PayFastGateway;
use App\Services\Billing\PaymentGateway;
use App\Services\Impersonation;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, PayFastGateway::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(ResourceRegistry::class);
        $this->app->scoped(Impersonation::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set here because bootstrap/app.php runs before the configuration is loaded.
        TrustProxies::at(config('therapista.trusted_proxies'));

        $this->configureDefaults();
        $this->configureRateLimiting();

        // The default link would carry the stored fingerprint instead of the address.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => route('password.reset', ['token' => $token, 'email' => $user->email]));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        if (app()->isProduction()) {
            URL::forceHttps();
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(8),
        );
    }

    /** Public forms: a few a minute per address, and a daily ceiling per email. */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('enquiries', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perDay(30)->by('email:'.Str::lower($request->string('email')->toString()).$request->ip()),
        ]);
        RateLimiter::for('bookings', fn (Request $request) => [
            Limit::perMinute(6)->by('ip:'.$request->ip()),
            Limit::perDay(15)->by('email:'.Str::lower($request->string('email')->toString()).$request->ip()),
        ]);
    }
}
