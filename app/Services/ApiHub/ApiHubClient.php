<?php

namespace App\Services\ApiHub;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use App\Models\ApiEndpoint;
use App\Models\Setting;

/**
 * Client for the Transcom API Hub.
 *
 * ETMS authenticates as SENDER (e_tender) via GET /get_token, then posts the
 * business payload to /push_data. The Hub forwards it to the configured
 * receiver (skf_sap) using the apiName for the operation.
 */
class ApiHubClient
{
    /**
     * Push one payload to SAP through the API Hub.
     *
     * @return array{
     *   ok: bool,
     *   http_status: int,
     *   hub_status: ?string,
     *   message: string,
     *   receiver: mixed,
     *   hub_response: array,
     *   body: string,
     *   duration_ms: int
     * }
     */
    public function push(string $operation, array $payload): array
    {
        $endpoint = $this->endpoint($operation);

        if ($endpoint && ! $endpoint->is_active) {
            throw new RuntimeException(
                'API endpoint "' . $endpoint->name . '" is disabled. Enable it in API Endpoints.'
            );
        }

        $token = $this->token();
        $base = rtrim((string) config('services.apihub.base_url'), '/');
        $url = $base . '/push_data';
        $start = microtime(true);
        $apiName = $this->apiName($operation, $endpoint);

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.apihub.timeout', 30))
                ->withOptions(['verify' => (bool) config('services.apihub.verify_ssl', true)])
                ->withHeaders([
                    'sender' => $this->headerValue($endpoint?->sender, 'services.apihub.sender', 'e_tender'),
                    'receiver' => $this->headerValue($endpoint?->receiver, 'services.apihub.receiver', 'skf_sap'),
                    'companyId' => $this->headerValue($endpoint?->company_id, 'services.apihub.company_id', 'BLL'),
                    // API Hub object follows the API name unless the endpoint
                    // explicitly overrides it.
                    'object' => $endpoint?->object ?: $apiName,
                    'apiName' => $apiName,
                ])
                ->post($url, $payload);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not reach the API Hub: ' . $e->getMessage(), 0, $e);
        }

        $json = $response->json();
        if (! is_array($json)) {
            $json = [];
        }

        return [
            'ok' => $this->isSuccessful($response->status(), $json),
            'http_status' => $response->status(),
            'hub_status' => $json['status'] ?? null,
            'message' => (string) ($json['message'] ?? $response->body()),
            'receiver' => $this->decodeReceiver($json['response'] ?? null),
            'hub_response' => $json,
            'body' => $response->body(),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        ];
    }

    /** Obtain a bearer token from the API Hub (Basic auth with the SENDER account). */
    public function token(): string
    {
        $base = rtrim((string) config('services.apihub.base_url'), '/');
        $url = $base . '/get_token';

        try {
            $response = Http::withBasicAuth(
                (string) config('services.apihub.username'),
                (string) config('services.apihub.password')
            )
                ->acceptJson()
                ->timeout((int) config('services.apihub.timeout', 30))
                ->withOptions(['verify' => (bool) config('services.apihub.verify_ssl', true)])
                ->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException('Could not reach the API Hub token endpoint: ' . $e->getMessage(), 0, $e);
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException(
                'API Hub authentication failed (HTTP ' . $response->status() . '): '
                . mb_substr($response->body(), 0, 300)
            );
        }

        return $token;
    }

    private function apiName(string $operation, ?ApiEndpoint $endpoint = null): string
    {
        if ($endpoint) {
            $name = $this->useDev()
                ? ($endpoint->dev_api_name ?: $endpoint->api_name)
                : $endpoint->api_name;

            if (is_string($name) && trim($name) !== '') {
                return $name;
            }
        }

        $names = config('services.apihub.api_names.' . $operation);

        if (! is_array($names) || $names === []) {
            throw new RuntimeException('API Hub apiName is not configured for operation "' . $operation . '". Add it in API Endpoints.');
        }

        return $this->useDev() ? (string) ($names[1] ?? $names[0]) : (string) $names[0];
    }

    private function useDev(): bool
    {
        try {
            $setting = Setting::get('apihub_use_dev');
            if ($setting !== null) {
                return $setting === 'true';
            }
        } catch (\Throwable) {
            // Settings table not available yet; fall back to env.
        }

        return (bool) config('services.apihub.use_dev', false);
    }

    private function endpoint(string $operation): ?ApiEndpoint
    {
        try {
            return ApiEndpoint::where('operation', $operation)->first();
        } catch (\Throwable) {
            // The configuration table may not exist yet (e.g. during deploy).
            return null;
        }
    }

    private function headerValue(?string $value, string $configKey, string $default): string
    {
        return $value !== null && trim($value) !== ''
            ? $value
            : (string) config($configKey, $default);
    }

    private function isSuccessful(int $httpStatus, array $json): bool
    {
        if ($httpStatus < 200 || $httpStatus >= 300) {
            return false;
        }

        if (isset($json['status'])) {
            $status = strtolower((string) $json['status']);
            if (! in_array($status, ['successful', 'success', 'ok'], true)) {
                return false;
            }
        }

        // The Hub reports "Data Saved into API Hub" / "Data Saved" when the
        // receiver could not be reached or rejected the data.
        if (isset($json['message']) && stripos((string) $json['message'], 'successfully') === false) {
            return false;
        }

        return true;
    }

    /** The Hub returns the receiver's reply as a JSON string; decode it when possible. */
    private function decodeReceiver(mixed $response): mixed
    {
        if (is_string($response)) {
            $decoded = json_decode($response, true);

            return json_last_error() === JSON_ERROR_NONE ? $decoded : $response;
        }

        return $response;
    }
}
