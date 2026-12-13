<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-managed SAP API Hub endpoint configuration.
 * The operation key is what the application uses in code (vendor_create,
 * rfq_create, ...); api_name / dev_api_name are sent to the Hub as apiName.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_endpoints', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('operation', 80)->unique();
            $t->string('api_name', 255);
            $t->string('dev_api_name', 255)->nullable();
            $t->string('sender', 80)->nullable();
            $t->string('receiver', 80)->nullable();
            $t->string('company_id', 80)->nullable();
            $t->string('object', 80)->nullable();
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        $now = now();
        $defaults = [
            [
                'name' => 'Create Vendor',
                'operation' => 'vendor_create',
                'api_name' => 'Create_VendorInbound_API',
                'dev_api_name' => 'Create_VendorInbound_API_dev',
                'notes' => 'Sends a locally created vendor to SAP and stores the returned ERP code.',
            ],
            [
                'name' => 'Create RFQ',
                'operation' => 'rfq_create',
                'api_name' => 'eTender_Create_RFQ__Inbound_API',
                'dev_api_name' => 'eTender_Create_RFQ__Inbound_API_dev',
                'notes' => 'Sends an approved comparative statement to SAP as one RFQ per vendor.',
            ],
            [
                'name' => 'Maintain RFQ',
                'operation' => 'rfq_maintain',
                'api_name' => 'eTender_Maintain_RFQ__Inbound_API',
                'dev_api_name' => 'eTender_Maintain_RFQ__Inbound_API_dev',
                'notes' => 'Pushes later changes to an existing SAP RFQ.',
            ],
            [
                'name' => 'Create PO',
                'operation' => 'po_create',
                'api_name' => 'eTender_Create_PO_Inbound_API_',
                'dev_api_name' => 'eTender_Create_PO_Inbound_API__dev',
                'notes' => 'Outbound purchase-order endpoint.',
            ],
        ];

        foreach ($defaults as $row) {
            DB::table('api_endpoints')->insert([
                ...$row,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_endpoints');
    }
};
