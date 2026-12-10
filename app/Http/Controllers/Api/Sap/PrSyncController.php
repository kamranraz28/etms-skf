<?php

namespace App\Http\Controllers\Api\Sap;

use App\Models\DocType;
use App\Models\Pr;
use App\Models\PrItemAssignment;
use App\Models\PurchaseGroup;
use App\Services\Sap\PrMapper;
use App\Services\Sap\SapPayload;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrSyncController extends SapController
{
    /**
     * Receive one or more purchase requisitions (PR_ETender).
     *
     * A single object keeps the original response shape. An array (under
     * "PR_ETender" or bare) is processed as a batch.
     */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $wrapped = SapPayload::get($body, ['PR_ETender'], $body);
        $operation = 'pr.sync';

        if (! is_array($wrapped)) {
            return $this->fail($request, $operation, $body, [
                'payload' => ['The request body must be a JSON object or array.'],
            ], $start);
        }

        $docTypes = DocType::pluck('description', 'code')->all();
        $purchaseGroups = PurchaseGroup::pluck('description', 'code')->all();

        if (array_is_list($wrapped)) {
            if ($wrapped === []) {
                return $this->fail($request, $operation, $body, [
                    'PR_ETender' => ['At least one purchase requisition is required.'],
                ], $start);
            }

            return $this->handleBatch(
                $request, $wrapped, $body, $operation, $start, $docTypes, $purchaseGroups
            );
        }

        // Existing single-requisition behaviour and response shape.
        $result = $this->processPr($wrapped, $docTypes, $purchaseGroups);

        if ($result['status'] === 'failed') {
            return $this->fail(
                $request,
                $operation,
                $body,
                $result['errors'],
                $start,
                $result['pr_number'],
                isset($result['database_error']) ? 500 : 422,
                $result['database_error'] ?? null
            );
        }

        $response = [
            'status' => 'success',
            'message' => $result['status'] === 'created' ? 'PR created' : 'PR updated',
            'data' => [
                'id' => $result['id'],
                'pr_number' => $result['pr_number'],
                'created' => $result['status'] === 'created',
                'items' => $result['items'],
                'items_replaced' => $result['items_replaced'],
                'warning' => $result['warning'],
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
            'external_ref' => $result['pr_number'],
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Process a list of PRs. Valid rows are stored; invalid rows are reported
     * individually. HTTP: 201 all created, 200 no failures, 207 partial, 422 all failed.
     */
    private function handleBatch(
        Request $request,
        array $requisitions,
        array $body,
        string $operation,
        float $start,
        array $docTypes,
        array $purchaseGroups
    ): JsonResponse {
        $results = [];
        $created = 0;
        $updated = 0;
        $failed = 0;
        $errors = [];

        foreach ($requisitions as $index => $payload) {
            if (! is_array($payload)) {
                $failed++;
                $errors[$index] = ['payload' => ['Each purchase requisition must be an object.']];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'pr_number' => null,
                    'errors' => $errors[$index],
                ];
                continue;
            }

            $result = $this->processPr($payload, $docTypes, $purchaseGroups);

            if ($result['status'] === 'failed') {
                $failed++;
                $errors[$index] = $result['errors'];
                $results[] = [
                    'index' => $index,
                    'status' => 'failed',
                    'pr_number' => $result['pr_number'] ?? null,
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
                'pr_number' => $result['pr_number'],
                'items' => $result['items'],
                'items_replaced' => $result['items_replaced'],
                'warning' => $result['warning'],
            ];
        }

        $total = count($requisitions);
        $processed = $created + $updated;
        $status = $failed === 0 ? 'success' : ($processed > 0 ? 'partial' : 'error');
        $message = $failed === 0
            ? "Processed $total requisition(s): $created created, $updated updated."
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
            'error_message' => $failed > 0 ? "$failed of $total requisition(s) failed" : null,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $created,
            'records_updated' => $updated,
            'external_ref' => "$total requisition(s)",
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Validate and upsert a single requisition.
     *
     * @return array{status: string, errors?: array, pr_number?: ?string, id?: int, items?: int, items_replaced?: bool, warning?: ?string, database_error?: string}
     */
    private function processPr(array $payload, array $docTypes, array $purchaseGroups): array
    {
        $prNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseRequisition', 'BANFN']));

        $errors = [];
        if (! $prNumber) {
            $errors['PurchaseRequisition'] = ['The PurchaseRequisition field is required.'];
        }
        if (SapPayload::items($payload) === []) {
            $errors['Items'] = ['At least one PR item is required.'];
        }
        if ($errors !== []) {
            return [
                'status' => 'failed',
                'errors' => $errors,
                'pr_number' => $prNumber,
            ];
        }

        $mapped = PrMapper::fromSap($payload, $docTypes, $purchaseGroups);

        try {
            $existing = Pr::where('pr_number', $prNumber)->first();
            $itemsReplaced = false;
            $warning = null;

            if ($existing === null) {
                $pr = Pr::create([
                    ...$mapped['header'],
                    'items' => $mapped['items'],
                    'status' => 'new',
                ]);
                $created = true;
                $itemsReplaced = true;
            } else {
                $pr = $existing;

                // The PR is ERP master data, but items are locked once a tender or
                // CS already references their positions — replacing them would
                // break item_index-based assignments.
                $hasAssignments = PrItemAssignment::where('pr_id', $pr->id)->exists();

                $header = $mapped['header'];
                if ($hasAssignments) {
                    $warning = 'PR items were not replaced because tender/CS assignments already exist for this requisition.';
                } else {
                    $header['items'] = $mapped['items'];
                    $itemsReplaced = true;
                }

                $pr->update($header);
                $created = false;
            }
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'errors' => ['database' => ['Unable to store the purchase requisition.']],
                'pr_number' => $prNumber,
                'database_error' => $e->getMessage(),
            ];
        }

        $pr->refresh();

        return [
            'status' => $created ? 'created' : 'updated',
            'id' => $pr->id,
            'pr_number' => $pr->pr_number,
            'items' => count($pr->items ?? []),
            'items_replaced' => $itemsReplaced,
            'warning' => $warning,
        ];
    }
}
