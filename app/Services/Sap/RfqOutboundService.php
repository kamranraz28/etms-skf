<?php

namespace App\Services\Sap;

use App\Models\Cs;
use App\Models\Material;
use App\Models\SapRfq;
use App\Models\Vendor;
use App\Services\ApiHub\ApiHubClient;
use App\Support\IntegrationLogger;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Sends an approved CS to SAP as one RFQ per vendor (the SAP RFQ header has a
 * single Vendor field). Create is sent once; Maintain pushes later changes.
 *
 * The sap_rfqs row acts as a small lock: status moves pending -> sending ->
 * sent/failed so a double click cannot create two RFQs in SAP.
 */
class RfqOutboundService
{
    public function __construct(private ApiHubClient $client) {}

    public function create(Cs $cs, Vendor $vendor, ?Request $request = null): array
    {
        return $this->send($cs, $vendor, 'create', $request ?? request());
    }

    public function maintain(Cs $cs, Vendor $vendor, ?Request $request = null): array
    {
        return $this->send($cs, $vendor, 'maintain', $request ?? request());
    }

    private function send(Cs $cs, Vendor $vendor, string $action, Request $request): array
    {
        $reference = substr('C' . $cs->id . 'V' . $vendor->id, 0, 10);

        if ($cs->status !== 'approved') {
            throw $this->preflight($request, $action, $reference, 'Only an approved comparative statement can be sent to SAP.');
        }
        if (! $vendor->erp_code) {
            throw $this->preflight($request, $action, $reference, 'Vendor "' . $vendor->name . '" has no ERP code. Create or link it in SAP first.');
        }

        $cs->loadMissing(['tender.pr', 'selections.bid']);
        $pr = $cs->tender->pr;
        if (! $pr) {
            throw $this->preflight($request, $action, $reference, 'This comparative statement has no purchase requisition.');
        }

        $selections = $cs->selections
            ->where('vendor_id', $vendor->id)
            ->where('selected', true)
            ->filter(fn ($s) => (float) $s->qty > 0)
            ->sortBy('item_index')
            ->values();

        if ($selections->isEmpty()) {
            throw $this->preflight($request, $action, $reference, 'No awarded items for vendor "' . $vendor->name . '".');
        }

        $sync = SapRfq::firstOrCreate(
            ['cs_id' => $cs->id, 'vendor_id' => $vendor->id],
            ['etender_reference' => $reference, 'status' => 'pending']
        );

        // A claim older than 5 minutes is considered abandoned (e.g. process
        // died mid-request) and may be retried.
        $stale = $sync->status === 'sending'
            && $sync->updated_at !== null
            && $sync->updated_at->lt(now()->subMinutes(5));

        if ($action === 'create' && $sync->status === 'sent') {
            throw $this->preflight($request, $action, $reference, 'RFQ already sent to SAP. Use Maintain to push the latest changes.');
        }
        if ($action === 'create' && $sync->status === 'sending' && ! $stale) {
            throw $this->preflight($request, $action, $reference, 'An RFQ send is already in progress for this vendor.');
        }
        if ($action === 'maintain' && ! in_array($sync->status, ['sent', 'sending'], true)) {
            throw $this->preflight($request, $action, $reference, 'Send the RFQ to SAP first before maintaining it.');
        }
        if ($action === 'maintain' && $sync->status === 'sending' && ! $stale) {
            throw $this->preflight($request, $action, $reference, 'An RFQ update is already in progress for this vendor.');
        }

        $allowedFrom = $action === 'create' ? ['pending', 'failed'] : ['sent'];
        if ($stale) {
            $allowedFrom[] = 'sending';
        }

        $claimed = SapRfq::whereKey($sync->id)->whereIn('status', $allowedFrom)->update([
            'status' => 'sending',
            'last_action' => $action,
            'last_error' => null,
        ]);

        if (! $claimed) {
            throw $this->preflight($request, $action, $reference, 'Another RFQ operation is already in progress. Try again.');
        }

        $sync->refresh();

        $payload = null;

        try {
            $prItems = $pr->items ?? [];
            $currency = $selections->first()->bid->currency ?? 'BDT';

            $quantityKey = $action === 'create' ? 'RFQQuantity' : 'POQuantity';
            $items = [];
            foreach ($selections as $selection) {
                $items[] = $this->item($selection, $prItems[$selection->item_index] ?? [], $pr, $quantityKey);
            }

            $payload = $action === 'create'
                ? $this->createPayload($cs, $vendor, $pr, $currency, $sync->etender_reference, $items)
                : $this->maintainPayload($cs, $vendor, $pr, $currency, $sync, $items);

            $result = $this->client->push(
                $action === 'create' ? 'rfq_create' : 'rfq_maintain',
                $payload
            );
        } catch (\Throwable $e) {
            $this->markFailed($sync, $action, null, $e->getMessage());
            $this->log($request, $action, $sync, $payload, null, false, $e->getMessage());
            throw $e;
        }

        $ok = (bool) $result['ok'];
        $rfqNumber = $ok ? $this->extractRfqNumber($result['receiver']) : null;
        $error = $ok ? null : $this->hubError($result);

        $sync->fill([
            'status' => $ok ? 'sent' : ($action === 'create' ? 'failed' : 'sent'),
            'last_action' => $action,
            'last_http_status' => $result['http_status'],
            'last_error' => $error,
            'last_synced_at' => now(),
        ]);
        if ($rfqNumber !== null) {
            $sync->sap_rfq_number = $rfqNumber;
        }
        $sync->save();

        $this->log($request, $action, $sync, $payload, $result, $ok, $error);

        if (! $ok) {
            throw new RuntimeException(
                'API Hub rejected the RFQ (HTTP ' . $result['http_status'] . '): ' . mb_substr((string) $error, 0, 500)
            );
        }

        return [
            'rfq_number' => $sync->sap_rfq_number,
            'status' => $result['http_status'],
            'items' => count($items),
            'response' => $result,
        ];
    }

