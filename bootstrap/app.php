<?php

use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'staff' => EnsureStaff::class,
            'security.headers' => SecurityHeaders::class,
        ]);
        $middleware->append(SecurityHeaders::class);   // global, so 404 and other error pages carry the headers too
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin*') ? route('login', ['to' => 'admin']) : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->isStaff() ? route('admin.dashboard') : route('account.dashboard'));
        // Cart cookie is a random token; it must not be encrypted so CartService can read it raw.
        $middleware->encryptCookies(except: ['zaari_cart', 'zaari_lead', 'zaari_lead_x']);
        // Meta's webhook cannot carry a CSRF token; it is authenticated by its HMAC signature instead.
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A page that is not found may have moved: look for a 301 (only now, so normal requests cost nothing extra).
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
            if (! $request->isMethod('GET') || $request->is('admin/*', 'api/*')) return null;
            try { $hit = app(\App\Services\RedirectService::class)->resolve($request->path()); } catch (\Throwable $x) { return null; }

            return $hit ? redirect()->away($hit[0], $hit[1]) : null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
