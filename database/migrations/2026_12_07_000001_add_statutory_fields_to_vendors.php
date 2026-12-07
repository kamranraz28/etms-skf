<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor statutory / compliance fields requested by the client:
 * BIN, Trade License No., TIN No., Proprietor Name and NID.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $t) {
            $t->string('bin', 20)->nullable()->after('phone');
            $t->string('trade_license_no', 50)->nullable()->after('bin');
            $t->string('tin_no', 20)->nullable()->after('trade_license_no');
            $t->string('proprietor_name', 255)->nullable()->after('tin_no');
            $t->string('nid', 20)->nullable()->after('proprietor_name');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $t) {
            $t->dropColumn(['bin', 'trade_license_no', 'tin_no', 'proprietor_name', 'nid']);
        });
    }
};