    private function item($selection, array $prItem, $pr, string $quantityKey): array
    {
        $materialCode = $prItem['material_code'] ?? null;
        $baseUom = $materialCode
            ? Material::where('material_number', $materialCode)->value('base_uom')
            : null;
        $baseUom = $baseUom ?: ($prItem['unit'] ?? 'EA');

        $itemNo = $prItem['item_no'] ?? str_pad((string) ($selection->item_index + 1), 5, '0', STR_PAD_LEFT);

        return [
            'ItemNo' => (string) $itemNo,
            'MaterialCode' => (string) ($materialCode ?? ''),
            $quantityKey => number_format((float) $selection->qty, 3, '.', ''),
            'BaseUnitOfMeasure' => $baseUom,
            'DeliveryDate' => $this->date($prItem['delivery_date'] ?? now()->addDays(14)),
            'NetPrice' => number_format((float) $selection->unit_price, 2, '.', ''),
            'Per' => '1',
            'OrderUnitOfMeasure' => $baseUom,
            'PlantCode' => (string) ($prItem['plant_code'] ?? ''),
            'IsReturnGoods' => 'N',
            'PurchaseRequisition' => (string) ($pr->pr_number ?? ''),
            'PurchaseRequisitionItemNo' => (string) ($prItem['item_no'] ?? ''),
            'ItemText' => (string) ($prItem['item_text'] ?? $prItem['name'] ?? ''),
        ];
    }

    private function createPayload(Cs $cs, Vendor $vendor, $pr, string $currency, string $reference, array $items): array
    {
        return ['Create_RFQ' => [
            'DocumentType' => (string) config('services.sap.rfq_document_type', 'AN'),
            'Vendor' => $vendor->erp_code,
            'DocumentDate' => $this->date($cs->approved_at ?? now()),
            'PurchaseOrganization' => $pr->purchase_org ?: (string) config('services.sap.vendor_defaults.purchase_organization', '1000'),
            'PurchaseGroup' => (string) ($pr->purchase_group ?? ''),
            'CompanyCode' => (string) config('services.sap.rfq_company_code', '1100'),
            'Currency' => $currency,
            'QuotationDeadline' => $this->date($cs->tender->deadline ?? now()->addDays(7)),
            'ETenderReference' => $reference,
            'Items' => $items,
        ]];
    }

