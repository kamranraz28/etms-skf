<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SAP vendor account groups map to a default purchase organization.
 * The inbound VendorMaster payload carries both; when an account group is
 * present this table controls the purchase organization stored in ETMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_account_groups', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('description', 255)->nullable();
            $t->string('purchase_organization', 20)->nullable();
            $t->timestamps();
        });

        $now = now();
        DB::table('vendor_account_groups')->insert([
            ['code' => 'Z001', 'description' => 'Local Vendor', 'purchase_organization' => '1000', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ZLOC', 'description' => 'Local Vendor', 'purchase_organization' => '8006', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ZSUP', 'description' => 'Supplier', 'purchase_organization' => '1000', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SUP', 'description' => 'Supplier', 'purchase_organization' => '1000', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_account_groups');
    }
};
