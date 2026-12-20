<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * app-modules/JoiningForms: a new employee fills in their own details from a link, HR approves. Safe to run again.
 *   joining_forms        one link to one person; what they typed is kept encrypted
 *   joining_form_files   the documents they attached (the files themselves are encrypted, in storage/app/joining-forms)
 *   menu                 Employees -> Joining Forms tab, for Super Admin, Admin and HR
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('joining_forms')) {
            Schema::create('joining_forms', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->nullable()->index();
                $t->string('email', 191)->index();
                $t->string('name', 150);
                $t->unsignedBigInteger('candidate_id')->nullable()->index();
                $t->text('message')->nullable();
                $t->char('token_hash', 64)->unique();
                $t->text('token');                                   // encrypted, for Copy link
                $t->unsignedSmallInteger('valid_days')->default(7);
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->string('send_error', 500)->nullable();
                $t->timestamp('opened_at')->nullable();
                $t->longText('data')->nullable();                    // encrypted
                $t->timestamp('saved_at')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->timestamp('returned_at')->nullable();
                $t->timestamp('rejected_at')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->timestamp('approved_at')->nullable();
                $t->text('note')->nullable();                        // what to correct, or why rejected
                $t->unsignedInteger('decided_by')->nullable();
                $t->unsignedInteger('user_id')->nullable()->index(); // the employee it became
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('joining_form_files')) {
            Schema::create('joining_form_files', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('joining_form_id')->index();
                $t->string('kind', 40);
                $t->string('filename', 191);
                $t->string('path', 191);
                $t->unsignedInteger('size')->default(0);
                $t->string('mime', 60);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        foreach (DB::table('sidebar_menus')->where('slug', 'employees-index')->get() as $m) {
            if (DB::table('sidebar_menus')->where('slug', 'joining-forms')->where('company_id', $m->company_id)->exists()) {
                continue;
            }

            DB::table('sidebar_menus')->where('parent_id', $m->parent_id)->where('sort_order', '>', $m->sort_order)->increment('sort_order');
            $id = DB::table('sidebar_menus')->insertGetId(['company_id' => $m->company_id, 'parent_id' => $m->parent_id, 'name' => 'Joining Forms', 'slug' => 'joining-forms',
                'route' => 'joining-forms.index', 'level' => $m->level, 'sort_order' => $m->sort_order + 1, 'is_active' => 1, 'permission_key' => 'add_employees',
                'permission_rule' => 'setting_all', 'module' => $m->module, 'tab_group' => $m->tab_group, 'tab_label' => 'Joining Forms', 'created_at' => now(), 'updated_at' => now()]);

            foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'hr'])->where(fn ($q) => $q->where('company_id', $m->company_id)->orWhereNull('company_id'))->pluck('id') as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'joining-forms')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('joining_form_files');
        Schema::dropIfExists('joining_forms');
    }
};
