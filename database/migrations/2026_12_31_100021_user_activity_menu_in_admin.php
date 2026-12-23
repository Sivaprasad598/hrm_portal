<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * User Activity as its own sidebar entry in the Admin section, next to Reports (asked 2026-12-23: inside HR it
 * was out of sight while HR was folded). Still only Super Admin (admin) and Admin (manager_admin). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        $reports = DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'reports')->value('sort_order');

        foreach (DB::table('sidebar_menus')->where('route', 'user-activity.index')->get() as $menu) {
            DB::table('sidebar_menus')->where('id', $menu->id)->update(array_filter([
                'parent_id' => null,
                'level' => Schema::hasColumn('sidebar_menus', 'level') ? 0 : null,
                'sort_order' => $reports ?? $menu->sort_order,
                'icon' => 'bi bi-activity',
                'slug' => 'user-activity',
                'tab_group' => null,
                'tab_label' => null,
                'updated_at' => now(),
            ], fn ($v, $k) => $v !== null || in_array($k, ['parent_id', 'tab_group', 'tab_label'], true), ARRAY_FILTER_USE_BOTH));

            // only the two admin roles
            $admins = DB::table('roles')->whereIn('name', ['admin', 'manager_admin'])
                ->when(Schema::hasColumn('roles', 'company_id') && $menu->company_id, fn ($q) => $q->where('company_id', $menu->company_id))
                ->pluck('id');

            foreach ($admins as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menu->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('role_menus')->where('menu_id', $menu->id)->whereNotIn('role_id', $admins->all() ?: [0])->delete();
        }

        if (method_exists(User::class, 'forgetAllMenuCaches')) {
            User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $hr = DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'hr')->value('id');

        if ($hr) {
            DB::table('sidebar_menus')->where('route', 'user-activity.index')->update(['parent_id' => $hr, 'level' => 1, 'sort_order' => 20]);
            User::forgetAllMenuCaches();
        }
    }
};
