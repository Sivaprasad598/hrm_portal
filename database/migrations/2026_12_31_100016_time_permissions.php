<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permissions (2026-12-20): short time off within a working day, asked for by the employee and decided by HR. The requests,
 * their limits, and two menus: My Space > My Permissions and Leave Management > Permission Requests.
 * Nothing on record is changed. Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('time_permissions')) {
            Schema::create('time_permissions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->unsignedInteger('user_id');
                $t->date('date')->index();                    // the working day it belongs to
                $t->dateTime('start_at');                     // company time, not UTC
                $t->dateTime('end_at');
                $t->unsignedSmallInteger('minutes');
                $t->string('reason', 500)->nullable();
                $t->string('status', 12)->default('pending')->index();   // pending | approved | rejected | withdrawn
                $t->unsignedInteger('added_by')->nullable();
                $t->unsignedInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamps();
                $t->index(['user_id', 'date']);
            });
        }

        if (!Schema::hasTable('time_permission_settings')) {
            Schema::create('time_permission_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->unique();
                $t->unsignedSmallInteger('max_minutes')->default(180);        // a month, all permissions together
                $t->unsignedSmallInteger('max_per_month')->default(3);
                $t->timestamps();
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            DB::table('time_permission_settings')->insertOrIgnore(['company_id' => $companyId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->menu('my-leaves', 'my-permissions', 'My Permissions', 'my-permissions.index', null, null, 'has_employee_record');
        // for those who approve leave
        $this->menu('leaves-index', 'permission-requests', 'Permission Requests', 'time-permissions.index', 'approve_or_reject_leaves', 'setting_all', null);

        \App\Models\User::forgetAllMenuCaches();
    }

    /** A menu right after an existing one, for the same roles. */
    private function menu(string $like, string $slug, string $name, string $route, ?string $key, ?string $rule, ?string $roleRule): void
    {
        foreach (DB::table('sidebar_menus')->where('slug', $like)->get() as $m) {
            if (DB::table('sidebar_menus')->where('slug', $slug)->where('company_id', $m->company_id)->exists()) {
                continue;
            }

            $id = DB::table('sidebar_menus')->insertGetId(['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => $name, 'slug' => $slug, 'route' => $route,
                'level' => $m->level, 'sort_order' => $m->sort_order, 'is_active' => 1, 'permission_key' => $key, 'permission_rule' => $rule,
                'role_rule' => $roleRule, 'module' => $m->module, 'created_at' => now(), 'updated_at' => now()]);

            foreach (DB::table('role_menus')->where('menu_id', $m->id)->pluck('role_id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->whereIn('slug', ['my-permissions', 'permission-requests'])->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('time_permission_settings');
        Schema::dropIfExists('time_permissions');
        \App\Models\User::forgetAllMenuCaches();
    }
};
