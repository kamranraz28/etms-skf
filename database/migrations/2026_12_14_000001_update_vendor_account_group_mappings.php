<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Account group -> purchase organization mapping supplied by the client.
 * ZIMP/ZIMS are import vendors (9006); ZLOC/ZLOS are local vendors (8006).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $rows = [
            ['code' => 'ZIMP', 'description' => 'Import Vendor', 'purchase_organization' => '9006'],
            ['code' => 'ZIMS', 'description' => 'Import Vendor', 'purchase_organization' => '9006'],
            ['code' => 'ZLOC', 'description' => 'Local Vendor', 'purchase_organization' => '8006'],
            ['code' => 'ZLOS', 'description' => 'Local Vendor', 'purchase_organization' => '8006'],
        ];

        foreach ($rows as $row) {
            $exists = DB::table('vendor_account_groups')->where('code', $row['code'])->exists();

            if ($exists) {
                DB::table('vendor_account_groups')
                    ->where('code', $row['code'])
                    ->update([
                        'description' => $row['description'],
                        'purchase_organization' => $row['purchase_organization'],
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
        DB::table('vendor_account_groups')
            ->whereIn('code', ['ZIMP', 'ZIMS', 'ZLOC', 'ZLOS'])
            ->delete();
    }
};
