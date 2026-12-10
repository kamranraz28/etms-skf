<?php

namespace App\Http\Controllers\Api\Sap;

use App\Models\Po;
use App\Models\PurchaseGroup;
use App\Services\Sap\PoMapper;
use App\Services\Sap\SapPayload;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PoSyncController extends SapController
{
    /**
     * Receive one or more purchase orders (PO_ETender).
     *
     * A single object keeps the original response shape. An array (under
     * "PO_ETender" or bare) is processed as a batch.
     */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $wrapped = SapPayload::get($body, ['PO_ETender'], $body);
        $operation = 'po.sync';

        if (! is_array($wrapped)) {
            return $this->fail($request, $operation, $body, [
                'payload' => ['The request body must be a JSON object or array.'],
            ], $start);
        }

        $purchaseGroups = PurchaseGroup::pluck('description', 'code')->all();

        if (array_is_list($wrapped)) {
            if ($wrapped === []) {
                return $this->fail($request, $operation, $body, [
                    'PO_ETender' => ['At least one purchase order is required.'],
                ], $start);
            }

            return $this->handleBatch($request, $wrapped, $body, $operation, $start, $purchaseGroups);
        }

        // Existing single-order behaviour and response shape.
        $result = $this->processPo($wrapped, $purchaseGroups);

        if ($result['status'] === 'failed') {
            return $this->fail(
                $request,
                $operation,
                $body,
                $result['errors'],
                $start,
                $result['po_number'],
                isset($result['database_error']) ? 500 : 422,
                $result['database_error'] ?? null
            );
        }

        $response = [
            'status' => 'success',
            'message' => $result['status'] === 'created' ? 'PO created' : 'PO updated',
            'data' => [
                'id' => $result['id'],
                'po_number' => $result['po_number'],
                'vendor_erp_code' => $result['vendor_erp_code'],
                'created' => $result['status'] === 'created',
                'items' => $result['items'],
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
            'external_ref' => $result['po_number'],
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Process a list of POs. Valid rows are stored; invalid rows are reported
     * individually. HTTP: 201 all created, 200 no failures, 207 partial, 422 all failed.
     */
    private function handleBatch(
        Request $request,
        array $orders,
        array $body,
        string $operation,
        float $start,
        array $purchaseGroups
    ): JsonResponse {
        $results = [];
        $created = 0;
        $updated = 0;
        $failed = 0;
        $errors = [];

        foreach ($orders as $index => $payload) {
            if (! is_array($payload)) {
                $failed++;
                $errors[$index] = ['payload' => ['Each purchase order must be an object.']];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'po_number' => null,
                    'errors' => $errors[$index],
                ];
                continue;
            }

            $result = $this->processPo($payload, $purchaseGroups);

            if ($result['status'] === 'failed') {
                $failed++;
                $errors[$index] = $result['errors'];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'po_number' => $result['po_number'] ?? null,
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
                'po_number' => $result['po_number'],
                'vendor_erp_code' => $result['vendor_erp_code'],
                'items' => $result['items'],
            ];
        }

        $total = count($orders);
        $processed = $created + $updated;
        $status = $failed === 0 ? 'success' : ($processed > 0 ? 'partial' : 'error');
        $message = $failed === 0
            ? "Processed $total purchase order(s): $created created, $updated updated."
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
            'error_message' => $failed > 0 ? "$failed of $total purchase order(s) failed" : null,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $created,
            'records_updated' => $updated,
            'external_ref' => "$total purchase order(s)",
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Validate and upsert a single purchase order.
     *
     * @return array{status: string, errors?: array, po_number?: ?string, id?: int, vendor_erp_code?: ?string, items?: int, database_error?: string}
     */
    private function processPo(array $payload, array $purchaseGroups): array
    {
        $poNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseOrderNo', 'EBELN']));

        $errors = [];
        if (! $poNumber) {
            $errors['PurchaseOrderNo'] = ['The PurchaseOrderNo field is required.'];
        }
        if (SapPayload::items($payload) === []) {
            $errors['Items'] = ['At least one PO item is required.'];
        }
        if ($errors !== []) {
            return [
                'status' => 'failed',
                'errors' => $errors,
                'po_number' => $poNumber,
            ];
        }

        $mapped = PoMapper::fromSap($payload, $purchaseGroups);

        try {
            $existing = Po::where('po_number', $poNumber)->first();

            if ($existing === null) {
                $po = Po::create([
                    ...$mapped['header'],
                    'items' => $mapped['items'],
                    'status' => 'new',
                ]);
                $created = true;
            } else {
                $po = $existing;
                $po->update([
                    ...$mapped['header'],
                    'items' => $mapped['items'],
                ]);
                $created = false;
            }
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'errors' => ['database' => ['Unable to store the purchase order.']],
                'po_number' => $poNumber,
                'database_error' => $e->getMessage(),
            ];
        }

        $po->refresh();

        return [
            'status' => $created ? 'created' : 'updated',
            'id' => $po->id,
            'po_number' => $po->po_number,
            'vendor_erp_code' => $po->vendor_erp_code,
            'items' => count($po->items ?? []),
        ];
    }
}
