<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * app-modules/RecruitPlus. Safe to run again.
 *   recruit_settings   the public careers pages: on / off (off), the intro text, whether the salary is shown
 *   menu               Recruitment -> Recruitment Reports, for the roles that have the Job Dashboard
 */
return new class extends Migration
{
    private const ROUTE = 'recruitment.reports';

    public function up(): void
    {
        if (Schema::hasTable('recruit_settings')) {
            foreach (['careers_enabled', 'careers_show_salary', 'careers_intro'] as $col) {
                if (!Schema::hasColumn('recruit_settings', $col)) {
                    Schema::table('recruit_settings', function (Blueprint $t) use ($col) {
                        $col === 'careers_intro' ? $t->text($col)->nullable() : $t->boolean($col)->default(false);
                    });
                }
            }
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('route', 'recruitment.dashboard')->whereNotNull('parent_id')->get() as $dash) {
            if (DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $dash->company_id)->exists()) {
                continue;
            }

            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $dash->company_id, 'parent_id' => $dash->parent_id, 'name' => 'Recruitment Reports', 'slug' => 'recruitment-reports',
                'route' => self::ROUTE, 'icon' => null, 'level' => 1, 'sort_order' => 6, 'is_active' => 1,
                'permission_key' => 'view_recruitment', 'permission_rule' => 'setting_all', 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (DB::table('role_menus')->where('menu_id', $dash->id)->pluck('role_id')->unique() as $roleId) {
                DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('route', self::ROUTE)->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        foreach (['careers_enabled', 'careers_show_salary', 'careers_intro'] as $col) {
            if (Schema::hasColumn('recruit_settings', $col)) {
                Schema::table('recruit_settings', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
