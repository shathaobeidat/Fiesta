<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsCustomer;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sanctum SPA authentication: requests from the Fiesta frontend / admin pages
        // (SANCTUM_STATEFUL_DOMAINS) get session cookies + CSRF protection on the API routes.
        // Stripe's webhook is not a stateful domain, so it is not affected by CSRF.
        $middleware->statefulApi();

        // API error messages in the visitor's language (the React app sends Accept-Language).
        $middleware->api(append: [SetLocaleFromRequest::class]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'customer' => EnsureUserIsCustomer::class,
            'vendor' => \App\Http\Middleware\EnsureUserIsVendor::class,
            'customer_or_vendor' => \App\Http\Middleware\EnsureUserIsCustomerOrVendor::class,
        ]);

        $middleware->redirectGuestsTo('/admin/login');
        $middleware->redirectUsersTo('/admin/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API calls always receive JSON errors (401, 403, 404, 422, 419...).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
