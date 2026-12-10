<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Repair pending workflow records whose current_step_id was lost when a
 * workflow's steps were deleted and recreated by an edit.
 *
 * - Vendor requests restart at the first step of their workflow.
 * - CS records move to the next unapproved step (or the first step).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('vendor_requests')
            ->where('status', 'pending_approval')
            ->orderBy('id')
            ->chunkById(100, function ($requests) {
                foreach ($requests as $request) {
                    $valid = $request->current_step_id
                        && DB::table('workflow_steps')
                            ->where('id', $request->current_step_id)
                            ->where('workflow_type_id', $request->workflow_type_id)
                            ->exists();

                    if ($valid) {
                        continue;
                    }

                    $first = DB::table('workflow_steps')
                        ->where('workflow_type_id', $request->workflow_type_id)
                        ->orderBy('step_order')
                        ->first();

                    if ($first) {
                        DB::table('vendor_requests')
                            ->where('id', $request->id)
                            ->update(['current_step_id' => $first->id]);
                    }
                }
            });

        DB::table('cs')
            ->where('status', 'pending_approval')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $cs) {
                    $valid = $cs->current_step_id
                        && DB::table('workflow_steps')
                            ->where('id', $cs->current_step_id)
                            ->where('workflow_type_id', $cs->workflow_type_id)
                            ->exists();

                    if ($valid) {
                        continue;
                    }

                    $steps = DB::table('workflow_steps')
                        ->where('workflow_type_id', $cs->workflow_type_id)
                        ->orderBy('step_order')
                        ->get();

                    if ($steps->isEmpty()) {
                        continue;
                    }

                    $approved = DB::table('cs_approvals')
                        ->where('cs_id', $cs->id)
                        ->where('decision', 'approved')
                        ->count();

                    $target = $steps[$approved] ?? $steps->last();

                    DB::table('cs')
                        ->where('id', $cs->id)
                        ->update(['current_step_id' => $target->id]);
                }
            });
    }

    public function down(): void
    {
        // Data repair only; nothing to roll back.
    }
};
