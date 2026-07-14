<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust ngrok as a reverse proxy so Laravel knows the original
        // request came in over HTTPS (X-Forwarded-Proto) even though
        // php artisan serve itself only ever sees plain HTTP internally.
        // Without this, Laravel generates http:// form actions/URLs on an
        // https:// page, causing "not secure" warnings and broken
        // CSRF/session cookies (since SESSION_SECURE_COOKIE requires https).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR |
            Request::HEADER_X_FORWARDED_HOST |
            Request::HEADER_X_FORWARDED_PORT |
            Request::HEADER_X_FORWARDED_PROTO);

        $middleware->validateCsrfTokens(except: [
            'reset-password',
        ]);
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckPasswordChange::class);
        $middleware->redirectUsersTo(function ($request) {
            $user = auth()->user();
            return match($user->role) {
                'admin'          => '/admin/dashboard',
                'barangay_staff' => '/barangay/dashboard',
                default          => '/login',
            };
        });
        $middleware->alias([
            'role'     => \App\Http\Middleware\RoleMiddleware::class,
            'api.role' => \App\Http\Middleware\ApiRoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();