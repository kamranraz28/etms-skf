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
    /** Receive purchase orders from the ERP (PO_ETender). */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $payload = SapPayload::unwrap($body, 'PO_ETender');
        $operation = 'po.sync';

        $poNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseOrderNo', 'EBELN']));

        $errors = [];
        if (! $poNumber) {
            $errors['PurchaseOrderNo'] = ['The PurchaseOrderNo field is required.'];
        }
        if (SapPayload::items($payload) === []) {
            $errors['Items'] = ['At least one PO item is required.'];
        }
        if ($errors !== []) {
            return $this->fail($request, $operation, $body, $errors, $start, $poNumber);
        }

        $purchaseGroups = PurchaseGroup::pluck('description', 'code')->all();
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
            return $this->fail(
                $request, $operation, $body,
                ['database' => ['Unable to store the purchase order.']],
                $start, $poNumber, 500, $e->getMessage()
            );
        }

        $po->refresh();
        $response = [
            'status' => 'success',
            'message' => $created ? 'PO created' : 'PO updated',
            'data' => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'vendor_erp_code' => $po->vendor_erp_code,
                'created' => $created,
                'items' => count($po->items ?? []),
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
            'external_ref' => $poNumber,
        ]);

        return response()->json($response, $created ? 201 : 200);
    }
}
