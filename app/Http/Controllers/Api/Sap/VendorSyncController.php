<?php

namespace App\Http\Controllers\Api\Sap;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Services\Sap\SapPayload;
use App\Services\Sap\VendorMapper;
use App\Support\IntegrationLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VendorSyncController extends Controller
{
    /**
     * Receive vendors from the ERP.
     *
     * Supported envelopes:
     * - Vendor_Outbound with Items[] (documented flat format)
     * - VendorMaster[] (SAP vendor master format, each with nested statutory Items)
     * - A bare list or a single vendor object
     */
    public function store(Request $request): JsonResponse
    {
        $start = microtime(true);
        $body = $request->json()->all() ?: $request->all();
        $resolved = $this->vendorsFromBody($body);
        $items = $resolved['items'];
        $header = $resolved['header'];
        $operation = 'vendor.sync';

        if ($items === []) {
            return $this->fail($request, $operation, $body, [
                'Items' => ['At least one vendor is required.'],
            ], $start);
        }

        $created = 0;
        $updated = 0;
        $results = [];
        $errors = [];

        foreach ($items as $index => $item) {
            $mapped = VendorMapper::fromSapItem($item, $header ?? $item);

            if (! $mapped['name']) {
                $errors["Items.$index"] = ['Vendor name is required.'];
                continue;
            }

            try {
                $vendor = null;
                if (! empty($mapped['erp_code'])) {
                    $vendor = Vendor::where('erp_code', $mapped['erp_code'])->first();
                }
                if (! $vendor && ! empty($mapped['email'])) {
                    $vendor = Vendor::where('email', $mapped['email'])->first();
                }

                if ($vendor) {
                    $vendor->update($mapped);
                    $updated++;
                    $action = 'updated';
                } else {
                    // New ERP vendors start active; if a login account is needed
                    // an administrator can invite them from the Vendors page.
                    $vendor = Vendor::create([...$mapped, 'status' => 'active']);
                    $created++;
                    $action = 'created';
                }

                $results[] = [
                    'id' => $vendor->id,
                    'name' => $vendor->name,
                    'email' => $vendor->email,
                    'erp_code' => $vendor->erp_code,
                    'action' => $action,
                ];
            } catch (\Throwable $e) {
                $errors["Items.$index"] = ['Unable to store this vendor.'];
            }
        }

        $status = $errors === [] ? 'success' : (($created + $updated) > 0 ? 'partial' : 'failed');
        $httpStatus = $status === 'failed' ? 422 : 200;

        $response = [
            'status' => $status,
            'message' => $status === 'failed'
                ? 'No vendors were stored.'
                : "Vendors processed: {$created} created, {$updated} updated.",
            'data' => [
                'created' => $created,
                'updated' => $updated,
                'vendors' => $results,
            ],
        ];
        if ($errors !== []) {
            $response['errors'] = $errors;
        }

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => $status,
            'http_status' => $httpStatus,
            'request_payload' => $body,
            'response_payload' => $response,
            'error_message' => $errors === [] ? null : json_encode($errors),
            'duration_ms' => $this->elapsed($start),
            'records_created' => $created,
            'records_updated' => $updated,
        ]);

        return response()->json($response, $httpStatus);
    }

    /**
     * Resolve vendor entries from the supported SAP envelopes.
     *
     * @return array{items: array<int, array>, header: ?array}
     */
    private function vendorsFromBody(array $body): array
    {
        // Actual SAP vendor master format: { "VendorMaster": [ {vendor}, ... ] }
        $vendorMaster = SapPayload::get($body, ['VendorMaster']);
        if (is_array($vendorMaster)) {
            $items = array_is_list($vendorMaster) ? $vendorMaster : [$vendorMaster];

            return [
                'items' => array_values(array_filter($items, 'is_array')),
                'header' => null,
            ];
        }

        // Documented ETMS format: { "Vendor_Outbound": { "Items": [ {vendor}, ... ] } }
        $payload = SapPayload::get($body, ['Vendor_Outbound'], $body);

        if (! is_array($payload)) {
            return ['items' => [], 'header' => null];
        }

        if (array_is_list($payload)) {
            return [
                'items' => array_values(array_filter($payload, 'is_array')),
                'header' => null,
            ];
        }

        $items = SapPayload::items($payload);
        if ($items !== []) {
            return ['items' => $items, 'header' => $payload];
        }

        // A bare single vendor object.
        return ['items' => [$payload], 'header' => $payload];
    }

    private function fail(
        Request $request,
        string $operation,
        array $body,
        array $errors,
        float $start,
        ?string $ref = null,
        int $status = 422
    ): JsonResponse {
        $response = [
            'status' => 'error',
            'message' => 'Validation failed',
            'errors' => $errors,
        ];

        IntegrationLogger::record($request, [
            'operation' => $operation,
            'status' => 'failed',
            'http_status' => $status,
            'request_payload' => $body,
            'response_payload' => $response,
            'error_message' => 'Validation failed',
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
