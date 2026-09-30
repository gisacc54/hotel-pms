<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/admin.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);

        // Production sits behind a load balancer: list its IPs so throttling and audit IPs are real.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: null);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Logs out other sessions of a user when their password changes.
        $middleware->authenticateSessions();

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'idle' => EnforceIdleTimeout::class,
            'pw' => EnsurePasswordChanged::class,
        ]);

        // Order: session, CSRF → Inertia (so shared props exist even for 404s from route-model
        // binding, and auth redirects become 303) → auth → active → idle → password change →
        // route-model binding → can:.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, HandleInertiaRequests::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, EnsureUserIsActive::class);
        $middleware->appendToPriorityList(EnsureUserIsActive::class, EnforceIdleTimeout::class);
        $middleware->appendToPriorityList(EnforceIdleTimeout::class, EnsurePasswordChanged::class);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Admin pages get the styled Error page (inside the layout when logged in) instead of the
        // framework's plain pages. Anything else (storage, health check, webhooks) is untouched.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('admin', 'admin/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status === 419) {
                return back(303)->with('error', __('ui.errors.page_expired'));
            }

            // Inertia must follow redirects after PUT/PATCH/DELETE with GET.
            if ($status === 302 && $request->header('X-Inertia') && in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)) {
                return $response->setStatusCode(303);
            }

            $styled = in_array($status, [403, 404], true) || (in_array($status, [500, 503], true) && ! config('app.debug'));

            if (! $styled) {
                return $response;
            }

            try {
                if (Inertia::getShared('app') === null) {
                    app(HandleInertiaRequests::class)->shareForErrorPage($request);
                }

                Inertia::setRootView('admin');

                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            } catch (Throwable) {
                return $response;
            }
        });
    })->create();
