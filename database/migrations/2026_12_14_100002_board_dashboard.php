<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Board Dashboard (app-modules/BoardDashboard): its menu entry under Dashboard, for admin, Manager Admin,
 * CEO, Vice President and CFO. Anyone else is given it in Settings -> Assign Menus. Safe to run again.
 */
return new class extends Migration
{
    private const ROUTE = 'board-dashboard.index';
    private const ROLES = ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo'];

    public function up(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'dashboard')->get() as $dashboard) {
            if (DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $dashboard->company_id)->exists()) {
                continue;
            }

            // right after the Executive Dashboard when there is one, else at the end
            $exec = DB::table('sidebar_menus')->where('parent_id', $dashboard->id)->where('route', 'executive-dashboard.index')->value('sort_order');
            $sort = $exec !== null ? (int) $exec + 1 : (int) DB::table('sidebar_menus')->where('parent_id', $dashboard->id)->max('sort_order') + 1;

            if ($exec !== null) {
                DB::table('sidebar_menus')->where('parent_id', $dashboard->id)->where('sort_order', '>=', $sort)->increment('sort_order');
            }

            // no permission key: holding the entry (Assign Menus) is all it takes
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $dashboard->company_id, 'parent_id' => $dashboard->id, 'name' => 'Board Dashboard',
                'slug' => 'board-dashboard', 'route' => self::ROUTE, 'icon' => 'bi bi-bar-chart-line', 'level' => 1,
                'sort_order' => $sort, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $roles = DB::table('roles')->whereIn('name', self::ROLES)
                ->when($dashboard->company_id, fn ($q) => $q->where('company_id', $dashboard->company_id))->pluck('id');

            foreach ($roles as $roleId) {
                if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $id)->exists()) {
                    DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        $this->forget();
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', self::ROUTE)->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        $this->forget();
    }

    private function forget(): void
    {
        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }
};
