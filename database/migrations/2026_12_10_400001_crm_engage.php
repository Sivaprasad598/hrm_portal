<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM engage (branch hrm_v2_crm_engage): what makes Leads and Accounts a daily workspace, and the SRS pieces still
 * missing from the foundation (ARO-CRM-SRS-001 3.11-3.12, 4.1, 4.4, 4.6-4.7, 5.14, 6.3).
 *
 *   crm_saved_views            saved filters on the lead list (own, or shared with the team)
 *   crm_templates              email / WhatsApp messages with {fields}, per service line
 *   crm_targets                quarterly target per sales person (financial year April-March)
 *   crm_account_groups         parent groups of accounts (client_details.crm_group_id)
 *   crm_empanelments           vendor registrations with clients, and crm_empanelment_progress (each status change)
 *   crm_leads                  + utm_source / utm_medium / utm_campaign / referrer (website form), merged_into_id
 *
 * Permissions: view_crm_dashboards (all = team, owned = own figures, none), manage_crm_targets (all / none).
 * Sidebar (Sales): My Day, Dashboard, Vendor Empanelment. Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_dashboards' => ['View Sales Dashboards', 'Sales dashboards: the whole team (all), or only their own figures (owned).', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL,
                'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
        'manage_crm_targets' => ['Set Sales Targets', 'Set the quarterly target of each sales person.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'bd_master' => self::ALL]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_saved_views')) {
            Schema::create('crm_saved_views', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('user_id')->index();
                $t->string('page', 30);                    // leads
                $t->string('name', 60);
                $t->text('query');                         // json of the list's filters
                $t->boolean('is_shared')->default(false);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_templates')) {
            Schema::create('crm_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('channel', 10);                 // email / whatsapp
                $t->string('name', 100);
                $t->string('service_line', 20)->nullable(); // only for this line; null = any
                $t->string('subject', 191)->nullable();
                $t->text('body');
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_targets')) {
            Schema::create('crm_targets', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('user_id');
                $t->unsignedSmallInteger('fy');            // financial year start, 2026 = Apr 2026 - Mar 2027
                $t->unsignedTinyInteger('quarter');        // 1 = Apr-Jun ... 4 = Jan-Mar
                $t->decimal('amount', 15, 2);
                $t->char('currency', 3)->default('INR');
                $t->string('revision_reason', 255)->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'user_id', 'fy', 'quarter']);
            });
        }

        if (!Schema::hasTable('crm_account_groups')) {
            Schema::create('crm_account_groups', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 150);
                $t->string('notes', 500)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('client_details') && !Schema::hasColumn('client_details', 'crm_group_id')) {
            Schema::table('client_details', fn (Blueprint $t) => $t->unsignedBigInteger('crm_group_id')->nullable()->index());
        }

        if (!Schema::hasTable('crm_empanelments')) {
            Schema::create('crm_empanelments', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('client_id')->index();         // the account (client user id)
                $t->string('registration_type', 30);               // new / renewal / re_registration
                $t->string('vendor_categories', 255)->nullable();  // comma list
                $t->string('portal_url', 500)->nullable();
                $t->string('reference_no', 100)->nullable();
                $t->date('target_date');
                $t->string('status', 30)->default('target')->index();
                $t->string('vendor_code', 100)->nullable();
                $t->date('approved_on')->nullable();
                $t->string('rejection_reason', 500)->nullable();
                $t->unsignedInteger('bd_owner_id')->nullable()->index();
                $t->unsignedBigInteger('contact_id')->nullable();
                $t->string('contact_email', 191)->nullable();
                $t->string('contact_phone', 30)->nullable();
                $t->string('compliance_status', 20)->default('pending');
                $t->date('certificate_expiry')->nullable();
                $t->date('renewal_due')->nullable();
                $t->date('renewal_reminder')->nullable();
                $t->string('renewal_status', 20)->default('not_due');
                $t->string('next_action', 191)->nullable();
                $t->date('next_action_date')->nullable()->index();
                $t->text('remarks')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (!Schema::hasTable('crm_empanelment_progress')) {
            Schema::create('crm_empanelment_progress', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('empanelment_id')->index();
                $t->string('status', 30);
                $t->string('pending_with', 100)->nullable();
                $t->string('action_taken', 500)->nullable();
                $t->string('next_action', 191)->nullable();
                $t->date('next_action_date')->nullable();
                $t->string('remarks', 500)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        $leadColumns = [
            'utm_source' => fn (Blueprint $t) => $t->string('utm_source', 100)->nullable(),
            'utm_medium' => fn (Blueprint $t) => $t->string('utm_medium', 100)->nullable(),
            'utm_campaign' => fn (Blueprint $t) => $t->string('utm_campaign', 150)->nullable(),
            'referrer' => fn (Blueprint $t) => $t->string('referrer', 255)->nullable(),
            'merged_into_id' => fn (Blueprint $t) => $t->unsignedBigInteger('merged_into_id')->nullable(),
        ];

        if (Schema::hasTable('crm_leads')) {
            foreach ($leadColumns as $column => $add) {
                if (!Schema::hasColumn('crm_leads', $column)) {
                    Schema::table('crm_leads', $add);
                }
            }
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $this->defaults((int) $companyId);
        }

        $this->permissions();
        $this->sidebar();

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    private function defaults(int $companyId): void
    {
        if (!Schema::hasTable('crm_settings')) {
            return;
        }

        $settings = [
            'ageing.amber_days' => '7', 'ageing.red_days' => '14',
            'lifecycle.dormant_months' => '6', 'lifecycle.at_risk_overdue_days' => '60',
            'digest.enabled' => '1', 'webform.ack_enabled' => '0',
            'webform.ack_subject' => 'Thank you for your enquiry',
            'webform.ack_body' => "Dear {first_name},\n\nThank you for contacting {my_company}. We have received your enquiry about {service_line} and our team will get back to you within one working day.\n\nRegards,\n{my_company}",
            'empanelment.reminder_days' => '30',
        ];

        foreach ($settings as $key => $value) {
            DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (Schema::hasTable('crm_templates') && !DB::table('crm_templates')->where('company_id', $companyId)->exists()) {
            $rows = [
                ['whatsapp', 'Introduction', null, null, "Hello {first_name}, this is {my_name} from {my_company}. Thank you for your interest in our {service_line} services. When would be a good time for a short call?"],
                ['whatsapp', 'Follow-up', null, null, "Hello {first_name}, following up on our conversation about {service_line} for {company}. Is there anything more you need from us?"],
                ['whatsapp', 'Meeting confirmation', null, null, "Hello {first_name}, confirming our meeting. Looking forward to discussing your {service_line} requirements. - {my_name}, {my_company}"],
                ['email', 'Introduction', null, 'Arowana - {service_line} services for {company}', "Dear {first_name},\n\nThank you for your interest in our {service_line} services. I would be glad to understand your requirement and share how we can help.\n\nCould we have a short call this week?\n\nRegards,\n{my_name}\n{my_company}\n{my_phone}"],
                ['email', 'Follow-up', null, 'Following up: {service_line} for {company}', "Dear {first_name},\n\nI am following up on our earlier conversation about {service_line}. Please let me know if you need any more information from our side.\n\nRegards,\n{my_name}\n{my_company}"],
            ];

            foreach ($rows as [$channel, $name, $line, $subject, $body]) {
                DB::table('crm_templates')->insert(['company_id' => $companyId, 'channel' => $channel, 'name' => $name, 'service_line' => $line,
                    'subject' => $subject, 'body' => $body, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    private function permissions(): void
    {
        $moduleId = DB::table('modules')->where('module_name', 'sales')->value('id') ?: DB::table('modules')->where('module_name', 'leads')->value('id');
        $roles = DB::table('roles')->get(['id', 'name']);
        $rank = fn ($l) => [self::ALL => 3, self::OWNED => 2, self::NONE => 0][$l] ?? 0;

        foreach (self::PERMISSIONS as $name => [$label, $description, $allowed, $levels]) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id') ?: DB::table('permissions')->insertGetId([
                'name' => $name, 'display_name' => $label, 'description' => $description, 'module_id' => $moduleId,
                'is_custom' => 1, 'allowed_permissions' => $allowed, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($roles as $role) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $permissionId,
                    'permission_type_id' => $levels[$role->name] ?? self::NONE]);
            }

            $byUser = [];

            foreach (DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->get(['ru.user_id', 'r.name']) as $row) {
                $level = $levels[$row->name] ?? self::NONE;
                $byUser[$row->user_id] = $rank($level) > $rank($byUser[$row->user_id] ?? self::NONE) ? $level : ($byUser[$row->user_id] ?? self::NONE);
            }

            $rows = DB::table('users')->pluck('id')->map(fn ($userId) => ['user_id' => $userId, 'permission_id' => $permissionId,
                'permission_type_id' => $byUser[$userId] ?? self::NONE])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('user_permissions')->insertOrIgnore($chunk);
            }
        }
    }

    private function sidebar(): void
    {
        $sales = DB::table('sidebar_menus')->where('slug', 'sales')->whereNull('parent_id')->first();

        if (!$sales) {
            return;
        }

        $sales_roles = ['admin', 'manager_admin', 'ceo', 'vice_president', 'bd_master', 'bd_sales', 'bd_sdr'];
        $items = [
            ['My Day', 'crm-my-day', 'crm.my-day', 5, $sales_roles],
            ['Dashboard', 'crm-dashboard', 'crm.dashboard', 8, $sales_roles],
            ['Vendor Empanelment', 'crm-empanelment', 'crm.empanelment.index', 15, array_merge($sales_roles, ['cfo'])],
        ];

        foreach ($items as [$name, $slug, $route, $sort, $roleNames]) {
            $menuId = DB::table('sidebar_menus')->where('slug', $slug)->value('id') ?: DB::table('sidebar_menus')->insertGetId([
                'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => $name, 'slug' => $slug, 'route' => $route,
                'level' => 1, 'sort_order' => $sort, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            // shown by role (role menus); each page checks its own permission
            foreach (DB::table('roles')->whereIn('name', $roleNames)->pluck('id') as $roleId) {
                foreach ([$sales->id, $menuId] as $id) {
                    DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->whereIn('slug', ['crm-my-day', 'crm-dashboard', 'crm-empanelment'])->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        foreach (['crm_saved_views', 'crm_templates', 'crm_targets', 'crm_account_groups', 'crm_empanelments', 'crm_empanelment_progress'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
