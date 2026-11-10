<?php

namespace App\Services\Sap;

class VendorMapper
{
    /**
     * Map one SAP vendor item (plus header defaults) to ETMS vendor columns.
     */
    public static function fromSapItem(array $item, array $header = []): array
    {
        $name = SapPayload::string(SapPayload::get($item, ['Name', 'VendorName', 'NAME1']))
            ?? SapPayload::string(SapPayload::get($item, ['Name1']));

        $email = SapPayload::string(SapPayload::get($item, ['Email', 'SMTP_ADDR', 'E-Mail']));
        $erpCode = SapPayload::string(SapPayload::get($item, ['LIFNR', 'SupplierCode', 'Vendor', 'VendorCode']));

        $headerValue = fn (array $keys) => SapPayload::get($item, $keys) ?? SapPayload::get($header, $keys);

        return [
            'name' => $name,
            'email' => $email,
            'erp_code' => $erpCode,
            'country' => SapPayload::string(SapPayload::get($item, ['CountryRegionKey', 'LAND1'])),
            'city' => SapPayload::string(SapPayload::get($item, ['City', 'ORT01'])),
            'post_code' => SapPayload::string(SapPayload::get($item, ['PostCode', 'PSTLZ'])),
            'region' => SapPayload::string(SapPayload::get($item, ['Region', 'REGIO'])),
            'street' => SapPayload::string(SapPayload::get($item, ['Street', 'STRAS'])),
            'search_term' => SapPayload::string(SapPayload::get($item, ['SearchTerm', 'SORTL'])),
            'language' => SapPayload::string(SapPayload::get($item, ['Language', 'SPRAS'])),
            'account_group' => SapPayload::string($headerValue(['VendorAccountGroup', 'KTOKK'])),
            'company_code' => SapPayload::string($headerValue(['CompanyCode', 'BUKRS'])),
            'purchase_org' => SapPayload::string($headerValue(['PurchaseOrganization', 'EKORG'])),
            'currency' => SapPayload::string($headerValue(['Currency', 'WAERS'])),
            'payment_terms' => SapPayload::string($headerValue(['PaymentTerms', 'ZTERM'])),
            'vendor_role' => SapPayload::string(SapPayload::get($item, ['VendorRole']) ?? SapPayload::get($header, ['VendorRole'])),
            'erp_meta' => array_filter([
                'name1' => SapPayload::string(SapPayload::get($item, ['Name1'])),
                'recon_account' => SapPayload::string(SapPayload::get($item, ['ReconAccount', 'AKONT'])),
                'sort_key' => SapPayload::string(SapPayload::get($item, ['SortKey', 'ZUAWA'])),
                'gr_based_invoice_verification' => SapPayload::string(SapPayload::get($item, ['GRBasedInvoiceVerification', 'WEBRE'])),
                'supplier_schema_group' => SapPayload::string(SapPayload::get($item, ['SupplierSchemaGroup', 'KALSK'])),
                'return_supplier' => SapPayload::string(SapPayload::get($item, ['ReturnSupplier', 'KZRET'])),
            ], fn ($v) => $v !== null),
            'source' => 'sap',
            'synced_at' => now(),
        ];
    }
}
