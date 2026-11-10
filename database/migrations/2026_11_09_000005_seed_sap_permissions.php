<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Register the Phase-1 SAP integration permissions and grant them to staff roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permissions = [
            'materials.view' => ['View material master & MPN data', 'Staff'],
            'integrations.view' => ['View SAP integration log', 'Administration'],
        ];

        foreach ($permissions as $slug => [$label, $group]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['label' => $label, 'group' => $group, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('slug', array_keys($permissions))
            ->pluck('id');

        // Grant to every non-vendor role; admins implicitly hold every permission.
        $roleIds = DB::table('roles')->where('slug', '!=', 'vendor')->pluck('id');
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->updateOrInsert(
                    ['permission_id' => $permissionId, 'role_id' => $roleId],
                    []
                );
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('slug', ['materials.view', 'integrations.view'])
            ->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('slug', ['materials.view', 'integrations.view'])->delete();
    }
};
