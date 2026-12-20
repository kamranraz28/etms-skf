<?php

namespace App\Services\Sap;

use App\Models\VendorAccountGroup;

class VendorMapper
{
    /**
     * Map one SAP vendor item (plus header defaults) to ETMS vendor columns.
     */
    public static function fromSapItem(array $item, array $header = []): array
    {
        $name = SapPayload::string(SapPayload::get($item, ['Name', 'VendorName', 'NAME1']))
            ?? SapPayload::string(SapPayload::get($item, ['Name1']));

        $email = SapPayload::string(SapPayload::get($item, ['Email', 'EmailAddress', 'SMTP_ADDR', 'E-Mail']));
        $erpCode = SapPayload::string(SapPayload::get($item, ['LIFNR', 'SupplierNumber', 'SupplierNo', 'SupplierCode', 'Vendor', 'VendorCode']));

        // The SAP VendorMaster payload nests statutory data in the vendor's
        // first "Items" entry; Vendor_Outbound sends those fields flat.
        $statutory = SapPayload::items($item)[0] ?? [];
        $stat = fn (array $keys) => SapPayload::get($statutory, $keys) ?? SapPayload::get($item, $keys);

        $headerValue = fn (array $keys) => SapPayload::get($item, $keys) ?? SapPayload::get($header, $keys);

        $accountGroup = SapPayload::string($headerValue(['VendorAccountGroup', 'KTOKK']));
        $payloadPurchaseOrg = SapPayload::string($headerValue(['PurchaseOrganization', 'EKORG']));

        // SAP account groups carry the default purchase organization and
        // header values (schema group, recon account, payment terms).
        $mapping = null;
        if ($accountGroup) {
            try {
                $mapping = VendorAccountGroup::where('code', $accountGroup)->first();
            } catch (\Throwable) {
                // Table not available during deploy; fall back to the payload.
            }
        }
        $payloadPaymentTerms = SapPayload::string($headerValue(['PaymentTerms', 'PaymentTermsPurchasing', 'ZTERM']));
        $payloadReconAccount = SapPayload::string(SapPayload::get($item, ['ReconAccount', 'AKONT']));
        $payloadSchemaGroup = SapPayload::string(SapPayload::get($item, ['SupplierSchemaGroup', 'KALSK']));

        return [
            'name' => $name,
            'email' => $email,
            'phone' => SapPayload::string(SapPayload::get($item, ['Phone', 'PhoneNumber', 'Telephone', 'TEL_NUMBER'])),
            'erp_code' => $erpCode,
            'bin' => SapPayload::string($stat(['BINRegistrationNumber', 'BIN', 'BINNo', 'STCD1'])),
            'trade_license_no' => SapPayload::string($stat(['TradeLicenseNumber', 'TradeLicenseNo', 'TradeLicense', 'TradeLicenseNumberDesc'])),
            'tin_no' => SapPayload::string($stat(['TINRegistrationNumber', 'TIN', 'TINNo', 'STCD2'])),
            'proprietor_name' => SapPayload::string($stat(['ProprietorName', 'OwnerName', 'Proprietor'])),
            'nid' => SapPayload::string($stat(['PersonsNID', 'NID', 'NIDNumber', 'NationalID'])),
            'country' => SapPayload::string(SapPayload::get($item, ['CountryRegionKey', 'LAND1'])),
            'city' => SapPayload::string(SapPayload::get($item, ['City', 'ORT01'])),
            'post_code' => SapPayload::string(SapPayload::get($item, ['PostCode', 'PSTLZ'])),
            'region' => SapPayload::string(SapPayload::get($item, ['Region', 'REGIO'])),
            'street' => SapPayload::string(SapPayload::get($item, ['Street', 'STRAS'])),
            'search_term' => SapPayload::string(SapPayload::get($item, ['SearchTerm', 'SORTL'])),
            'language' => SapPayload::string(SapPayload::get($item, ['Language', 'SPRAS'])),
            'account_group' => $accountGroup,
            'company_code' => '1100',
            'purchase_org' => $mapping?->purchase_organization ?: $payloadPurchaseOrg,
            'currency' => SapPayload::string($headerValue(['Currency', 'WAERS'])),
            'payment_terms' => $mapping?->payment_terms ?: $payloadPaymentTerms,
            'vendor_role' => SapPayload::string(SapPayload::get($item, ['VendorRole']) ?? SapPayload::get($header, ['VendorRole'])),
            'erp_meta' => array_filter([
                'name1' => SapPayload::string(SapPayload::get($item, ['Name1'])),
                'recon_account' => $mapping?->recon_account ?: $payloadReconAccount,
                'sort_key' => SapPayload::string(SapPayload::get($item, ['SortKey', 'ZUAWA'])),
                'gr_based_invoice_verification' => SapPayload::string(SapPayload::get($item, ['GRBasedInvoiceVerification', 'WEBRE'])),
                'supplier_schema_group' => $mapping?->supplier_schema_group ?: $payloadSchemaGroup,
                'return_supplier' => SapPayload::string(SapPayload::get($item, ['ReturnSupplier', 'KZRET'])),
                'vat_registration_number' => SapPayload::string($stat(['VATRegistrationNumber', 'VAT', 'VATNo'])),
                'external_bp_number' => SapPayload::string(SapPayload::get($item, ['ExternalBPNumber', 'ExternalBusinessPartnerNumber'])),
            ], fn ($v) => $v !== null),
            'source' => 'sap',
            'synced_at' => now(),
        ];
    }
}
