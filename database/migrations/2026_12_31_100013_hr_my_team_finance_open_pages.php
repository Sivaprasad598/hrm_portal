<?php

use App\Services\Access\ComingSoon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asked for 2026-12-20:
 *  - HR has My Team (Team Leaves, Team Shift Requests);
 *  - Finance is open for Invoices and Expenses only, its other pages stay Coming soon.
 * Safe to run more than once; only menus are touched.
 */
return new class extends Migration {

    private const TEAM = ['my-team', 'team-leaves', 'team-shift-requests'];

    private const OPEN = ['finance', 'invoices-index', 'expenses-index'];

    public function up(): void
    {
        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('roles')->where('name', 'hr')->get(['id', 'company_id']) as $role) {
            $menus = DB::table('sidebar_menus')->whereIn('slug', self::TEAM)
                ->where(fn ($q) => $q->where('company_id', $role->company_id)->orWhereNull('company_id'))->pluck('id');

            foreach ($menus as $menuId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $role->id, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            ComingSoon::markWith('finance', true);
            DB::table('sidebar_menus')->whereIn('slug', self::OPEN)->update(['coming_soon' => 0, 'updated_at' => now()]);
            ComingSoon::forget();
        }

        \App\Models\User::forgetAllMenuCaches();
    }

    public function down(): void
    {
        // Finance as a whole Coming soon again; HR keeps its menu ticks
        if (Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            DB::table('sidebar_menus')->where('slug', 'finance')->update(['coming_soon' => 1, 'updated_at' => now()]);
            ComingSoon::forget();
        }

        \App\Models\User::forgetAllMenuCaches();
    }

};
