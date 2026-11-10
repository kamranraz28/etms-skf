<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-CS/per-vendor SAP RFQ state. One RFQ is created per vendor because the
 * SAP RFQ header carries a single Vendor field.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_rfqs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cs_id');
            $t->unsignedBigInteger('vendor_id');
            $t->string('etender_reference', 10);
            $t->string('sap_rfq_number', 50)->nullable();
            $t->string('status', 20)->default('pending'); // pending | sent | failed
            $t->string('last_action', 20)->nullable();    // create | maintain
            $t->unsignedSmallInteger('last_http_status')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamp('last_synced_at')->nullable();
            $t->timestamps();

            $t->unique(['cs_id', 'vendor_id']);
            $t->index('etender_reference');
            $t->foreign('cs_id')->references('id')->on('cs')->cascadeOnDelete();
            $t->foreign('vendor_id')->references('id')->on('vendors')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sap_rfqs');
    }
};
