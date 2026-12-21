<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Asked for 2026-12-20, for now: employees get Work > Tasks and may add tasks for themselves (app-modules/OwnTasks).
 * Those who had "add tasks" at "owned" (which lets nobody add) get "added"; who has "all" or "none" stays.
 * To take it back later: a migration that calls down() of this one. Safe to run again.
 */
return new class extends Migration {

    private const ROLES = ['employee', 'gis_engineer', 'team_lead', 'developer', 'manager', 'bd_sales', 'bd_master'];

    private const MENUS = ['work', 'tasks-index'];

    public function up(): void
    {
        $this->level('owned', 'added');

        foreach (DB::table('roles')->whereIn('name', self::ROLES)->get(['id', 'company_id']) as $role) {
            foreach ($this->menus($role->company_id) as $menuId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $role->id, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        \App\Models\User::forgetAllMenuCaches();
    }

    public function down(): void
    {
        $this->level('added', 'owned');

        foreach (DB::table('roles')->whereIn('name', self::ROLES)->get(['id', 'company_id']) as $role) {
            DB::table('role_menus')->where('role_id', $role->id)->whereIn('menu_id', $this->menus($role->company_id))->delete();
        }

        \App\Models\User::forgetAllMenuCaches();
    }

    private function menus(?int $companyId)
    {
        return DB::table('sidebar_menus')->whereIn('slug', self::MENUS)->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))->pluck('id');
    }

    private function level(string $from, string $to): void
    {
        $types = DB::table('permission_types')->pluck('id', 'name');
        $permission = DB::table('permissions')->where('name', 'add_tasks')->value('id');

        foreach (['permission_role', 'user_permissions'] as $table) {
            DB::table($table)->where('permission_id', $permission)->where('permission_type_id', $types[$from])->update(['permission_type_id' => $types[$to]]);
        }
    }
};
