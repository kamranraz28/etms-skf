<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tender activity trail: tender opening, invitations, deadline changes, bid
 * submissions, closing and draft CS generation (with actor + device).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id');
            $t->string('event', 50);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->text('description')->nullable();
            $t->json('meta')->nullable();
            $t->string('device_ip', 45)->nullable();
            $t->string('device_name', 255)->nullable();
            $t->timestamps();

            $t->index(['tender_id', 'created_at']);
            $t->foreign('tender_id')->references('id')->on('tenders')->cascadeOnDelete();
            $t->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_audit_logs');
    }
};
