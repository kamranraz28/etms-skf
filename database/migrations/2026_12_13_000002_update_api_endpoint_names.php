<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Align the stored outbound API names with the official API Hub list
 * (lowercase names exactly as configured in the Hub).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $endpoints = [
            [
                'name' => 'Create Vendor',
                'operation' => 'vendor_create',
                'api_name' => 'create_vendorinbound_api',
                'dev_api_name' => 'create_vendorinbound_api_dev',
                'notes' => 'Sends a locally created vendor to SAP and stores the returned ERP code.',
            ],
            [
                'name' => 'Create RFQ',
                'operation' => 'rfq_create',
                'api_name' => 'etender_create_rfq_inbound_api',
                'dev_api_name' => 'etender_create_rfq_inbound_api_dev',
                'notes' => 'Sends an approved comparative statement to SAP as one RFQ per vendor.',
            ],
            [
                'name' => 'Maintain RFQ',
                'operation' => 'rfq_maintain',
                'api_name' => 'etender_maintain_rfq_inbound_api',
                'dev_api_name' => 'etender_maintain_rfq_inbound_api_dev',
                'notes' => 'Pushes later changes to an existing SAP RFQ.',
            ],
            [
                'name' => 'Create PO',
                'operation' => 'po_create',
                'api_name' => 'etender_create_po_inbound_api',
                'dev_api_name' => 'etender_create_po_inbound_api_dev',
                'notes' => 'Outbound purchase-order endpoint.',
            ],
        ];

        foreach ($endpoints as $endpoint) {
            $exists = DB::table('api_endpoints')
                ->where('operation', $endpoint['operation'])
                ->exists();

            if ($exists) {
                DB::table('api_endpoints')
                    ->where('operation', $endpoint['operation'])
                    ->update([
                        'api_name' => $endpoint['api_name'],
                        'dev_api_name' => $endpoint['dev_api_name'],
                        'updated_at' => $now,
                    ]);
                continue;
            }

            DB::table('api_endpoints')->insert([
                ...$endpoint,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Preserve the current environment behaviour unless an admin has
        // already chosen one from the API Endpoints screen.
        if (! DB::table('settings')->where('key', 'apihub_use_dev')->exists()) {
            DB::table('settings')->insert([
                'key' => 'apihub_use_dev',
                'value' => filter_var(config('services.apihub.use_dev', false), FILTER_VALIDATE_BOOLEAN)
                    ? 'true'
                    : 'false',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Name alignment only; leave the current values in place.
    }
};
