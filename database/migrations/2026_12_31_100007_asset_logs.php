<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Assets -> Asset Logs (2026-12-18). asset_logs has no foreign key on purpose: deleting an asset must not delete its log.
 * The history already on file is copied in once; the menu goes to every role that has Assets -> Asset List. Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('asset_logs')) {
            Schema::create('asset_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->string('subject', 10)->default('asset');        // asset | type
                $t->unsignedBigInteger('asset_id')->nullable()->index();
                $t->unsignedBigInteger('history_id')->nullable()->unique();
                $t->string('asset_name')->nullable();
                $t->string('asset_code')->nullable();
                $t->string('serial_number')->nullable();
                $t->string('type_name')->nullable();
                $t->string('action', 30)->index();
                $t->text('notes')->nullable();
                $t->text('changes')->nullable();                    // [{field, from, to}]
                $t->unsignedInteger('employee_id')->nullable();
                $t->string('employee_name')->nullable();
                $t->unsignedInteger('done_by')->nullable()->index();
                $t->string('done_by_name')->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }

        if (Schema::hasTable('asset_histories')) {
            DB::table('asset_histories as h')->join('assets as a', 'a.id', '=', 'h.asset_id')->leftJoin('asset_types as t', 't.id', '=', 'a.asset_type_id')
                ->leftJoin('users as e', 'e.id', '=', 'h.user_id')->leftJoin('users as u', 'u.id', '=', 'h.done_by')
                ->whereNotExists(fn ($q) => $q->from('asset_logs')->whereColumn('asset_logs.history_id', 'h.id'))
                ->select('h.id', 'h.company_id', 'h.asset_id', 'a.name', 'a.asset_code', 'a.serial_number', 't.name as type_name', 'h.action', 'h.notes', 'h.user_id', 'e.name as employee',
                    'h.done_by', 'u.name as by_name', 'h.created_at')
                ->chunkById(500, function ($rows) {
                    DB::table('asset_logs')->insertOrIgnore($rows->map(fn ($h) => ['company_id' => $h->company_id, 'subject' => 'asset', 'asset_id' => $h->asset_id, 'history_id' => $h->id,
                        'asset_name' => $h->name, 'asset_code' => $h->asset_code, 'serial_number' => $h->serial_number, 'type_name' => $h->type_name, 'action' => $h->action, 'notes' => $h->notes,
                        'employee_id' => $h->user_id, 'employee_name' => $h->employee, 'done_by' => $h->done_by, 'done_by_name' => $h->by_name, 'created_at' => $h->created_at])->all());
                }, 'h.id', 'id');
        }

        foreach (DB::table('sidebar_menus')->where('slug', 'assets-index')->get() as $like) {
            if (DB::table('sidebar_menus')->where('slug', 'asset-logs')->where('company_id', $like->company_id)->exists()) {
                continue;
            }

            $menuId = DB::table('sidebar_menus')->insertGetId(['company_id' => $like->company_id, 'parent_id' => $like->parent_id, 'name' => 'Asset Logs', 'slug' => 'asset-logs', 'route' => 'asset-logs.index',
                'permission_key' => $like->permission_key, 'permission_rule' => $like->permission_rule, 'level' => $like->level, 'sort_order' => 4, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

            foreach (DB::table('role_menus')->where('menu_id', $like->id)->pluck('role_id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'asset-logs')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('asset_logs');
    }
};
