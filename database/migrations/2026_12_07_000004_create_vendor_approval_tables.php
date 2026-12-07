<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor master changes (create / update / delete) go through an approval
 * request with the same role-based steps as the CS approval flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('vendor_id');
            $t->string('type', 20); // create | update | delete
            $t->json('payload')->nullable();
            $t->string('status', 30)->default('pending_approval');
            $t->unsignedBigInteger('workflow_type_id')->nullable();
            $t->unsignedBigInteger('current_step_id')->nullable();
            $t->unsignedBigInteger('requested_by');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();

            $t->index(['vendor_id', 'status']);
            $t->foreign('vendor_id')->references('id')->on('vendors')->cascadeOnDelete();
            $t->foreign('workflow_type_id')->references('id')->on('workflow_types')->nullOnDelete();
            $t->foreign('current_step_id')->references('id')->on('workflow_steps')->nullOnDelete();
            $t->foreign('requested_by')->references('id')->on('users');
        });

        Schema::create('vendor_approvals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('vendor_request_id');
            $t->string('step', 100);
            $t->unsignedBigInteger('workflow_step_id')->nullable();
            $t->string('decision', 20);
            $t->text('comment')->nullable();
            $t->unsignedBigInteger('acted_by');
            $t->timestamp('acted_at')->useCurrent();
            $t->string('device_ip', 45)->nullable();
            $t->string('device_name', 255)->nullable();
            $t->timestamps();

            $t->foreign('vendor_request_id')->references('id')->on('vendor_requests')->cascadeOnDelete();
            $t->foreign('workflow_step_id')->references('id')->on('workflow_steps')->nullOnDelete();
            $t->foreign('acted_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_approvals');
        Schema::dropIfExists('vendor_requests');
    }
};
