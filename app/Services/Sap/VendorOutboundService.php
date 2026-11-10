<?php

namespace App\Services\Sap;

use App\Models\Vendor;
use App\Support\IntegrationLogger;
use Illuminate\Http\Request;
use RuntimeException;

class VendorOutboundService
{
    public function __construct(private SapClient $client) {}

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
            $result = $this->client->post(
                (string) config('services.sap.vendor_create_path', 'vendor/create'),
                $payload
            );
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

        $ok = $result['status'] >= 200 && $result['status'] < 300;
        $vendorCode = $ok ? $this->extractVendorCode($result['json']) : null;

        $this->log($request, $vendor, [
            'status' => $ok ? 'success' : 'failed',
            'http_status' => $result['status'],
            'request_payload' => $payload,
            'response_payload' => $result['json'] ?? ['raw' => $result['body']],
            'error_message' => $ok ? null : 'SAP returned HTTP ' . $result['status'],
            'duration_ms' => $result['duration_ms'],
        ]);

        if (! $ok) {
            $message = $this->extractMessage($result['json'], $result['body']);
            throw new RuntimeException(
                'SAP rejected the vendor (HTTP ' . $result['status'] . '): ' . mb_substr($message, 0, 500)
            );
        }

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

        return ['vendor_code' => $vendorCode, 'status' => $result['status'], 'response' => $result];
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

        return [
            'VendorInbound' => [
                'VendorRole' => $this->cut($defaults['vendor_role'] ?? 'FN00', 4),
                'VendorAccountGroup' => $this->cut($vendor->account_group ?: ($defaults['account_group'] ?? 'SUP'), 4),
                'CompanyCode' => $this->cut($vendor->company_code ?: ($defaults['company_code'] ?? '1000'), 4),
                'PurchaseOrganization' => $this->cut($vendor->purchase_org ?: ($defaults['purchase_organization'] ?? '1000'), 4),
                'Items' => [[
                    'Email' => $this->cut($vendor->email, 50),
                    'CountryRegionKey' => $this->cut($vendor->country, 2),
                    'Name' => $this->cut($vendor->name, 35),
                    'Name1' => $this->cut($meta['name1'] ?? $vendor->name, 35),
                    'City' => $this->cut($vendor->city, 35),
                    'PostCode' => $this->cut($vendor->post_code, 10),
                    'Region' => $this->cut($vendor->region, 3),
                    'SearchTerm' => $this->cut($vendor->search_term, 10),
                    'Street' => $this->cut($vendor->street, 35),
                    'Language' => $this->cut($vendor->language ?: ($defaults['language'] ?? 'EN'), 2),
                    'ReconAccount' => $this->cut($meta['recon_account'] ?? ($defaults['recon_account'] ?? '0016000000'), 10),
                    'SortKey' => $this->cut($meta['sort_key'] ?? ($defaults['sort_key'] ?? '001'), 3),
                    'Currency' => $this->cut($vendor->currency ?: ($defaults['currency'] ?? 'BDT'), 3),
                    'GRBasedInvoiceVerification' => $this->cut($meta['gr_based_invoice_verification'] ?? ($defaults['gr_based_invoice'] ?? 'X'), 1),
                    'SupplierSchemaGroup' => $this->cut($meta['supplier_schema_group'] ?? ($defaults['supplier_schema_group'] ?? '01'), 2),
                    'PaymentTerms' => $this->cut($vendor->payment_terms ?: ($defaults['payment_terms'] ?? 'Z030'), 4),
                    'ReturnSupplier' => $this->cut($meta['return_supplier'] ?? '', 1),
                ]],
            ],
        ];
    }

    /** Look for the assigned vendor code in a range of plausible SAP response shapes. */
    private function extractVendorCode(?array $json): ?string
    {
        if (! is_array($json)) {
            return null;
        }

        $candidates = ['LIFNR', 'VendorCode', 'vendor_code', 'SupplierCode', 'supplier_code', 'Vendor', 'Code', 'code'];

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

    private function extractMessage(?array $json, string $fallback): string
    {
        if (is_array($json)) {
            foreach (['message', 'Message', 'error', 'Error', 'detail', 'details', 'errors'] as $key) {
                if (isset($json[$key])) {
                    $value = $json[$key];

                    return is_string($value) ? $value : (string) json_encode($value);
                }
            }
        }

        return $fallback !== '' ? $fallback : 'Unknown error';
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
