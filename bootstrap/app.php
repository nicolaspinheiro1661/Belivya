<?php

use App\Http\Middleware\AddCorrelationId;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\SetTeamUrlDefaults;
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
        $middleware->append([
            AddCorrelationId::class,
            SetSecurityHeaders::class,
        ]);

        $middleware->web(append: [
            SetTeamUrlDefaults::class,
        ]);

        // Meta posts WhatsApp status webhooks without a CSRF token; the
        // controller authenticates them with the X-Hub-Signature-256 HMAC.
        $middleware->validateCsrfTokens(except: [
            'webhooks/whatsapp',
            'webhooks/mercadopago',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
