<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor fields supplied by the SAP Vendor Outbound API (LFA1 / LFB1 / LFM1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $t) {
            $t->string('country', 2)->nullable()->after('phone');
            $t->string('city', 100)->nullable()->after('country');
            $t->string('post_code', 20)->nullable()->after('city');
            $t->string('region', 10)->nullable()->after('post_code');
            $t->string('street', 255)->nullable()->after('region');
            $t->string('search_term', 20)->nullable()->after('street');
            $t->string('language', 10)->nullable()->after('search_term');
            $t->string('account_group', 20)->nullable()->after('language');
            $t->string('company_code', 20)->nullable()->after('account_group');
            $t->string('purchase_org', 20)->nullable()->after('company_code');
            $t->string('currency', 10)->nullable()->after('purchase_org');
            $t->string('payment_terms', 20)->nullable()->after('currency');
            $t->string('vendor_role', 20)->nullable()->after('payment_terms');
            $t->json('erp_meta')->nullable()->after('vendor_role');
            $t->string('source', 20)->default('manual')->after('erp_meta');
            $t->timestamp('synced_at')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $t) {
            $t->dropColumn([
                'country', 'city', 'post_code', 'region', 'street', 'search_term',
                'language', 'account_group', 'company_code', 'purchase_org',
                'currency', 'payment_terms', 'vendor_role', 'erp_meta',
                'source', 'synced_at',
            ]);
        });
    }
};
