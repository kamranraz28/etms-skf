<?php

namespace App\Http\Controllers\Api\Sap;

use App\Http\Controllers\Controller;
use App\Models\Mpn;
use App\Services\Sap\MpnMapper;
use App\Services\Sap\SapPayload;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MpnController extends Controller
{
    /** Create or update an MPN (manufacturer part number) mapping. */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $payload = SapPayload::unwrap($body, 'MPN_ETender');
        $operation = 'mpn.sync';

        $mpnNumber = SapPayload::string(SapPayload::get($payload, ['MPNMaterialNumber', 'MATNR']));

        if (! $mpnNumber) {
            return $this->fail($request, $operation, $body, [
                'MPNMaterialNumber' => ['The MPNMaterialNumber field is required.'],
            ], $start);
        }

        try {
            $existing = Mpn::where('mpn_material_number', $mpnNumber)->first();
            $mpn = Mpn::updateOrCreate(
                ['mpn_material_number' => $mpnNumber],
                MpnMapper::fromSap($payload)
            );
        } catch (\Throwable $e) {
            return $this->fail(
                $request, $operation, $body,
                ['database' => ['Unable to store the MPN record.']],
                $start, $mpnNumber, 500, $e->getMessage()
            );
        }

        $response = [
            'status' => 'success',
            'message' => $existing ? 'MPN updated' : 'MPN created',
            'data' => [
                'id' => $mpn->id,
                'mpn_material_number' => $mpn->mpn_material_number,
                'internal_material_no' => $mpn->internal_material_no,
                'created' => $existing === null,
            ],
        ];

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => 'success',
            'http_status' => $existing ? 200 : 201,
            'request_payload' => $body,
            'response_payload' => $response,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $existing ? 0 : 1,
            'records_updated' => $existing ? 1 : 0,
            'external_ref' => $mpnNumber,
        ]);

        return response()->json($response, $existing ? 200 : 201);
    }

    private function fail(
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

    private function elapsed(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
