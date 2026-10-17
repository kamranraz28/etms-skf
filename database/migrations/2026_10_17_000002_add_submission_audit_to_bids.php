<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bid submission audit: record who submitted a bid and from which device,
 * mirroring the CS / claim approval audit trail (acted_by + device_ip/name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bids', function (Blueprint $t) {
            $t->unsignedBigInteger('submitted_by')->nullable()->after('vendor_id');
            $t->string('device_ip', 45)->nullable()->after('submitted_at');
            $t->string('device_name', 255)->nullable()->after('device_ip');
            $t->foreign('submitted_by')->references('id')->on('users')->nullOnDelete();
        });

        // Backfill: existing bids were submitted by the vendor's linked user account
        DB::table('bids')->whereNull('submitted_by')->orderBy('id')->chunk(100, function ($bids) {
            foreach ($bids as $bid) {
                $uid = DB::table('vendors')->where('id', $bid->vendor_id)->value('user_id');
                if ($uid) {
                    DB::table('bids')->where('id', $bid->id)->update(['submitted_by' => $uid]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('bids', function (Blueprint $t) {
            $t->dropForeign(['submitted_by']);
            $t->dropColumn(['submitted_by', 'device_ip', 'device_name']);
        });
    }
};
