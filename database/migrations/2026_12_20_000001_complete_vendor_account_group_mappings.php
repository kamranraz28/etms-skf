<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Complete the account-group mapping used by vendor create:
 * purchase organization, supplier schema group, reconciliation account and
 * payment terms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_account_groups', function (Blueprint $t) {
            $t->string('supplier_schema_group', 10)->nullable()->after('purchase_organization');
            $t->string('recon_account', 20)->nullable()->after('supplier_schema_group');
            $t->string('payment_terms', 10)->nullable()->after('recon_account');
        });

        $now = now();

        $rows = [
            [
                'code' => 'ZIMP',
                'description' => 'Import Material Vendor',
                'purchase_organization' => '9006',
                'supplier_schema_group' => 'IP',
                'recon_account' => '2222000001',
                'payment_terms' => 'Z008',
            ],
            [
                'code' => 'ZIMS',
                'description' => 'Import Other Vendor',
                'purchase_organization' => '9006',
                'supplier_schema_group' => 'IP',
                'recon_account' => '2338000002',
                'payment_terms' => 'Z008',
            ],
            [
                'code' => 'ZLOC',
                'description' => 'Local Material Vendor',
                'purchase_organization' => '8006',
                'supplier_schema_group' => 'LP',
                'recon_account' => '2222000001',
                'payment_terms' => 'Z007',
            ],
            [
                'code' => 'ZLOS',
                'description' => 'Local Other Vendor',
                'purchase_organization' => '8006',
                'supplier_schema_group' => 'LP',
                'recon_account' => '2338000001',
                'payment_terms' => 'Z007',
            ],
        ];

        foreach ($rows as $row) {
            $exists = DB::table('vendor_account_groups')->where('code', $row['code'])->exists();

            if ($exists) {
                DB::table('vendor_account_groups')
                    ->where('code', $row['code'])
                    ->update([
                        ...$row,
                        'updated_at' => $now,
                    ]);
                continue;
            }

            DB::table('vendor_account_groups')->insert([
                ...$row,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('vendor_account_groups', function (Blueprint $t) {
            $t->dropColumn(['supplier_schema_group', 'recon_account', 'payment_terms']);
        });
    }
};
