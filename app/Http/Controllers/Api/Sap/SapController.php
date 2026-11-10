<?php

namespace App\Http\Controllers\Api\Sap;

use App\Http\Controllers\Controller;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class SapController extends Controller
{
    protected function elapsed(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }

    protected function fail(
        Request $request,
        string $operation,
        array $body,
        array $errors,
        float $start,
        ?string $ref = null,
        int $status = 422,
        ?string $logError = null
    ): JsonResponse {
        $response = [
            'status' => 'error',
            'message' => $status === 422 ? 'Validation failed' : 'Unable to process the request.',
            'errors' => $errors,
        ];

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => 'failed',
            'http_status' => $status,
            'request_payload' => $body,
            'response_payload' => $response,
            'error_message' => $logError ?? 'Validation failed',
            'duration_ms' => $this->elapsed($start),
            'external_ref' => $ref,
        ]);

        return response()->json($response, $status);
    }
}
