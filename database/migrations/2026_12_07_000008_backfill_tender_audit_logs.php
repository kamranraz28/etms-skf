<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Give existing tenders a starting "Tender Opened" entry so their activity
 * timeline is not empty after the feature is deployed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenders')->orderBy('id')->chunk(100, function ($tenders) {
            foreach ($tenders as $tender) {
                $exists = DB::table('tender_audit_logs')->where('tender_id', $tender->id)->exists();
                if ($exists) {
                    continue;
                }

                DB::table('tender_audit_logs')->insert([
                    'tender_id' => $tender->id,
                    'event' => 'created',
                    'actor_id' => $tender->created_by,
                    'description' => 'Tender opened for bidding',
                    'meta' => json_encode(['backfilled' => true]),
                    'device_ip' => null,
                    'device_name' => null,
                    'created_at' => $tender->created_at ?? now(),
                    'updated_at' => $tender->created_at ?? now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('tender_audit_logs')->where('meta', 'like', '%backfilled%')->delete();
    }
};
