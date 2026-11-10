<?php

namespace App\Http\Controllers\Api\Sap;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Services\Sap\MaterialMasterMapper;
use App\Services\Sap\SapPayload;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaterialMasterController extends Controller
{
    /** Create (or re-send) a material master record. */
    public function store(Request $request): JsonResponse
    {
        return $this->handle($request, partial: false);
    }

    /** Apply a partial change to an existing material master record. */
    public function change(Request $request): JsonResponse
    {
        return $this->handle($request, partial: true);
    }

    private function handle(Request $request, bool $partial): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $payload = SapPayload::unwrap($body, 'material_master_ETender');
        $operation = $partial ? 'material-master.change' : 'material-master.create';

        $materialNumber = SapPayload::string(SapPayload::get($payload, ['MaterialNumber', 'MATNR']));
        $description = SapPayload::string(SapPayload::get($payload, ['MaterialDescription', 'MAKTX']));

        $errors = [];
        if (! $materialNumber) {
            $errors['MaterialNumber'] = ['The MaterialNumber field is required.'];
        } elseif (mb_strlen($materialNumber) > 40) {
            $errors['MaterialNumber'] = ['The MaterialNumber may not be greater than 40 characters.'];
        }
        if (! $partial && ! $description) {
            $errors['MaterialDescription'] = ['The MaterialDescription field is required.'];
        }

        if ($errors !== []) {
            return $this->fail($request, $operation, $body, $errors, $start, $materialNumber);
        }

        try {
            $existing = Material::where('material_number', $materialNumber)->first();

            // A change for a material we have never seen is treated as a create,
            // so a missed "create" call does not leave a hole in the master data.
            $material = Material::updateOrCreate(
                ['material_number' => $materialNumber],
                MaterialMasterMapper::fromSap($payload, $partial && $existing !== null)
            );
        } catch (\Throwable $e) {
            return $this->fail(
                $request, $operation, $body,
                ['database' => ['Unable to store the material master record.']],
                $start, $materialNumber, 500, $e->getMessage()
            );
        }

        $response = [
            'status' => 'success',
            'message' => $existing ? 'Material updated' : 'Material created',
            'data' => [
                'id' => $material->id,
                'material_number' => $material->material_number,
                'created' => $existing === null,
                'plants' => count($material->plants ?? []),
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
            'external_ref' => $materialNumber,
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
