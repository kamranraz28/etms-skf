<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SAP header fields received with the PO Inbound API (EKKO header).
 * po_date remains the operational date used by claims; document_date keeps
 * the original SAP BEDAT value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos', function (Blueprint $t) {
            $t->string('document_type', 10)->nullable()->after('po_date');
            $t->date('document_date')->nullable()->after('document_type');
            $t->string('purchase_org', 20)->nullable()->after('document_date');
            $t->string('purchase_group', 20)->nullable()->after('purchase_org');
            $t->string('purchase_group_desc', 100)->nullable()->after('purchase_group');
            $t->string('company_code', 20)->nullable()->after('purchase_group_desc');
            $t->string('currency', 10)->nullable()->after('company_code');
            $t->string('source', 20)->default('manual')->after('currency');
            $t->timestamp('synced_at')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('pos', function (Blueprint $t) {
            $t->dropColumn([
                'document_type', 'document_date', 'purchase_org', 'purchase_group',
                'purchase_group_desc', 'company_code', 'currency', 'source', 'synced_at',
            ]);
        });
    }
};
