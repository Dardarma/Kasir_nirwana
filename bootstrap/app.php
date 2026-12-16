<?php

use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\PreventSearchIndexing;
use App\Http\Middleware\PreserveListQuery;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: null,
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // cloudflared connects to the local Nginx origin. Trust only its scheme,
        // never a forwarded host supplied by the client.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->prepend(PreventSearchIndexing::class);
        $middleware->web(append: [EnsureAccountIsActive::class, PreserveListQuery::class]);
        $middleware->alias([
            'permission' => EnsureUserHasPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReportDuplicates();
        $exceptions->context(function (): array {
            $request = app()->bound('request') ? request() : null;
            $route = $request?->route();
            if (! $route) {
                return [];
            }

            // Do not include request bodies, query strings, tokens or credentials.
            // Laravel already attaches the authenticated user's ID and stack trace.
            return [
                'http_method' => $request->method(),
                'route' => $route->getName() ?? $route->uri(),
                'action' => $route->getActionName(),
                'resource_id' => is_numeric($route->parameter('id')) ? $route->parameter('id') : null,
            ];
        });
    })
    ->create();
