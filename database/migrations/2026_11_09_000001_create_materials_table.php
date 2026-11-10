<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SAP material master (MARA/MAKT/MARC/MARD/MBEW/MVKE) received from ERP.
 * Stored for validation when creating PRs / RFQs and mapping item data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->string('material_number', 40)->unique();
            $t->string('language_key', 10)->nullable();
            $t->string('description', 255)->nullable();

            // Basic data
            $t->string('industry_sector', 80)->nullable();
            $t->string('material_type', 20)->nullable();
            $t->string('material_type_desc', 255)->nullable();
            $t->string('material_group', 20)->nullable()->index();
            $t->string('material_group_desc', 255)->nullable();
            $t->string('external_material_group', 20)->nullable();
            $t->string('external_material_group_desc', 255)->nullable();
            $t->string('base_uom', 20)->nullable();
            $t->string('old_material_number', 40)->nullable();
            $t->string('division_id', 20)->nullable();
            $t->string('division_desc', 255)->nullable();
            $t->string('product_hierarchy', 40)->nullable();
            $t->string('item_category_group', 20)->nullable();
            $t->string('item_category_group_desc', 255)->nullable();
            $t->decimal('gross_weight', 15, 3)->nullable();
            $t->decimal('net_weight', 15, 3)->nullable();
            $t->string('weight_unit', 20)->nullable();
            $t->decimal('volume', 15, 3)->nullable();
            $t->string('volume_unit', 20)->nullable();
            $t->string('size_dimensions', 255)->nullable();
            $t->string('dimension_unit', 20)->nullable();
            $t->string('packaging_material_type', 20)->nullable();

            // Plant / storage / accounting / sales data (MARC, MARD, MBEW, MVKE)
            $t->json('plants')->nullable();

            $t->string('source', 20)->default('sap');
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
