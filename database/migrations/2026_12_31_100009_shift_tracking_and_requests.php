<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shifts (2026-12-19): a shift's timing as it was before each edit, a log of every change of somebody's shift, shift change
 * requests with their approval trail, the early / not-logged-in alerts already sent, their settings, and the menus.
 * Nothing on record is changed. Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('employee_shift_versions')) {
            Schema::create('employee_shift_versions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable();
                $t->unsignedBigInteger('employee_shift_id');
                $t->date('valid_to');                         // the last day the shift was like this
                $t->text('data');                             // its name, times and working days then
                $t->unsignedInteger('changed_by')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['employee_shift_id', 'valid_to']);
            });
        }

        if (!Schema::hasTable('shift_change_logs')) {
            Schema::create('shift_change_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->unsignedInteger('user_id')->index();
                $t->date('date_from')->index();
                $t->date('date_to')->nullable();              // null: from then on
                $t->unsignedBigInteger('old_shift_id')->nullable();
                $t->string('old_shift')->nullable();
                $t->unsignedBigInteger('new_shift_id')->nullable();
                $t->string('new_shift')->nullable();
                $t->string('kind', 20);                       // assigned | roster | rotation | request
                $t->unsignedBigInteger('shift_request_id')->nullable();
                $t->unsignedInteger('changed_by')->nullable();
                $t->string('note', 500)->nullable();
                $t->text('replaced')->nullable();             // assignments this one took the place of
                $t->timestamp('created_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('shift_requests')) {
            Schema::create('shift_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->unsignedInteger('user_id')->index();
                $t->string('kind', 12);                       // days | period | permanent
                $t->text('dates')->nullable();                // the days picked (kind = days)
                $t->date('date_from')->index();
                $t->date('date_to')->nullable();
                $t->unsignedBigInteger('employee_shift_id');
                $t->unsignedBigInteger('current_shift_id')->nullable();
                $t->string('reason', 500)->nullable();
                $t->string('status', 12)->default('pending')->index();   // pending | approved | rejected | withdrawn
                $t->string('step', 20)->nullable();
                $t->timestamp('step_at')->nullable();
                $t->text('result')->nullable();               // {applied: n, skipped: {date: why}}
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('shift_request_steps')) {
            Schema::create('shift_request_steps', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('shift_request_id')->index();
                $t->string('step', 20)->nullable();
                $t->string('action', 20);                     // submitted | approved | override | rejected | escalated | withdrawn
                $t->unsignedInteger('user_id')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('shift_alerts')) {
            Schema::create('shift_alerts', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('user_id');
                $t->date('date');
                $t->string('kind', 10);                       // early | late
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'date', 'kind']);
            });
        }

        if (!Schema::hasTable('shift_settings')) {
            Schema::create('shift_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->unique();
                $t->string('approval_levels')->default('["manager","hr"]');
                $t->unsignedSmallInteger('escalate_after_days')->default(2);
                $t->boolean('early_on')->default(true);
                $t->unsignedSmallInteger('early_minutes')->default(30);
                $t->boolean('late_on')->default(true);
                $t->unsignedSmallInteger('late_minutes')->default(30);
                $t->timestamps();
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            DB::table('shift_settings')->insertOrIgnore(['company_id' => $companyId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->menu('team-attendance', 'team-shift-requests', 'Team Shift Requests', 'shift-requests.index', 3);
        $this->menu('shifts-index', 'shift-requests', 'Shift Requests', 'shift-requests.index', 8, 'Shift Requests');

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    /** A menu like an existing one, for the same roles. */
    private function menu(string $like, string $slug, string $name, string $route, int $sort, ?string $tab = null): void
    {
        foreach (DB::table('sidebar_menus')->where('slug', $like)->get() as $m) {
            if (DB::table('sidebar_menus')->where('slug', $slug)->where('company_id', $m->company_id)->exists()) {
                continue;
            }

            $id = DB::table('sidebar_menus')->insertGetId(['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => $name, 'slug' => $slug, 'route' => $route,
                'level' => $m->level, 'sort_order' => $sort, 'is_active' => 1, 'permission_key' => $m->permission_key, 'permission_rule' => $m->permission_rule,
                'role_rule' => $m->role_rule, 'module' => $m->module, 'tab_group' => $tab ? $m->tab_group : null, 'tab_label' => $tab, 'created_at' => now(), 'updated_at' => now()]);

            foreach (DB::table('role_menus')->where('menu_id', $m->id)->pluck('role_id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->whereIn('slug', ['team-shift-requests', 'shift-requests'])->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();

        foreach (['shift_settings', 'shift_alerts', 'shift_request_steps', 'shift_requests', 'shift_change_logs', 'employee_shift_versions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
