<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Admin role (manager_admin) may open Project Tracker settings: manage_project_setting = all,
 * on the role and on everyone who holds it (the app reads each user's own permission rows).
 * Asked for 2026-12-10. Idempotent: rows already at "all" are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        $permissionId = DB::table('permissions')->where('name', 'manage_project_setting')->value('id');
        $all = DB::table('permission_types')->where('name', 'all')->value('id');
        $roleIds = DB::table('roles')->where('name', 'manager_admin')->pluck('id')->all();

        if (!$permissionId || !$all || !$roleIds) {
            return;
        }

        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $roleId],
                ['permission_type_id' => $all]
            );
        }

        $userIds = DB::table('role_user')->whereIn('role_id', $roleIds)->pluck('user_id')->unique()->all();

        foreach ($userIds as $userId) {
            $row = DB::table('user_permissions')->where('user_id', $userId)->where('permission_id', $permissionId)->first(['id', 'permission_type_id']);

            if (!$row) {
                DB::table('user_permissions')->insert(['user_id' => $userId, 'permission_id' => $permissionId, 'permission_type_id' => $all,
                    'created_at' => now(), 'updated_at' => now()]);
            } elseif ((int) $row->permission_type_id !== (int) $all) {
                DB::table('user_permissions')->where('id', $row->id)->update(['permission_type_id' => $all, 'updated_at' => now()]);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetPermissionMemo')) {
            \App\Models\User::forgetPermissionMemo();
        }
    }

    public function down(): void
    {
        // left as granted: taking it away again is a Roles & Permissions change
    }
};
