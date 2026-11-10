<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MPN (Manufacturer Part Number) mapping received from ERP.
 * Links a manufacturer's part number to the internal SAP material.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpns', function (Blueprint $t) {
            $t->id();
            $t->string('mpn_material_number', 40)->unique();
            $t->string('internal_material_no', 40)->nullable()->index();
            $t->string('description', 255)->nullable();
            $t->string('material_type', 20)->nullable();
            $t->string('material_type_desc', 255)->nullable();
            $t->string('material_group', 20)->nullable();
            $t->string('material_group_desc', 255)->nullable();
            $t->string('base_uom', 20)->nullable();
            $t->string('manufacturer_parts_no', 80)->nullable()->index();
            $t->string('source', 20)->default('sap');
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpns');
    }
};
