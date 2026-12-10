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
    /** Create (or re-send) one or more material master records. */
    public function store(Request $request): JsonResponse
    {
        return $this->handle($request, partial: false);
    }

    /** Apply a partial change to one or more existing material master records. */
    public function change(Request $request): JsonResponse
    {
        return $this->handle($request, partial: true);
    }

    private function handle(Request $request, bool $partial): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $operation = $partial ? 'material-master.change' : 'material-master.create';

        // Accept the documented wrapper, the SAP "MaterialMaster" wrapper, or a
        // bare object/list. Both wrappers may contain a single material or a list.
        $wrapped = SapPayload::get($body, ['material_master_ETender', 'MaterialMaster'], $body);

        if (! is_array($wrapped)) {
            return $this->fail($request, $operation, $body, [
                'payload' => ['The request body must be a JSON object or array.'],
            ], $start);
        }

        if (array_is_list($wrapped)) {
            if ($wrapped === []) {
                return $this->fail($request, $operation, $body, [
                    'MaterialMaster' => ['At least one material is required.'],
                ], $start);
            }

            return $this->handleBatch($request, $wrapped, $partial, $body, $operation, $start);
        }

        // Existing single-material behaviour and response shape (backward compatible).
        $result = $this->processMaterial($wrapped, $partial);

        if ($result['status'] === 'failed') {
            return $this->fail(
                $request,
                $operation,
                $body,
                $result['errors'],
                $start,
                $result['material_number'],
                isset($result['database_error']) ? 500 : 422,
                $result['database_error'] ?? null
            );
        }

        $response = [
            'status' => 'success',
            'message' => $result['status'] === 'updated' ? 'Material updated' : 'Material created',
            'data' => [
                'id' => $result['id'],
                'material_number' => $result['material_number'],
                'created' => $result['status'] === 'created',
                'plants' => $result['plants'],
            ],
        ];

        $httpStatus = $result['status'] === 'created' ? 201 : 200;

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => 'success',
            'http_status' => $httpStatus,
            'request_payload' => $body,
            'response_payload' => $response,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $result['status'] === 'created' ? 1 : 0,
            'records_updated' => $result['status'] === 'updated' ? 1 : 0,
            'external_ref' => $result['material_number'],
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Process a list of materials. Valid rows are stored; invalid rows are
     * reported individually so one bad record does not reject the whole batch.
     *
     * HTTP status: 201 all created, 200 no failures, 207 partial, 422 all failed.
     */
    private function handleBatch(
        Request $request,
        array $materials,
        bool $partial,
        array $body,
        string $operation,
        float $start
    ): JsonResponse {
        $results = [];
        $created = 0;
        $updated = 0;
        $failed = 0;
        $errors = [];

        foreach ($materials as $index => $payload) {
            if (! is_array($payload)) {
                $failed++;
                $errors[$index] = ['payload' => ['Each material must be an object.']];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'material_number' => null,
                    'errors' => $errors[$index],
                ];
                continue;
            }

            $result = $this->processMaterial($payload, $partial);

            if ($result['status'] === 'failed') {
                $failed++;
                $errors[$index] = $result['errors'];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'material_number' => $result['material_number'] ?? null,
                    'errors' => $result['errors'],
                ];
                continue;
            }

            if ($result['status'] === 'updated') {
                $updated++;
            } else {
                $created++;
            }

            $results[] = [
                'index' => $index,
                'status' => $result['status'],
                'id' => $result['id'],
                'material_number' => $result['material_number'],
                'plants' => $result['plants'],
            ];
        }

        $total = count($materials);
        $processed = $created + $updated;
        $status = $failed === 0 ? 'success' : ($processed > 0 ? 'partial' : 'error');
        $message = $failed === 0
            ? "Processed $total material(s): $created created, $updated updated."
            : "$created created, $updated updated, $failed failed out of $total.";

        $response = [
            'status' => $status,
            'message' => $message,
            'data' => [
                'total' => $total,
                'created' => $created,
                'updated' => $updated,
                'failed' => $failed,
                'results' => $results,
            ],
        ];

        if ($errors !== []) {
            // Keep index keys as JSON object keys even when they are 0,1,2...
            $response['errors'] = (object) $errors;
        }

        $httpStatus = $failed === 0
            ? ($created > 0 && $updated === 0 ? 201 : 200)
            : ($processed > 0 ? 207 : 422);

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => $failed === 0 ? 'success' : 'failed',
            'http_status' => $httpStatus,
            'request_payload' => $body,
            'response_payload' => $response,
            'error_message' => $failed > 0 ? "$failed of $total material(s) failed" : null,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $created,
            'records_updated' => $updated,
            'external_ref' => "$total material(s)",
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Validate and upsert a single material.
     *
     * @return array{status: string, errors?: array, material_number?: ?string, id?: int, plants?: int, database_error?: string}
     */
    private function processMaterial(array $payload, bool $partial): array
    {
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
            return [
                'status' => 'failed',
                'errors' => $errors,
                'material_number' => $materialNumber,
            ];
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
            return [
                'status' => 'failed',
                'errors' => ['database' => ['Unable to store the material master record.']],
                'material_number' => $materialNumber,
                'database_error' => $e->getMessage(),
            ];
        }

        return [
            'status' => $existing ? 'updated' : 'created',
            'id' => $material->id,
            'material_number' => $material->material_number,
            'plants' => count($material->plants ?? []),
        ];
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
