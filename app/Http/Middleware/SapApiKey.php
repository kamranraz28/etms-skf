<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SapApiKey
{
    /**
     * Authenticate SAP system calls with a shared secret key.
     * The key is supplied in the X-API-Key header (or a bearer token).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.sap.api_key');

        if ($expected === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'SAP integration is not configured (SAP_API_KEY missing).',
            ], 503);
        }

        $provided = (string) ($request->header('X-API-Key') ?? $request->bearerToken() ?? '');

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized.',
            ], 401);
        }

        $allowed = config('services.sap.allowed_ips', []);
        if (is_array($allowed) && $allowed !== [] && ! in_array($request->ip(), $allowed, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Caller IP is not allowed.',
            ], 403);
        }

        return $next($request);
    }
}
