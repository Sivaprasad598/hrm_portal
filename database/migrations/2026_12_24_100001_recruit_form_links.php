<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * app-modules/RecruitPlus: form links. Safe to run again.
 *   recruit_form_links   a personal link to the details form, emailed to a candidate; used once
 *   recruit_settings     sending those emails from a Microsoft 365 mailbox: on / off (off) and the address
 *   menu                 Recruitment -> Form Links (after Resumes), for the roles that have Resumes
 */
return new class extends Migration
{
    private const ROUTE = 'recruitment.form-links';

    public function up(): void
    {
        if (!Schema::hasTable('recruit_form_links')) {
            Schema::create('recruit_form_links', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->string('email', 191)->index();
                $t->string('name', 150)->nullable();
                $t->unsignedBigInteger('job_position_id')->nullable()->index();
                $t->text('message')->nullable();
                $t->char('token_hash', 64)->unique();
                $t->text('token');                                   // encrypted, for Copy link
                $t->unsignedSmallInteger('valid_days')->default(7);
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->string('send_error', 500)->nullable();
                $t->timestamp('opened_at')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->unsignedBigInteger('candidate_id')->nullable()->index();
                $t->unsignedBigInteger('job_application_id')->nullable();
                $t->text('differences')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('recruit_settings')) {
            if (!Schema::hasColumn('recruit_settings', 'ms_send_enabled')) {
                Schema::table('recruit_settings', fn (Blueprint $t) => $t->boolean('ms_send_enabled')->default(false));
            }
            if (!Schema::hasColumn('recruit_settings', 'ms_send_from')) {
                Schema::table('recruit_settings', fn (Blueprint $t) => $t->string('ms_send_from', 191)->nullable());
            }
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('route', 'candidates.index')->whereNotNull('parent_id')->get() as $resumes) {
            if (DB::table('sidebar_menus')->where('route', self::ROUTE)->where('company_id', $resumes->company_id)->exists()) {
                continue;
            }

            DB::table('sidebar_menus')->where('parent_id', $resumes->parent_id)->where('sort_order', '>', $resumes->sort_order)->increment('sort_order');
            $id = DB::table('sidebar_menus')->insertGetId([
                'company_id' => $resumes->company_id, 'parent_id' => $resumes->parent_id, 'name' => 'Form Links', 'slug' => 'recruitment-form-links',
                'route' => self::ROUTE, 'icon' => null, 'level' => 1, 'sort_order' => $resumes->sort_order + 1, 'is_active' => 1,
                'permission_key' => 'view_recruitment', 'permission_rule' => 'setting_all', 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (DB::table('role_menus')->where('menu_id', $resumes->id)->pluck('role_id')->unique() as $roleId) {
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

        foreach (['ms_send_enabled', 'ms_send_from'] as $col) {
            if (Schema::hasColumn('recruit_settings', $col)) {
                Schema::table('recruit_settings', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }

        Schema::dropIfExists('recruit_form_links');
    }
};
