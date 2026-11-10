<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SAP header fields received with the PR Outbound API (EBAN header).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prs', function (Blueprint $t) {
            $t->string('document_type', 10)->nullable()->after('department');
            $t->date('document_date')->nullable()->after('document_type');
            $t->string('purchase_org', 20)->nullable()->after('document_date');
            $t->string('purchase_group', 20)->nullable()->after('purchase_org');
            $t->string('purchase_group_desc', 100)->nullable()->after('purchase_group');
            $t->string('currency', 10)->nullable()->after('purchase_group_desc');
            $t->string('source', 20)->default('manual')->after('currency');
            $t->timestamp('synced_at')->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('prs', function (Blueprint $t) {
            $t->dropColumn([
                'document_type', 'document_date', 'purchase_org', 'purchase_group',
                'purchase_group_desc', 'currency', 'source', 'synced_at',
            ]);
        });
    }
};
