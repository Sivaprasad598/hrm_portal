<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * My Team > Team Permissions for HR (asked for 2026-12-20): the Permission Requests page beside Team Leaves
 * and Team Shift Requests. Only a menu is added. Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        foreach (DB::table('sidebar_menus')->where('slug', 'team-leaves')->get() as $m) {
            $id = DB::table('sidebar_menus')->where('slug', 'team-permissions')->where('company_id', $m->company_id)->value('id')
                ?? DB::table('sidebar_menus')->insertGetId(['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => 'Team Permissions', 'slug' => 'team-permissions',
                    'route' => 'time-permissions.index', 'level' => $m->level, 'sort_order' => $m->sort_order, 'is_active' => 1, 'permission_key' => 'approve_or_reject_leaves',
                    'permission_rule' => 'setting_all', 'role_rule' => 'has_team', 'module' => $m->module, 'created_at' => now(), 'updated_at' => now()]);

            // HR only: a manager does not decide permissions
            foreach (DB::table('roles')->where('name', 'hr')->when($m->company_id, fn ($q, $c) => $q->where('company_id', $c))->pluck('id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        \App\Models\User::forgetAllMenuCaches();
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'team-permissions')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        \App\Models\User::forgetAllMenuCaches();
    }
};
