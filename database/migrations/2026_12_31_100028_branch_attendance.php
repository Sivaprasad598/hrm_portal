<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Branch-wise attendance (2026-12-31).
 *
 *  - branch_attendance_profiles: per branch, from a date (1 Dec 2026), its default shift, its week offs
 *    ({"6":[2,4],"7":"all"} = 2nd and 4th Saturday and every Sunday off; empty = the shift's own working days)
 *    and its clock-in rules (empty = the company's Attendance Settings).
 *  - employee_branch_history: which branch a person was in from which date, so a transfer mid-month uses the
 *    old branch's rules before and the new one's after.
 *  - holidays.branch_id_json: the branches a holiday is for (empty = every branch).
 *  - employee_shifts.own_week_offs: a shift that keeps its own working days whatever the branch says (a 7-day
 *    rotational shift, for example).
 *  - the menu Settings > Branch Attendance, next to Shift Settings.
 *
 * Safe to run again: each step checks first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branch_attendance_profiles')) {
            Schema::create('branch_attendance_profiles', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->unsignedBigInteger('branch_id');
                $t->date('effective_from');
                $t->unsignedInteger('default_shift_id')->nullable();
                $t->text('week_offs')->nullable();
                $t->unsignedInteger('company_address_id')->nullable();
                $t->string('clock_in_photo', 20)->nullable();
                $t->string('clock_in_location', 20)->nullable();
                $t->string('radius_check', 5)->nullable();
                $t->unsignedInteger('radius')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'branch_id']);
            });
        }

        if (!Schema::hasTable('employee_branch_history')) {
            Schema::create('employee_branch_history', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('user_id')->index();
                $t->unsignedBigInteger('branch_id')->nullable();
                $t->date('from_date');
                $t->unsignedInteger('added_by')->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'from_date']);
            });
        }

        if (!Schema::hasColumn('holidays', 'branch_id_json')) {
            Schema::table('holidays', fn (Blueprint $t) => $t->text('branch_id_json')->nullable()->after('employment_type_json'));
        }

        if (!Schema::hasColumn('employee_shifts', 'own_week_offs')) {
            Schema::table('employee_shifts', fn (Blueprint $t) => $t->boolean('own_week_offs')->default(false)->after('office_open_days'));
        }

        // one profile per branch, from 1 Dec 2026; week offs as the user gave them (Mumbai: Saturday and Sunday,
        // Visakhapatnam: Sunday); the others keep their shift's own working days until HR sets them
        foreach (DB::table('branches')->get(['id', 'company_id', 'branch_name']) as $b) {
            if (DB::table('branch_attendance_profiles')->where('branch_id', $b->id)->exists()) {
                continue;
            }

            $name = strtolower(trim((string) $b->branch_name));
            $weekOffs = match ($name) {
                'mumbai' => ['6' => 'all', '7' => 'all'],
                'visakhapatnam' => ['7' => 'all'],
                default => null,
            };

            DB::table('branch_attendance_profiles')->insert(['company_id' => $b->company_id, 'branch_id' => $b->id, 'effective_from' => '2026-12-01',
                'week_offs' => $weekOffs ? json_encode($weekOffs) : null, 'created_at' => now(), 'updated_at' => now()]);
        }

        // everyone's branch as it is today, from the start: later changes add a row from the day they are made
        if (!DB::table('employee_branch_history')->exists()) {
            DB::table('employee_details')->whereNotNull('branch_id')->orderBy('id')->select(['user_id', 'branch_id'])
                ->chunk(500, function ($rows) {
                    DB::table('employee_branch_history')->insertOrIgnore($rows->map(fn ($r) => ['user_id' => $r->user_id, 'branch_id' => $r->branch_id,
                        'from_date' => '2000-01-01', 'created_at' => now(), 'updated_at' => now()])->all());
                });
        }

        $this->menu('employee-shifts-index', 'branch-attendance', 'Branch Attendance', 'branch-attendance.index', 'manage_attendance_setting', 'setting_all');
        \App\Models\User::forgetAllMenuCaches();
    }

    /** A menu right after an existing one, for the same roles. */
    private function menu(string $like, string $slug, string $name, string $route, ?string $key, ?string $rule): void
    {
        foreach (DB::table('sidebar_menus')->where('slug', $like)->get() as $m) {
            if (DB::table('sidebar_menus')->where('slug', $slug)->where('company_id', $m->company_id)->exists()) {
                continue;
            }

            $id = DB::table('sidebar_menus')->insertGetId(['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => $name, 'slug' => $slug, 'route' => $route,
                'level' => $m->level, 'sort_order' => $m->sort_order, 'is_active' => 1, 'permission_key' => $key, 'permission_rule' => $rule,
                'role_rule' => null, 'module' => $m->module, 'created_at' => now(), 'updated_at' => now()]);

            foreach (DB::table('role_menus')->where('menu_id', $m->id)->pluck('role_id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'branch-attendance')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('branch_attendance_profiles');
        Schema::dropIfExists('employee_branch_history');
    }
};
