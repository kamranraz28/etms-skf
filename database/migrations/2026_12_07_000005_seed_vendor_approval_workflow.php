<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seed the default vendor approval workflow (editable in Workflow Types).
 * Steps mirror the CS Head Office Purchase flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $existing = DB::table('workflow_types')->where('name', 'Vendor Approval')->first();

        if ($existing) {
            DB::table('workflow_types')->where('id', $existing->id)->update([
                'module' => 'vendor',
                'updated_at' => $now,
            ]);
            $typeId = $existing->id;
        } else {
            $typeId = DB::table('workflow_types')->insertGetId([
                'name' => 'Vendor Approval',
                'description' => 'Approval workflow for vendor creation, changes and deletion',
                'module' => 'vendor',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (DB::table('workflow_steps')->where('workflow_type_id', $typeId)->count() === 0) {
            $steps = [
                ['step_order' => 1, 'step_name' => 'line_manager', 'label' => 'Line Manager', 'role_name' => 'line_manager'],
                ['step_order' => 2, 'step_name' => 'department_head', 'label' => 'Department Head', 'role_name' => 'department_head'],
                ['step_order' => 3, 'step_name' => 'scm_head', 'label' => 'SCM Head', 'role_name' => 'scm_head'],
                ['step_order' => 4, 'step_name' => 'finance_head', 'label' => 'Finance Head', 'role_name' => 'finance_head'],
            ];

            foreach ($steps as $step) {
                DB::table('workflow_steps')->insert([
                    ...$step,
                    'workflow_type_id' => $typeId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $type = DB::table('workflow_types')->where('name', 'Vendor Approval')->first();
        if ($type) {
            DB::table('workflow_steps')->where('workflow_type_id', $type->id)->delete();
            DB::table('workflow_types')->where('id', $type->id)->delete();
        }
    }
};
