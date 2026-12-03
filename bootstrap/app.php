<?php

use App\Http\Middleware\NegotiateMarkdown;
use App\Http\Middleware\NoindexNonProduction;
use App\Http\Middleware\TrustCloudflare;
use App\Support\ExpiredSetupKey;
use Illuminate\Auth\AuthenticationException;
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
        // Read the visitor's real IP from CF-Connecting-IP before rate limiters or loggers run.
        $middleware->prepend(TrustCloudflare::class);
        $middleware->append(NoindexNonProduction::class);
        $middleware->append(NegotiateMarkdown::class);
        // Form endpoints receive posts from other people's sites, so there is no CSRF token.
        // Stripe signs its webhooks instead.
        $middleware->validateCsrfTokens(except: ['f/*', 'stripe/*']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Agents calling the API or MCP always get JSON errors, whatever Accept header they send.
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*', 'mcp'));

        // An agent's setup key that ran out says so and how to go on, instead of a bare "Unauthenticated."
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return $request->is('api/*', 'mcp') ? ExpiredSetupKey::response($request) : null;
        });
    })->create();
