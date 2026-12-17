<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sales -> Activities for everyone who has Sales -> Meetings (SRS 4.8), and the contract deviation of a quote (SRS 5.4). Safe to run more than once. */
return new class extends Migration {

    public function up(): void
    {
        if (Schema::hasTable('crm_quotes') && !Schema::hasColumn('crm_quotes', 'contract_deviation')) {
            Schema::table('crm_quotes', fn (Blueprint $t) => $t->string('contract_deviation', 1000)->nullable());
        }

        $like = DB::table('sidebar_menus')->where('slug', 'crm-meetings-index')->first();

        if (!$like || DB::table('sidebar_menus')->where('slug', 'crm-activities')->exists()) {
            return;
        }

        $menuId = DB::table('sidebar_menus')->insertGetId(['company_id' => $like->company_id, 'parent_id' => $like->parent_id, 'name' => 'Activities', 'slug' => 'crm-activities', 'route' => 'crm.activities.index',
            'permission_key' => $like->permission_key, 'permission_rule' => $like->permission_rule, 'level' => $like->level, 'sort_order' => 31, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        foreach (DB::table('role_menus')->where('menu_id', $like->id)->pluck('role_id') as $roleId) {
            DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'crm-activities')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();

        if (Schema::hasColumn('crm_quotes', 'contract_deviation')) {
            Schema::table('crm_quotes', fn (Blueprint $t) => $t->dropColumn('contract_deviation'));
        }
    }
};