    private function maintainPayload(Cs $cs, Vendor $vendor, $pr, string $currency, SapRfq $sync, array $items): array
    {
        $payload = [
            'DocumentType' => (string) config('services.sap.rfq_maintain_document_type', 'AN'),
            'Vendor' => $vendor->erp_code,
            'DocumentDate' => $this->date($cs->approved_at ?? now()),
            'PurchaseOrganization' => $pr->purchase_org ?: (string) config('services.sap.vendor_defaults.purchase_organization', '1000'),
            'PurchaseGroup' => (string) ($pr->purchase_group ?? ''),
            'CompanyCode' => (string) config('services.sap.rfq_company_code', '1100'),
            'Currency' => $currency,
            'ETenderReference' => $sync->etender_reference,
        ];

        // Maintain needs a way to identify the RFQ; include the SAP number when
        // the create response returned one.
        if ($sync->sap_rfq_number) {
            $payload['RFQNumber'] = $sync->sap_rfq_number;
        }

        // The Maintain sample uses a singular "Item" array.
        $payload['Item'] = $items;

        return ['Maintain_RFQ' => $payload];
    }

    /** Format all RFQ dates as DD.MM.YYYY. */
    private function date(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('d.m.Y');
        }

        try {
            return \Carbon\Carbon::parse($value)->format('d.m.Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function preflight(Request $request, string $action, string $reference, string $message): RuntimeException
    {
        IntegrationLogger::record($request, [
            'direction' => 'outbound',
            'operation' => 'rfq.' . $action,
            'external_ref' => $reference,
            'status' => 'failed',
            'http_status' => null,
            'request_payload' => null,
            'response_payload' => ['error' => $message],
            'error_message' => $message,
        ]);

        return new RuntimeException($message);
    }

    private function markFailed(SapRfq $sync, string $action, ?int $httpStatus, string $error): void
    {
        $sync->fill([
            // A failed create can be retried; a failed maintain keeps the RFQ
            // marked as sent so the admin can retry Maintain.
            'status' => $action === 'create' ? 'failed' : 'sent',
            'last_action' => $action,
            'last_http_status' => $httpStatus,
            'last_error' => $error,
            'last_synced_at' => now(),
        ])->save();
    }

    private function log(
        Request $request,
        string $action,
        SapRfq $sync,
        ?array $payload,
        ?array $result,
        ?bool $ok,
        ?string $error
    ): void {
        IntegrationLogger::record($request, [
            'direction' => 'outbound',
            'operation' => 'rfq.' . $action,
            'external_ref' => $sync->etender_reference,
            'status' => $ok ? 'success' : 'failed',
            'http_status' => $result['http_status'] ?? null,
            'request_payload' => $payload,
            'response_payload' => $result ? [
                'hub' => $result['hub_response'] ?? null,
                'receiver' => $result['receiver'] ?? null,
            ] : null,
            'error_message' => $error,
            'duration_ms' => $result['duration_ms'] ?? null,
        ]);
    }

    /** Look for the RFQ document number in the receiver's response. */
    private function extractRfqNumber(mixed $json): ?string
    {
        if (is_string($json)) {
            $decoded = json_decode($json, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $json = $decoded;
            }
        }

        if (! is_array($json)) {
            return null;
        }

        $keys = ['RFQNumber', 'RFQNo', 'RFQNo.', 'EBELN', 'DocumentNumber', 'document_number', 'AVISO'];

        $look = function (array $data, int $depth = 0) use (&$look, $keys): ?string {
            foreach ($keys as $key) {
                if (isset($data[$key]) && is_scalar($data[$key])) {
                    $value = trim((string) $data[$key]);
                    if ($value !== '') {
                        return $value;
                    }
                }
            }

            if ($depth >= 2) {
                return null;
            }

            foreach ($data as $value) {
                if (! is_array($value)) {
                    continue;
                }

                if (array_is_list($value)) {
                    foreach ($value as $row) {
                        if (is_array($row) && ($found = $look($row, $depth + 1)) !== null) {
                            return $found;
                        }
                    }
                } elseif (($found = $look($value, $depth + 1)) !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $look($json);
    }

    private function hubError(array $result): string
    {
        $message = trim((string) ($result['message'] ?? 'API Hub delivery failed'));
        $receiver = $result['receiver'] ?? null;

        if (is_string($receiver)) {
            $decoded = json_decode($receiver, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $receiver = $decoded;
            }
        }

        if (is_array($receiver)) {
            foreach (['message', 'Message', 'error', 'Error', 'detail', 'details', 'errors'] as $key) {
                if (! isset($receiver[$key])) {
                    continue;
                }
                $value = $receiver[$key];
                $text = is_string($value) ? $value : (string) json_encode($value);
                if ($text !== '' && stripos($message, $text) === false) {
                    $message .= ': ' . $text;
                }
                break;
            }
        }

        return $message !== '' ? $message : 'API Hub delivery failed';
    }
}
