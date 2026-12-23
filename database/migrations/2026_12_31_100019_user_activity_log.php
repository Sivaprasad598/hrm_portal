<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HR -> User Activity (2026-12-22): every sign-in, page, click, save, delete and download, per person and day.
 * Kept small on purpose: one narrow row per action; page names, button labels and devices are stored once in
 * their own tables and the rows point at them. Old rows go after the days set on the page (180 by default).
 * The menu and the page are for the two admin roles only (Super Admin, Admin). Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('user_activity_logs')) {
            Schema::create('user_activity_logs', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('company_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamp('at')->nullable();
                $t->unsignedTinyInteger('kind');                    // AppModules\UserActivity\Services\ActivityLog::KINDS
                $t->unsignedInteger('page_id')->nullable();         // user_activity_texts: route / page
                $t->unsignedInteger('detail_id')->nullable();       // user_activity_texts: button, address, file name
                $t->unsignedInteger('client_id')->nullable();       // user_activity_clients: device + IP
                $t->unsignedSmallInteger('status')->nullable();     // HTTP answer
                $t->index(['user_id', 'at']);
                $t->index(['company_id', 'at']);
            });
        }

        if (!Schema::hasTable('user_activity_texts')) {
            Schema::create('user_activity_texts', function (Blueprint $t) {
                $t->increments('id');
                $t->char('hash', 32)->unique();
                $t->string('text', 255);
            });
        }

        if (!Schema::hasTable('user_activity_clients')) {
            Schema::create('user_activity_clients', function (Blueprint $t) {
                $t->increments('id');
                $t->char('hash', 32)->unique();
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 400)->nullable();
                $t->string('device', 20)->nullable();               // Computer | Phone | Tablet | Mobile app
                $t->string('browser', 40)->nullable();
                $t->string('os', 40)->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('user_activity_settings')) {
            Schema::create('user_activity_settings', function (Blueprint $t) {
                $t->unsignedInteger('company_id')->primary();
                $t->unsignedSmallInteger('keep_days')->default(180);
                $t->boolean('track_clicks')->default(true);
                $t->timestamp('updated_at')->nullable();
            });
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('slug', 'employees-index')->get() as $m) {
            if (DB::table('sidebar_menus')->where('slug', 'user-activity')->where('company_id', $m->company_id)->exists()) {
                continue;
            }

            $last = (int) DB::table('sidebar_menus')->where('parent_id', $m->parent_id)->max('sort_order');
            $row = ['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => 'User Activity', 'slug' => 'user-activity', 'route' => 'user-activity.index',
                'level' => $m->level, 'sort_order' => $last + 1, 'is_active' => 1, 'permission_key' => null, 'permission_rule' => null, 'created_at' => now(), 'updated_at' => now()];

            if (Schema::hasColumn('sidebar_menus', 'module')) {
                $row['module'] = $m->module;
            }

            DB::table('sidebar_menus')->insertGetId($row);
        }

        // its own entry in the HR sidebar (like Attendance Import), not a tab inside Employees
        if (Schema::hasColumn('sidebar_menus', 'tab_group')) {
            DB::table('sidebar_menus')->where('slug', 'user-activity')->update(['tab_group' => null] + (Schema::hasColumn('sidebar_menus', 'tab_label') ? ['tab_label' => null] : []));
        }

        // admin only: Super Admin (admin) and Admin (manager_admin) - every run, so a grant to another role is taken off again
        foreach (DB::table('sidebar_menus')->where('slug', 'user-activity')->get(['id', 'company_id']) as $menu) {
            $admins = DB::table('roles')->whereIn('name', ['admin', 'manager_admin'])
                ->when(Schema::hasColumn('roles', 'company_id'), fn ($q) => $q->where('company_id', $menu->company_id))->pluck('id');

            foreach ($admins as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menu->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('role_menus')->where('menu_id', $menu->id)->whereNotIn('role_id', $admins->all() ?: [0])->delete();
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'user-activity')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('user_activity_logs');
        Schema::dropIfExists('user_activity_texts');
        Schema::dropIfExists('user_activity_clients');
        Schema::dropIfExists('user_activity_settings');
    }
};
