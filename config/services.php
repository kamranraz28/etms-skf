<?php
return [
    'erp' => [
        'webhook_url' => env('ERP_WEBHOOK_URL'),
    ],

    'sap' => [
        // Shared secret SAP must send in the X-API-Key header (inbound).
        'api_key' => env('SAP_API_KEY'),
        // Optional comma-separated allowlist of caller IPs.
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('SAP_ALLOWED_IPS', ''))
        ))),

        // Outbound connection (ETMS → SAP).
        'base_url' => env('SAP_BASE_URL'),
        'auth_mode' => env('SAP_AUTH_MODE', 'bearer'), // bearer | basic | apikey | none
        'outbound_token' => env('SAP_OUTBOUND_TOKEN'),
        'username' => env('SAP_USERNAME'),
        'password' => env('SAP_PASSWORD'),
        'outbound_api_key' => env('SAP_OUTBOUND_API_KEY'),
        'verify_ssl' => filter_var(env('SAP_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
        'timeout' => (int) env('SAP_TIMEOUT', 30),

        'vendor_create_path' => env('SAP_VENDOR_CREATE_PATH', 'vendor/create'),
        'rfq_create_path' => env('SAP_RFQ_CREATE_PATH', 'rfq/create'),
        'rfq_maintain_path' => env('SAP_RFQ_MAINTAIN_PATH', 'rfq/maintain'),
        'rfq_document_type' => env('SAP_RFQ_DOCUMENT_TYPE', 'AN'),
        'rfq_maintain_document_type' => env('SAP_RFQ_MAINTAIN_DOCUMENT_TYPE', 'AN'),
        'rfq_company_code' => env('SAP_RFQ_COMPANY_CODE', '1100'),

        // Defaults used when the ETMS vendor record does not carry the value.
        'vendor_defaults' => [
            'vendor_role' => env('SAP_VENDOR_ROLE', 'FN00'),
            'account_group' => env('SAP_VENDOR_ACCOUNT_GROUP', 'SUP'),
            'company_code' => env('SAP_COMPANY_CODE', '1000'),
            'purchase_organization' => env('SAP_PURCHASE_ORG', '1000'),
            'recon_account' => env('SAP_VENDOR_RECON_ACCOUNT', '0016000000'),
            'sort_key' => env('SAP_VENDOR_SORT_KEY', '001'),
            'language' => env('SAP_VENDOR_LANGUAGE', 'EN'),
            'currency' => env('SAP_VENDOR_CURRENCY', 'BDT'),
            'gr_based_invoice' => env('SAP_VENDOR_GR_BASED_INVOICE', 'X'),
            'supplier_schema_group' => env('SAP_VENDOR_SCHEMA_GROUP', '01'),
            'payment_terms' => env('SAP_VENDOR_PAYMENT_TERMS', 'Z030'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Transcom API Hub (outbound ETMS -> SAP)
    |--------------------------------------------------------------------------
    | Outbound Vendor / RFQ calls are sent through the API Hub. The Hub
    | authenticates ETMS with get_token and forwards each push_data request
    | to skf_sap using the apiName configured for the operation.
    */
    'apihub' => [
        'base_url' => env('APIHUB_BASE_URL', 'https://apihub.transcombd.com/service'),
        'username' => env('APIHUB_USERNAME', 'e_tender'),
        'password' => env('APIHUB_PASSWORD'),
        'sender' => env('APIHUB_SENDER', 'e_tender'),
        'receiver' => env('APIHUB_RECEIVER', 'skf_sap'),
        // Hub routing values (confirm with the client if they differ).
        'company_id' => env('APIHUB_COMPANY_ID', 'BLL'),
        'object' => env('APIHUB_OBJECT', 'collection'),
        'use_dev' => filter_var(env('APIHUB_USE_DEV', false), FILTER_VALIDATE_BOOLEAN),
        'verify_ssl' => filter_var(env('APIHUB_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
        'timeout' => (int) env('APIHUB_TIMEOUT', 30),

        // [production apiName, dev apiName] from docs/Api name.xlsx.
        'api_names' => [
            'vendor_create' => ['create_vendorinbound_api', 'create_vendorinbound_api_dev'],
            'rfq_create' => ['etender_create_rfq_inbound_api', 'etender_create_rfq_inbound_api_dev'],
            'rfq_maintain' => ['etender_maintain_rfq_inbound_api', 'etender_maintain_rfq_inbound_api_dev'],
            'po_create' => ['etender_create_po_inbound_api', 'etender_create_po_inbound_api_dev'],
        ],
    ],
];
