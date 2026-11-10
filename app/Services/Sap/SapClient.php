<?php

namespace App\Services\Sap;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SapClient
{
    /**
     * POST a JSON payload to the configured SAP outbound endpoint.
     *
     * @return array{status:int, body:string, json:array|null, duration_ms:int}
     */
    public function post(string $path, array $payload): array
    {
        $base = (string) config('services.sap.base_url');
        if ($base === '') {
            throw new RuntimeException('SAP base URL is not configured (SAP_BASE_URL).');
        }

        $url = rtrim($base, '/') . '/' . ltrim($path, '/');
        $start = microtime(true);

        $request = Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.sap.timeout', 30))
            ->withOptions(['verify' => (bool) config('services.sap.verify_ssl', true)]);

        $mode = (string) config('services.sap.auth_mode', 'bearer');
        if ($mode === 'bearer') {
            $token = (string) config('services.sap.outbound_token');
            if ($token !== '') {
                $request = $request->withToken($token);
            }
        } elseif ($mode === 'basic') {
            $request = $request->withBasicAuth(
                (string) config('services.sap.username'),
                (string) config('services.sap.password')
            );
        } elseif ($mode === 'apikey') {
            $key = (string) config('services.sap.outbound_api_key');
            if ($key !== '') {
                $request = $request->withHeaders(['X-API-Key' => $key]);
            }
        }

        try {
            $response = $request->post($url, $payload);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not reach SAP: ' . $e->getMessage(), 0, $e);
        }

        return [
            'status' => $response->status(),
            'body' => $response->body(),
            'json' => $response->json(),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ];
    }
}
