<?php

declare(strict_types=1);

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureSupplySyncToken;
use App\Http\Middleware\SupplyAdminAuth;
use App\Http\Middleware\SupplyVendorAuth;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA mode: requests from a configured stateful domain get a
        // session and CSRF protection, so the React app authenticates with an
        // HttpOnly cookie instead of a token in reachable storage.
        $middleware->statefulApi();

        /*
         * The cart token is not encrypted, on purpose.
         *
         * Cookie encryption only runs for requests Sanctum considers
         * "stateful" -- ones carrying an Origin or Referer it recognises.
         * With the token encrypted, a request without those headers cannot
         * decrypt its own cookie, so the shopper is handed a brand new empty
         * basket and the old one is orphaned holding stock. Cart identity
         * must not depend on how the request happened to be labelled.
         *
         * The token is a random UUID that grants nothing but access to that
         * one basket: no personal data, no money, no account. It is the same
         * exposure every guest-cart system accepts, and far less than the
         * session cookie sitting beside it, which stays encrypted.
         */
        $middleware->encryptCookies(except: ['cart_token']);

        $middleware->alias([
            'admin.access' => EnsureAdminAccess::class,
            'account.active' => EnsureAccountIsActive::class,
            'supply.sync' => EnsureSupplySyncToken::class,
            'supply.vendor' => SupplyVendorAuth::class,
            'supply.admin' => SupplyAdminAuth::class,
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One error shape across the whole API: { message, code?, errors? }.
        // The frontend can then handle failures generically instead of
        // special-casing every endpoint.
        $exceptions->render(function (BusinessRuleException $e) {
            return $e->render();
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage() ?: 'You are not allowed to do that.',
                'code' => 'forbidden',
            ], 403);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Unauthenticated.',
                'code' => 'unauthenticated',
            ], 401);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Record not found.',
                'code' => 'not_found',
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Endpoint not found.',
                'code' => 'not_found',
            ], 404);
        });
    })->create();
