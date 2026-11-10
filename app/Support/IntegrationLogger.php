<?php

namespace App\Support;

use App\Models\IntegrationLog;
use Illuminate\Http\Request;

class IntegrationLogger
{
    /**
     * Persist one SAP integration call. IP and a fingerprint of the supplied
     * secret are captured automatically; never store the secret itself.
     */
    public static function record(Request $request, array $data): IntegrationLog
    {
        $key = (string) ($request->header('X-API-Key') ?? $request->bearerToken() ?? '');

        return IntegrationLog::create([
            'direction' => $data['direction'] ?? 'inbound',
            'operation' => $data['operation'],
            'external_ref' => $data['external_ref'] ?? null,
            'status' => $data['status'] ?? 'success',
            'http_status' => $data['http_status'] ?? null,
            'request_payload' => $data['request_payload'] ?? null,
            'response_payload' => $data['response_payload'] ?? null,
            'error_message' => $data['error_message'] ?? null,
            'duration_ms' => $data['duration_ms'] ?? null,
            'ip' => $request->ip(),
            'token_fingerprint' => $key !== '' ? substr(hash('sha256', $key), 0, 16) : null,
            'records_created' => $data['records_created'] ?? 0,
            'records_updated' => $data['records_updated'] ?? 0,
        ]);
    }
}
