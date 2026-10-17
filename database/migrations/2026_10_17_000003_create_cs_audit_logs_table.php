<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CS audit trail: append-only log of who generated a comparative statement and
 * who modified it (award saves, submit, ERP push), mirroring cs_approvals
 * (actor + acted_at + device_ip/name).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cs_id');
            $t->string('event', 50);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->text('description')->nullable();
            $t->json('meta')->nullable();
            $t->string('device_ip', 45)->nullable();
            $t->string('device_name', 255)->nullable();
            $t->timestamps();
            $t->foreign('cs_id')->references('id')->on('cs')->cascadeOnDelete();
            $t->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $t->index(['cs_id', 'created_at']);
        });

        // Backfill: attribute existing CS records to the tender creator (best effort).
        DB::table('cs')->whereNull('created_by')->orderBy('id')->chunk(100, function ($rows) {
            foreach ($rows as $cs) {
                $uid = DB::table('tenders')->where('id', $cs->tender_id)->value('created_by');
                if ($uid) {
                    DB::table('cs')->where('id', $cs->id)->update(['created_by' => $uid]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_audit_logs');
    }
};
