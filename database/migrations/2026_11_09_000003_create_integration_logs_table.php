<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unified audit trail for every SAP integration call (inbound and outbound).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_logs', function (Blueprint $t) {
            $t->id();
            $t->string('direction', 10)->index();       // inbound | outbound
            $t->string('operation', 60)->index();        // material-master.create, vendor.sync, ...
            $t->string('external_ref', 100)->nullable();
            $t->string('status', 20)->default('success')->index(); // success | failed | partial
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->json('request_payload')->nullable();
            $t->json('response_payload')->nullable();
            $t->text('error_message')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('token_fingerprint', 100)->nullable();
            $t->unsignedInteger('records_created')->default(0);
            $t->unsignedInteger('records_updated')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
    }
};
