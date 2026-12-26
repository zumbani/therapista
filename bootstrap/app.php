<?php

use App\Exceptions\BillingException;
use App\Exceptions\BookingException;
use App\Exceptions\EntitlementException;
use App\Http\Middleware\ApplyImpersonation;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureEmailConfirmed;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitImpersonation;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Signature-checked in the controller instead.
        $middleware->validateCsrfTokens(except: ['webhooks/payfast']);
        $middleware->append(SecurityHeaders::class);

        $middleware->alias(['verified' => EnsureEmailConfirmed::class]);
        // Before anything that asks who is signed in.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ApplyImpersonation::class);

        $middleware->web(append: [
            ApplyImpersonation::class,
            EnsureAccountActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            LimitImpersonation::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Rules the person broke, not faults: say so on the form and keep them out of the log.
        $rules = [BookingException::class, BillingException::class, EntitlementException::class];
        $exceptions->dontReport($rules);
        $exceptions->render(function (BookingException|BillingException|EntitlementException $exception, Request $request) {
            return $request->is('api/*') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'))
                ? response()->json(['message' => $exception->getMessage()], 422)
                : back()->withErrors(['form' => $exception->getMessage()])->withInput();
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() === 419) {
                return back()->withErrors(['form' => 'This page was open for a long time. Please try again.']);
            }

            $hasPage = in_array($response->getStatusCode(), [403, 404, 429, 500, 503], true) && ! $request->is('api/*')
                && (! $request->expectsJson() || $request->hasHeader('X-Inertia'));

            // Developers keep the debug page for real errors.
            if (! $hasPage || (config('app.debug') && $response->getStatusCode() === 500)) {
                return $response;
            }

            // Some errors happen before the middleware has shared what the layout needs,
            // and a failing database must not break the page that says something failed.
            if (Inertia::getShared('auth') === null) {
                Inertia::share(rescue(
                    fn () => app(HandleInertiaRequests::class)->share($request),
                    fn () => HandleInertiaRequests::withoutDatabase(),
                    report: false,
                ));
            }

            return Inertia::render('Error', [
                'status' => $response->getStatusCode(),
                'message' => $exception instanceof HttpExceptionInterface && $response->getStatusCode() === 403 ? $exception->getMessage() : null,
            ])->toResponse($request)->setStatusCode($response->getStatusCode());
        });
    })->create();
