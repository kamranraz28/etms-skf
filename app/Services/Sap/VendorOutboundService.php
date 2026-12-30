<?php

namespace App\Services\Sap;

use App\Models\Vendor;
use App\Models\VendorAccountGroup;
use App\Services\ApiHub\ApiHubClient;
use App\Support\IntegrationLogger;
use Illuminate\Http\Request;
use RuntimeException;

class VendorOutboundService
{
    public function __construct(private ApiHubClient $client) {}

    /**
     * Send a missing ETMS vendor to SAP (VendorInbound) and store the code SAP assigns.
     *
     * @return array{vendor_code:?string, status:int, response:array}
     */
    public function create(Vendor $vendor, ?Request $request = null): array
    {
        $request ??= request();

        $missing = $this->missingFields($vendor);
        if ($missing !== []) {
            $this->log($request, $vendor, [
                'status' => 'failed',
                'http_status' => null,
                'request_payload' => null,
                'response_payload' => ['errors' => $missing],
                'error_message' => 'Missing required vendor fields: ' . implode(', ', $missing),
            ]);

            throw new RuntimeException('Complete these vendor fields before sending to SAP: ' . implode(', ', $missing) . '.');
        }

        $payload = $this->payload($vendor);

        try {
            $result = $this->client->push('vendor_create', $payload);
        } catch (\Throwable $e) {
            $this->log($request, $vendor, [
                'status' => 'failed',
                'http_status' => null,
                'request_payload' => $payload,
                'response_payload' => null,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }

        $ok = (bool) $result['ok'];
        // SAP returns the assigned code as BpNumber/VendorNo in the receiver
        // reply (also mirrored under hub.response). Use it as the ERP vendor code.
        $vendorCode = $ok
            ? ($this->extractVendorCode($result['receiver'])
                ?? $this->extractVendorCode($result['hub_response'] ?? null))
            : null;
        $error = $ok ? null : $this->hubError($result);

        if (! $ok) {
            $this->log($request, $vendor, [
                'status' => 'failed',
                'http_status' => $result['http_status'],
                'request_payload' => $payload,
                'response_payload' => [
                    'hub' => $result['hub_response'],
                    'receiver' => $result['receiver'],
                ],
                'error_message' => $error,
                'duration_ms' => $result['duration_ms'],
            ]);

            throw new RuntimeException(
                'API Hub rejected the vendor (HTTP ' . $result['http_status'] . '): ' . mb_substr((string) $error, 0, 500)
            );
        }

        try {
            if ($vendorCode !== null) {
                $vendor->update([
                    'erp_code' => $vendorCode,
                    'source' => 'sap',
                    'synced_at' => now(),
                ]);
            } else {
                // SAP accepted the request but did not return a code we can recognise.
                $vendor->update(['synced_at' => now()]);
            }
        } catch (\Throwable $e) {
            $message = $vendorCode !== null
                ? 'SAP returned vendor code ' . $vendorCode . ', but that code is already assigned to another vendor in ETMS. Please reconcile the ERP codes.'
                : 'The vendor was delivered to SAP, but the local record could not be updated: ' . $e->getMessage();

            $this->log($request, $vendor, [
                'status' => 'failed',
                'http_status' => $result['http_status'],
                'request_payload' => $payload,
                'response_payload' => [
                    'hub' => $result['hub_response'],
                    'receiver' => $result['receiver'],
                ],
                'error_message' => $message,
                'duration_ms' => $result['duration_ms'],
            ]);

            throw new RuntimeException($message);
        }

        $this->log($request, $vendor, [
            'status' => 'success',
            'http_status' => $result['http_status'],
            'request_payload' => $payload,
            'response_payload' => [
                'hub' => $result['hub_response'],
                'receiver' => $result['receiver'],
            ],
            'duration_ms' => $result['duration_ms'],
        ]);

        return ['vendor_code' => $vendorCode, 'status' => $result['http_status'], 'response' => $result];
    }

    /** Vendor fields SAP requires before a vendor can be created. */
    public function missingFields(Vendor $vendor): array
    {
        $required = [
            'name' => 'Name',
            'email' => 'Email',
            'country' => 'Country',
            'city' => 'City',
            'post_code' => 'Post Code',
            'region' => 'Region',
            'street' => 'Street',
            'search_term' => 'Search Term',
        ];

        $missing = [];
        foreach ($required as $field => $label) {
            if (trim((string) $vendor->{$field}) === '') {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    public function payload(Vendor $vendor): array
    {
        $defaults = config('services.sap.vendor_defaults', []);
        $meta = $vendor->erp_meta ?? [];
        $accountGroup = $this->cut($vendor->account_group ?: ($defaults['account_group'] ?? 'SUP'), 4);

        // Account-group mapping drives the vendor master header fields.
        $mapping = null;
        if ($accountGroup !== '') {
            try {
                $mapping = VendorAccountGroup::where('code', $accountGroup)->first();
            } catch (\Throwable) {
                // Mapping table unavailable; fall back to the vendor/default values.
            }
        }

        $purchaseOrg = $mapping?->purchase_organization
            ?: $vendor->purchase_org
            ?: ($defaults['purchase_organization'] ?? '1000');
        $reconAccount = $mapping?->recon_account
            ?: ($meta['recon_account'] ?? '160000');
        $supplierSchemaGroup = $mapping?->supplier_schema_group
            ?: ($meta['supplier_schema_group'] ?? ($defaults['supplier_schema_group'] ?? '01'));
        $paymentTerms = $mapping?->payment_terms
            ?: ($vendor->payment_terms ?: 'Z007');

        return [
            'VendorMaster' => [[
                'Email' => $this->cut($vendor->email, 50),
                'VendorAccountGroup' => $accountGroup,
                'CountryRegionKey' => $this->cut($vendor->country, 2),
                'VendorName' => $this->cut($vendor->name, 35),
                'City' => $this->cut($vendor->city, 35),
                'PostCode' => $this->cut($vendor->post_code, 10),
                'Region' => $this->cut($vendor->region, 3),
                'SearchTerm' => $this->cut($vendor->search_term, 10),
                'Street' => $this->cut($vendor->street, 35),
                'Language' => $this->cut($vendor->language ?: ($defaults['language'] ?? 'EN'), 2),
                'CompanyCode' => '1100',
                'ReconAccount' => $this->cut($reconAccount, 10),
                'SortKey' => $this->cut($meta['sort_key'] ?? ($defaults['sort_key'] ?? '001'), 3),
                'PurchaseOrganization' => $this->cut($purchaseOrg, 4),
                'Currency' => $this->cut($vendor->currency ?: ($defaults['currency'] ?? 'BDT'), 3),
                'GRBasedInvoiceVerification' => $this->cut($meta['gr_based_invoice_verification'] ?? ($defaults['gr_based_invoice'] ?? 'X'), 1),
                'SupplierSchemaGroup' => $this->cut($supplierSchemaGroup, 2),
                'PaymentTermsPurchasing' => $this->cut($paymentTerms, 4),
                'ReturnSupplier' => $this->cut($meta['return_supplier'] ?? '', 1),
                'ExternalBPNumber' => $this->cut($meta['external_bp_number'] ?? '', 20),
                'Items' => [[
                    'VATRegistrationNumber' => $this->cut($meta['vat_registration_number'] ?? '', 20),
                    'PersonsNID' => $this->cut($vendor->nid, 20),
                    'BINRegistrationNumber' => $this->cut($vendor->bin, 20),
                    'TINRegistrationNumber' => $this->cut($vendor->tin_no, 20),
                    'TradeLicenseNumber' => $this->cut($vendor->trade_license_no, 50),
                ]],
            ]],
        ];
    }

    /** Look for the assigned vendor code in the receiver's response. */
    private function extractVendorCode(mixed $json): ?string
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

        $candidates = [
            'BpNumber', 'BPNumber', 'bp_number',
            'VendorNo', 'vendor_no', 'VendorNumber', 'vendor_number',
            'LIFNR', 'VendorCode', 'vendor_code', 'SupplierCode', 'supplier_code',
            'Vendor', 'Code', 'code',
        ];

        $look = function (array $data, int $depth = 0) use (&$look, $candidates): ?string {
            foreach ($candidates as $key) {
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

            foreach (['VendorInbound', 'vendorInbound', 'data', 'Data', 'result', 'Result', 'response', 'Response', 'Items', 'items', 'vendor', 'Vendor'] as $nested) {
                if (! isset($data[$nested]) || ! is_array($data[$nested])) {
                    continue;
                }

                if (array_is_list($data[$nested])) {
                    foreach ($data[$nested] as $row) {
                        if (is_array($row) && ($found = $look($row, $depth + 1)) !== null) {
                            return $found;
                        }
                    }
                } elseif (($found = $look($data[$nested], $depth + 1)) !== null) {
                    return $found;
                }
            }

            // Fallback: scan any nested array (e.g. a differently named envelope).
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

    private function log(Request $request, Vendor $vendor, array $data): void
    {
        IntegrationLogger::record($request, [
            'direction' => 'outbound',
            'operation' => 'vendor.create',
            'external_ref' => $vendor->id . ':' . $vendor->name,
            ...$data,
        ]);
    }

    private function cut(mixed $value, int $length): string
    {
        return mb_substr(trim((string) $value), 0, $length);
    }
}
