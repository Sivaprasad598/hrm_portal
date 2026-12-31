<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin -> Email Log (2026-12-29): every email the portal sends - by itself (leave, payslips, password resets,
 * invoices ...) or written on the page - with who it went to, the subject, the type, who caused it, the time and
 * Sent / Failed / Blocked. The text is kept to look at (hidden for emails holding a password, a code or a private
 * link). Old lines go after the days set on the page (90 by default). The menu sits in the Admin section, for
 * Super Admin (admin), Admin (manager_admin) and HR (hr). Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('email_logs')) {
            Schema::create('email_logs', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('company_id')->nullable();
                $t->unsignedInteger('user_id')->nullable();          // who caused it (signed in at the time); null = the system
                $t->boolean('manual')->default(false);               // written on the Email Log page
                $t->string('type', 120)->nullable();                 // the notification / mailable class, short
                $t->string('from_email', 191)->nullable();
                $t->text('to_emails')->nullable();
                $t->text('cc_emails')->nullable();
                $t->string('subject', 255)->nullable();
                $t->mediumText('body')->nullable();                  // html; null when hidden
                $t->boolean('body_hidden')->default(false);
                $t->text('attachments')->nullable();                 // json: [{name, size}]
                $t->string('status', 10)->default('failed');         // sent | failed | blocked
                $t->string('error', 500)->nullable();
                $t->string('message_id', 191)->nullable();           // the mail server's id
                $t->string('mailer', 30)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->index(['company_id', 'created_at']);
                $t->index(['status', 'created_at']);
            });
        }

        // email | alert (the portal bell + the mobile app), written on the Send panel
        if (!Schema::hasColumn('email_logs', 'channel')) {
            Schema::table('email_logs', fn (Blueprint $t) => $t->string('channel', 10)->default('email')->after('manual'));
        }

        if (!Schema::hasTable('email_log_settings')) {
            Schema::create('email_log_settings', function (Blueprint $t) {
                $t->unsignedInteger('company_id')->primary();
                $t->unsignedSmallInteger('keep_days')->default(90);
                $t->timestamp('updated_at')->nullable();
            });
        }

        if (!Schema::hasTable('sidebar_menus') || !Schema::hasTable('role_menus')) {
            return;
        }

        // its own entry in the Admin section, next to User Activity / Reports
        foreach (DB::table('sidebar_menus')->where('slug', 'user-activity')->get() as $ua) {
            if (!DB::table('sidebar_menus')->where('slug', 'email-log')->where('company_id', $ua->company_id)->exists()) {
                $row = ['company_id' => $ua->company_id, 'parent_id' => null, 'name' => 'Email Log', 'slug' => 'email-log', 'route' => 'email-log.index',
                    'icon' => 'bi bi-envelope-paper', 'level' => $ua->level, 'sort_order' => $ua->sort_order, 'is_active' => 1,
                    'permission_key' => null, 'permission_rule' => null, 'created_at' => now(), 'updated_at' => now()];

                foreach (['module' => $ua->module ?? null, 'coming_soon' => 0, 'tab_group' => null, 'tab_label' => null] as $column => $value) {
                    if (Schema::hasColumn('sidebar_menus', $column)) {
                        $row[$column] = $value;
                    }
                }

                DB::table('sidebar_menus')->insert($row);
            }
        }

        // Super Admin, Admin and HR only - every run, so a grant to another role is taken off again
        foreach (DB::table('sidebar_menus')->where('slug', 'email-log')->get(['id', 'company_id']) as $menu) {
            $roles = DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'hr'])
                ->when(Schema::hasColumn('roles', 'company_id') && $menu->company_id, fn ($q) => $q->where('company_id', $menu->company_id))
                ->pluck('id');

            foreach ($roles as $roleId) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menu->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('role_menus')->where('menu_id', $menu->id)->whereNotIn('role_id', $roles->all() ?: [0])->delete();
        }

        if (method_exists(User::class, 'forgetAllMenuCaches')) {
            User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sidebar_menus')) {
            $ids = DB::table('sidebar_menus')->where('slug', 'email-log')->pluck('id');
            DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
            DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
        }

        Schema::dropIfExists('email_log_settings');
        Schema::dropIfExists('email_logs');
    }
};
