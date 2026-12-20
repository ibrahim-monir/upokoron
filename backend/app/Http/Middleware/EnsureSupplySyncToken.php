<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the Supply Sync API (shared stock with the Upokoron Supply System).
 *
 * A single dedicated token, deliberately separate from admin/Sanctum login:
 * the caller is another system, not a person, and it must never gain admin
 * access by holding this credential.
 *
 * Safe default: when SUPPLY_SYNC_TOKEN is not configured the API is disabled
 * (503), never open. The token is compared with hash_equals and is never
 * logged.
 */
class EnsureSupplySyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = (string) config('upokoron.supply_sync.token', '');

        if ($configured === '') {
            return response()->json([
                'message' => 'Supply sync is not enabled on this server.',
                'code' => 'supply_sync_disabled',
            ], 503);
        }

        $presented = (string) $request->header('X-Supply-Sync-Token', '');

        if ($presented === '' || ! hash_equals($configured, $presented)) {
            Log::warning('supply_sync.auth_rejected', [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            return response()->json([
                'message' => 'Invalid supply sync token.',
                'code' => 'supply_sync_unauthorized',
            ], 401);
        }

        return $next($request);
    }
}
