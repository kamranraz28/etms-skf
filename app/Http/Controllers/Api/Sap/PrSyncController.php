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
    /** Receive purchase requisitions from the ERP (PR_ETender). */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $payload = SapPayload::unwrap($body, 'PR_ETender');
        $operation = 'pr.sync';

        $prNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseRequisition', 'BANFN']));

        $errors = [];
        if (! $prNumber) {
            $errors['PurchaseRequisition'] = ['The PurchaseRequisition field is required.'];
        }
        if (SapPayload::items($payload) === []) {
            $errors['Items'] = ['At least one PR item is required.'];
        }
        if ($errors !== []) {
            return $this->fail($request, $operation, $body, $errors, $start, $prNumber);
        }

        $docTypes = DocType::pluck('description', 'code')->all();
        $purchaseGroups = PurchaseGroup::pluck('description', 'code')->all();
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
            return $this->fail(
                $request, $operation, $body,
                ['database' => ['Unable to store the purchase requisition.']],
                $start, $prNumber, 500, $e->getMessage()
            );
        }

        $pr->refresh();
        $response = [
            'status' => 'success',
            'message' => $created ? 'PR created' : 'PR updated',
            'data' => [
                'id' => $pr->id,
                'pr_number' => $pr->pr_number,
                'created' => $created,
                'items' => count($pr->items ?? []),
                'items_replaced' => $itemsReplaced,
                'warning' => $warning,
            ],
        ];

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => 'success',
            'http_status' => $created ? 201 : 200,
            'request_payload' => $body,
            'response_payload' => $response,
            'duration_ms' => $this->elapsed($start),
            'records_created' => $created ? 1 : 0,
            'records_updated' => $created ? 0 : 1,
            'external_ref' => $prNumber,
        ]);

        return response()->json($response, $created ? 201 : 200);
    }
}
