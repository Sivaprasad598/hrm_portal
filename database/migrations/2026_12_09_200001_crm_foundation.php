<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 1: the foundation every CRM module (Leads, Tenders, Opportunities, Quotes, POs) uses.
 * Spec: docs/crm/CRM_BUILD_SPEC.md section 5.
 *
 *   crm_settings        key / value per company (fit-score threshold, SLA days, numbering formats, approvers ...)
 *   crm_options         the admin-editable lists (sources, currencies, payment terms, service lines ...)
 *   crm_number_series   the last number given per series and financial year
 *   crm_activities      calls, meetings, emails ... on any CRM record (and its account)
 *   crm_files           documents on any CRM record
 *   crm_audits          old -> new value of the watched fields, who and when
 *   crm_approvals       approval requests (Go/No-Go, quotes, CORs), one row per level
 *
 * The CRM "Account" is the existing client: client_details gets the CRM columns (Client Code, owner,
 * currency, payment terms, GST registration, lifecycle), client_contacts gets roles and "reports to".
 *
 * Permissions (module "leads"): view_crm_accounts (all / none), edit_crm_accounts (all / owned / none),
 * manage_crm_settings (all / none). Roles: bd_sales (Sales Person), bd_master (Sales Manager) - employee access + CRM.
 * Sidebar: a "Sales" group with Accounts and CRM Settings; later phases add their pages to it.
 *
 * Safe to run more than once. Nothing existing is dropped or renamed.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    // the two sales roles (decision D12, 2026-12-09); their access is set in Settings -> Roles & Permissions
    private const ROLES = [
        'bd_sales' => ['Sales Person', 'Adds and works leads, owns accounts, opportunities and quotes; access set in Roles & Permissions.'],
        'bd_master' => ['Sales Manager', 'Runs the sales team: every CRM record, assignment, quote approval; access set in Roles & Permissions.'],
    ];

    /** permission => [label, description, allowed levels, [role => level]]. */
    private const PERMISSIONS = [
        'view_crm_accounts' => ['View CRM Accounts', 'See accounts (clients) with their CRM details, activities and files.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'cfo' => self::ALL,
                'bd_master' => self::ALL, 'bd_sales' => self::ALL, 'bd_sdr' => self::ALL]],
        'edit_crm_accounts' => ['Edit CRM Accounts', 'Change Client Code, owner, currency, terms, GST data; log activities and add files.', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::OWNED, 'cfo' => self::ALL]],
        'manage_crm_settings' => ['CRM Settings', 'The CRM lists, service lines, numbering and approvers.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL]],
    ];

    public function up(): void
    {
        $this->tables();
        $this->accountColumns();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $this->seedOptions((int) $companyId);
            $this->seedSettings((int) $companyId);
        }

        $this->roles();
        $this->permissions();
        $this->sidebar();

        if (class_exists(\App\Models\User::class) && method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    private function tables(): void
    {
        if (!Schema::hasTable('crm_settings')) {
            Schema::create('crm_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('key', 100);
                $table->text('value')->nullable();
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'key']);
            });
        }

        if (!Schema::hasTable('crm_options')) {
            Schema::create('crm_options', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('list', 40);
                $table->string('value', 60);
                $table->string('label', 191);
                $table->text('meta')->nullable();            // json: per-list extras (service line: project types, owner ...)
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false); // the code relies on it: can be renamed, not removed
                $table->timestamps();
                $table->unique(['company_id', 'list', 'value']);
            });
        }

        if (!Schema::hasTable('crm_number_series')) {
            Schema::create('crm_number_series', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->string('series', 40);                // lead, tender, opportunity, quote, po, project:TK ...
                $table->string('period', 10)->default('');   // financial year "26" when the series resets yearly
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
                $table->unique(['company_id', 'series', 'period']);
            });
        }

        if (!Schema::hasTable('crm_activities')) {
            Schema::create('crm_activities', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('subject_type', 30);          // account, lead, tender, opportunity, quote, po
                $table->unsignedBigInteger('subject_id');
                $table->unsignedInteger('client_id')->nullable()->index();   // the account, for its timeline
                $table->string('type', 30);
                $table->dateTime('happened_at');
                $table->text('summary');
                $table->string('outcome', 30)->nullable();
                $table->string('outcome_note', 191)->nullable();
                $table->text('contact_ids')->nullable();     // json
                $table->string('next_action', 191)->nullable();
                $table->date('next_action_date')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['subject_type', 'subject_id']);
            });
        }

        if (!Schema::hasTable('crm_files')) {
            Schema::create('crm_files', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('subject_type', 30);
                $table->unsignedBigInteger('subject_id');
                $table->string('category', 30)->default('other');
                $table->string('name', 191);                 // the name as uploaded
                $table->string('path', 255);                 // under storage/app/crm
                $table->unsignedInteger('size')->default(0);
                $table->string('mime', 120)->nullable();
                $table->unsignedInteger('uploaded_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['subject_type', 'subject_id']);
            });
        }

        if (!Schema::hasTable('crm_audits')) {
            Schema::create('crm_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('subject_type', 30);
                $table->unsignedBigInteger('subject_id');
                $table->string('field', 60);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['subject_type', 'subject_id']);
            });
        }

        if (!Schema::hasTable('crm_approvals')) {
            Schema::create('crm_approvals', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->string('kind', 30);                  // tender_go, quote, cor ...
                $table->string('subject_type', 30);
                $table->unsignedBigInteger('subject_id');
                $table->unsignedTinyInteger('level')->default(1);
                $table->string('approver_role', 40)->nullable();
                $table->unsignedInteger('approver_id')->nullable();
                $table->string('status', 20)->default('waiting');   // waiting (a later level), pending, approved, rejected, cancelled
                $table->string('reason', 255)->nullable();   // why approval is needed ("discount 15% > 10%")
                $table->unsignedInteger('requested_by')->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->unsignedInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->text('comment')->nullable();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id']);
                $table->index(['status', 'approver_role']);
            });
        }
    }

    private function accountColumns(): void
    {
        $add = [
            'client_code' => fn (Blueprint $t) => $t->string('client_code', 12)->nullable(),
            'organisation_type' => fn (Blueprint $t) => $t->string('organisation_type', 40)->nullable(),
            'industry' => fn (Blueprint $t) => $t->string('industry', 40)->nullable(),
            'account_owner_id' => fn (Blueprint $t) => $t->unsignedInteger('account_owner_id')->nullable(),
            'default_currency' => fn (Blueprint $t) => $t->char('default_currency', 3)->nullable(),
            'default_payment_terms' => fn (Blueprint $t) => $t->string('default_payment_terms', 20)->nullable(),
            'gst_registration_type' => fn (Blueprint $t) => $t->string('gst_registration_type', 20)->nullable(),
            'lifecycle_status' => fn (Blueprint $t) => $t->string('lifecycle_status', 20)->default('prospect'),
            'account_tier' => fn (Blueprint $t) => $t->string('account_tier', 20)->nullable(),
            'customer_since' => fn (Blueprint $t) => $t->date('customer_since')->nullable(),
        ];

        foreach ($add as $column => $definition) {
            if (!Schema::hasColumn('client_details', $column)) {
                Schema::table('client_details', $definition);
            }
        }

        $hasIndex = collect(DB::select("SHOW INDEX FROM client_details WHERE Key_name = 'client_details_company_client_code_unique'"))->isNotEmpty();

        if (!$hasIndex) {
            Schema::table('client_details', fn (Blueprint $t) => $t->unique(['company_id', 'client_code'], 'client_details_company_client_code_unique'));
        }

        $contact = [
            'contact_roles' => fn (Blueprint $t) => $t->string('contact_roles', 255)->nullable(),
            'reports_to_id' => fn (Blueprint $t) => $t->unsignedBigInteger('reports_to_id')->nullable(),
            'contact_status' => fn (Blueprint $t) => $t->string('contact_status', 20)->default('active'),
            'preferred_contact' => fn (Blueprint $t) => $t->string('preferred_contact', 20)->nullable(),
        ];

        foreach ($contact as $column => $definition) {
            if (!Schema::hasColumn('client_contacts', $column)) {
                Schema::table('client_contacts', $definition);
            }
        }
    }

    /** The lists, as in ARO-CRM-SRS-001; admins can rename, add and switch off in CRM Settings. */
    private function seedOptions(int $companyId): void
    {
        $lists = [
            'service_line' => [
                ['gis', 'GIS', ['prefix' => 'GS', 'project_types' => ['GIS', 'Field survey (Drone / DGPS / LiDAR)']]],
                ['tekla', 'Tekla', ['prefix' => 'TK', 'project_types' => ['Steel detailing', 'Precast']]],
                ['revit', 'Revit', ['prefix' => 'RV', 'project_types' => ['Scan to BIM', 'Scan to CAD']]],
            ],
            'lead_source' => ['Website enquiry', 'Email enquiry', 'Referral (client)', 'Referral (partner)', 'LinkedIn / social', 'Cold outreach (SDR)',
                'Trade show / event', 'Government tender portal', 'Private tender / RFQ', 'Vendor empanelment', 'Existing client - new project',
                'Existing client - new division', 'Campaign', 'Other'],
            'industry' => ['Infrastructure', 'Construction', 'Fabrication', 'Government', 'Utilities', 'Energy', 'Oil & gas', 'Real estate', 'Other'],
            'client_type' => ['Government', 'PSU', 'Private', 'Individual'],
            'organisation_type' => ['Government department', 'PSU', 'Private company', 'Consultant', 'Fabricator', 'Contractor', 'Architect', 'Individual'],
            'currency' => [['INR', 'INR - Indian Rupee', ['symbol' => '₹']], ['USD', 'USD - US Dollar', ['symbol' => '$']], ['EUR', 'EUR - Euro', ['symbol' => '€']],
                ['NZD', 'NZD - New Zealand Dollar', ['symbol' => 'NZ$']], ['AUD', 'AUD - Australian Dollar', ['symbol' => 'A$']], ['GBP', 'GBP - Pound Sterling', ['symbol' => '£']]],
            'payment_terms' => [['immediate', 'Immediate', ['days' => 0]], ['7', '7 days', ['days' => 7]], ['15', '15 days', ['days' => 15]], ['30', '30 days', ['days' => 30]],
                ['45', '45 days', ['days' => 45]], ['60', '60 days', ['days' => 60]], ['milestone', 'Milestone', ['days' => null]]],
            'gst_registration' => [['registered', 'Registered'], ['unregistered', 'Unregistered'], ['composition', 'Composition'], ['sez', 'SEZ'], ['overseas', 'Overseas (no GSTIN)']],
            'contact_role' => ['Economic buyer / decision maker', 'Technical evaluator', 'Procurement', 'User', 'Influencer', 'Consultant / auditor', 'Accounts payable', 'Client project manager'],
            'activity_type' => ['Call', 'Meeting', 'Email', 'WhatsApp', 'Site visit', 'Video call', 'Demo', 'Proposal walkthrough', 'Account review', 'Note'],
            'activity_outcome' => ['Positive', 'Neutral', 'Negative', 'Needs follow-up'],
            'lifecycle' => [['prospect', 'Prospect'], ['active', 'Active'], ['at_risk', 'At risk'], ['dormant', 'Dormant'], ['reactivated', 'Reactivated']],
            'account_tier' => ['Strategic', 'Key', 'Standard'],
            'unit' => ['Hours', 'Days', 'Nos', 'Sheets', 'Tons', 'Sq km', 'Lump sum'],
            'gst_rate' => [['0', '0%'], ['5', '5%'], ['12', '12%'], ['18', '18%'], ['28', '28%']],
            'file_category' => ['Requirement', 'Quote', 'PO / award', 'Change order', 'Deliverable', 'Invoice', 'Tender', 'Vendor registration', 'Other'],
        ];
        $system = ['service_line', 'currency', 'payment_terms', 'gst_registration', 'lifecycle', 'gst_rate'];

        foreach ($lists as $list => $items) {
            foreach (array_values($items) as $i => $item) {
                [$value, $label, $meta] = is_array($item) ? [$item[0], $item[1], $item[2] ?? null] : [\Illuminate\Support\Str::slug($item, '_'), $item, null];

                if (DB::table('crm_options')->where(['company_id' => $companyId, 'list' => $list, 'value' => $value])->exists()) {
                    continue;
                }

                if ($list === 'service_line') {
                    // the Divisions (project types) a won PO of this line becomes
                    $meta['project_types'] = DB::table('project_types')->whereIn('name', $meta['project_types'])->pluck('id')->map(fn ($id) => (int) $id)->all();
                }

                DB::table('crm_options')->insert([
                    'company_id' => $companyId, 'list' => $list, 'value' => $value, 'label' => $label,
                    'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, 'sort_order' => $i + 1,
                    'is_active' => 1, 'is_system' => in_array($list, $system, true) ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function seedSettings(int $companyId): void
    {
        $defaults = [
            'default_currency' => 'INR',
            'fit_threshold' => '60',
            'lead_accept_sla_days' => '2',
            'followup_stale_days' => '3',
            'deal_stale_days' => '14',
            'file_max_mb' => '15',
            // numbering: {YY} = financial year start (April), {####} = the number padded; {LINE} = the service line's prefix
            'number.lead' => 'LD-{YY}-{####}',
            'number.tender' => 'TN-{YY}-{####}',
            'number.opportunity' => 'OPP-{YY}-{####}',
            'number.quote' => 'QT-{YY}-{####}',
            'number.po' => 'PO-{YY}-{####}',
            'number.project' => 'ARO-{LINE}{YY}-{###}',
            'number.lead.reset' => '1', 'number.tender.reset' => '1', 'number.opportunity.reset' => '1',
            'number.quote.reset' => '1', 'number.po.reset' => '1', 'number.project.reset' => '1',
            // approvers (role names); the quote limits are set by management (spec D9)
            'approval.tender_go.roles' => 'ceo',
            'approval.quote.level1' => 'bd_master',
            'approval.quote.level2' => 'ceo',
            'approval.quote.discount_pct' => '',
            'approval.quote.margin_pct' => '',
            'approval.quote.value' => '',
            'approval.quote.level2_value' => '',
            'po.verify.roles' => 'cfo',
        ];

        foreach ($defaults as $key => $value) {
            DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Tekla project numbers continue the register: ARO-TK26-486 was the last one (spec D11)
        DB::table('crm_number_series')->insertOrIgnore(['company_id' => $companyId, 'series' => 'project:TK', 'period' => '26',
            'last_number' => 486, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The three sales roles: an employee's own access (attendance, leave, payslips ...) plus the CRM. */
    private function roles(): void
    {
        foreach (DB::table('roles')->where('name', 'employee')->get(['id', 'company_id']) as $employee) {
            foreach (self::ROLES as $name => [$display, $description]) {
                if (DB::table('roles')->where('name', $name)->where('company_id', $employee->company_id)->exists()) {
                    continue;
                }

                $roleId = DB::table('roles')->insertGetId([
                    'name' => $name, 'display_name' => $display, 'description' => $description,
                    'company_id' => $employee->company_id, 'created_at' => now(), 'updated_at' => now(),
                ]);

                foreach (DB::table('permission_role')->where('role_id', $employee->id)->get(['permission_id', 'permission_type_id']) as $p) {
                    DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $p->permission_id, 'permission_type_id' => $p->permission_type_id]);
                }

                if (Schema::hasTable('role_menus')) {
                    foreach (DB::table('role_menus')->where('role_id', $employee->id)->pluck('menu_id') as $menuId) {
                        DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }

                // leave types list the roles they apply to
                if (class_exists(\App\Services\Leaves\LeaveTypeScope::class)) {
                    \App\Services\Leaves\LeaveTypeScope::include('role', [$roleId]);
                }
            }
        }
    }

    private function permissions(): void
    {
        $moduleId = DB::table('modules')->where('module_name', 'leads')->value('id');
        $roles = DB::table('roles')->get(['id', 'name']);

        foreach (self::PERMISSIONS as $name => [$label, $description, $allowed, $levels]) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if (!$permissionId) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $name, 'display_name' => $label, 'description' => $description, 'module_id' => $moduleId,
                    'is_custom' => 1, 'allowed_permissions' => $allowed, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('permissions')->where('id', $permissionId)->update(['allowed_permissions' => $allowed]);
            }

            foreach ($roles as $role) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $role->id, 'permission_id' => $permissionId,
                    'permission_type_id' => $levels[$role->name] ?? self::NONE,
                ]);
            }

            // user_permissions is what the application reads: the highest level any of their roles gives
            $byUser = [];

            foreach (DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->get(['ru.user_id', 'r.name']) as $row) {
                $level = $levels[$row->name] ?? self::NONE;
                $current = $byUser[$row->user_id] ?? self::NONE;
                // ALL (4) beats OWNED (2) beats NONE (5)
                $rank = fn ($l) => [self::ALL => 3, self::OWNED => 2, self::NONE => 0][$l] ?? 0;
                $byUser[$row->user_id] = $rank($level) > $rank($current) ? $level : $current;
            }

            $rows = DB::table('users')->pluck('id')->map(fn ($userId) => [
                'user_id' => $userId, 'permission_id' => $permissionId, 'permission_type_id' => $byUser[$userId] ?? self::NONE,
            ])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('user_permissions')->insertOrIgnore($chunk);
            }
        }
    }

    private function sidebar(): void
    {
        // the sidebar reads these two through user()->permission() (rule setting_all): "all" shows the page
        DB::table('sidebar_menus')->where('slug', 'crm-accounts-index')->update(['permission_rule' => 'setting_all']);

        if (DB::table('sidebar_menus')->where('slug', 'sales')->whereNull('parent_id')->exists()) {
            return;
        }

        $after = DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'leads')->first()
            ?? DB::table('sidebar_menus')->whereNull('parent_id')->where('slug', 'my-calendar-index')->first();
        $position = $after ? $after->sort_order + 1 : 5;
        $companyId = $after->company_id ?? DB::table('sidebar_menus')->whereNull('parent_id')->value('company_id');

        DB::table('sidebar_menus')->whereNull('parent_id')->where('sort_order', '>=', $position)->increment('sort_order');

        $parentId = DB::table('sidebar_menus')->insertGetId([
            'company_id' => $companyId, 'parent_id' => null, 'name' => 'Sales', 'slug' => 'sales', 'route' => null,
            'icon' => 'bi bi-graph-up-arrow', 'level' => 0, 'sort_order' => $position, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $children = [
            ['Accounts', 'crm-accounts-index', 'crm.accounts.index', 'view_crm_accounts', 'setting_all', 10],
            ['CRM Settings', 'crm-settings-index', 'crm.settings.index', 'manage_crm_settings', 'setting_all', 90],
        ];

        foreach ($children as [$name, $slug, $route, $permission, $rule, $sort]) {
            DB::table('sidebar_menus')->insert([
                'company_id' => $companyId, 'parent_id' => $parentId, 'name' => $name, 'slug' => $slug, 'route' => $route,
                'level' => 1, 'sort_order' => $sort, 'is_active' => 1,
                'permission_key' => $permission, 'permission_rule' => $rule,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $ids = DB::table('sidebar_menus')->where('parent_id', $parentId)->pluck('id', 'slug');
        $menuRoles = [
            'crm-accounts-index' => ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales', 'bd_sdr'],
            'crm-settings-index' => ['admin', 'manager_admin', 'bd_master'],
        ];

        foreach ($menuRoles as $slug => $roleNames) {
            foreach (DB::table('roles')->whereIn('name', $roleNames)->pluck('id') as $roleId) {
                foreach ([$parentId, $ids[$slug]] as $menuId) {
                    DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->where('slug', 'sales')->whereNull('parent_id')->pluck('id');
        $childIds = DB::table('sidebar_menus')->whereIn('parent_id', $menuIds)->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds->merge($childIds))->delete();
        DB::table('sidebar_menus')->whereIn('id', $childIds->merge($menuIds))->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($permissionId = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $permissionId)->delete();
                DB::table('permission_role')->where('permission_id', $permissionId)->delete();
                DB::table('permissions')->where('id', $permissionId)->delete();
            }
        }

        foreach (array_keys(self::ROLES) as $name) {
            foreach (DB::table('roles')->where('name', $name)->pluck('id') as $roleId) {
                if (DB::table('role_user')->where('role_id', $roleId)->exists()) {
                    continue;   // someone holds it: keep
                }
                DB::table('permission_role')->where('role_id', $roleId)->delete();
                DB::table('role_menus')->where('role_id', $roleId)->delete();
                DB::table('roles')->where('id', $roleId)->delete();
            }
        }

        foreach (['crm_approvals', 'crm_audits', 'crm_files', 'crm_activities', 'crm_number_series', 'crm_options', 'crm_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        // client_details / client_contacts columns are kept (data may be in them)
    }
};
