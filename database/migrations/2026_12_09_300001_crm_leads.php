<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 2: Leads (docs/crm/CRM_BUILD_SPEC.md 6.1, ARO-CRM-SRS-001 3.1-3.8, 3.10-3.13).
 *
 *   crm_leads          one row per lead: contact, company, address, interest, decision data, qualification,
 *                      follow-up, hand-off to Sales, nurture, conversion
 *   crm_lead_answers   the service-line questionnaire (GIS / Tekla / Revit), one row per answer
 *
 * Lists (CRM Settings -> Lists): salutation, preferred contact, budget status, procurement type, timeline,
 * rating, disqualify reasons, nurture reasons. Permissions: view_crm_leads / edit_crm_leads (all / owned / none),
 * add_crm_leads (all / none). Sidebar: Sales -> Leads (shown by role; the page checks the permission).
 * Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_leads' => ['View Leads', 'See leads (their own, or every lead).', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL,
                'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
        'add_crm_leads' => ['Add Leads', 'Add leads and import them from a sheet.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::ALL, 'bd_sdr' => self::ALL]],
        'edit_crm_leads' => ['Edit Leads', 'Change leads, move their status, hand them over, convert them.', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_leads')) {
            Schema::create('crm_leads', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('number', 20);
                $t->string('status', 20)->default('new')->index();
                // ownership
                $t->unsignedInteger('owner_id')->nullable()->index();
                $t->unsignedInteger('sdr_id')->nullable();
                // contact
                $t->string('salutation', 20)->nullable();
                $t->string('first_name', 100)->nullable();
                $t->string('last_name', 100);
                $t->string('title', 120)->nullable();
                $t->string('contact_role', 60)->nullable();
                $t->string('email', 191)->nullable()->index();
                $t->string('email2', 191)->nullable();
                $t->string('phone', 30)->nullable();
                $t->string('mobile', 30)->nullable();
                $t->string('preferred_contact', 20)->nullable();
                // company
                $t->string('company_name', 191);
                $t->unsignedInteger('client_id')->nullable()->index();   // the existing account (client user id)
                $t->string('website', 191)->nullable();
                $t->string('industry', 60)->nullable();
                $t->string('client_type', 60)->nullable();
                $t->unsignedInteger('employees_count')->nullable();
                $t->decimal('annual_revenue', 15, 2)->nullable();
                // address
                $t->unsignedInteger('country_id')->nullable();
                $t->string('state', 120)->nullable();
                $t->string('city', 120)->nullable();
                $t->string('street', 255)->nullable();
                $t->string('postcode', 20)->nullable();
                $t->decimal('latitude', 10, 7)->nullable();
                $t->decimal('longitude', 10, 7)->nullable();
                // interest
                $t->string('service_line', 20)->index();                  // gis / tekla / revit / multiple
                $t->string('service_lines', 120)->nullable();              // for "multiple": comma list
                $t->string('source', 60);
                $t->string('campaign', 191)->nullable();
                $t->text('trigger')->nullable();
                // decision
                $t->string('decision_maker_name', 150)->nullable();
                $t->string('decision_maker_title', 150)->nullable();
                $t->string('budget_status', 30)->nullable();
                $t->string('procurement_type', 30)->nullable();
                $t->string('competitor', 191)->nullable();
                $t->date('expected_decision_date')->nullable();
                // qualification
                $t->string('rating', 10)->nullable();
                $t->unsignedTinyInteger('fit_score')->default(0);
                $t->text('fit_breakdown')->nullable();
                $t->decimal('estimated_value', 15, 2)->nullable();
                $t->char('currency', 3)->nullable();
                $t->string('expected_timeline', 30)->nullable();
                $t->string('qualified_override', 255)->nullable();        // why qualified below the threshold (BD Master)
                $t->string('disqualify_reason', 40)->nullable();
                $t->string('disqualify_note', 255)->nullable();
                $t->string('nurture_reason', 40)->nullable();
                $t->string('nurture_note', 255)->nullable();
                $t->unsignedTinyInteger('nurture_cycles')->default(0);
                $t->date('recheck_date')->nullable();
                $t->string('return_reason', 255)->nullable();
                // follow-up
                $t->string('next_action', 191)->nullable();
                $t->date('next_action_date')->nullable()->index();
                $t->date('preferred_meeting_date')->nullable();
                $t->text('description')->nullable();
                $t->boolean('email_opt_out')->default(false);
                // hand-off to Sales
                $t->unsignedInteger('handoff_to_id')->nullable()->index();
                $t->string('handoff_status', 20)->nullable();              // pending / accepted / rejected
                $t->dateTime('handoff_due_at')->nullable();
                $t->dateTime('handoff_at')->nullable();
                // duplicates
                $t->boolean('duplicate_flag')->default(false);
                $t->string('duplicate_note', 255)->nullable();
                // conversion
                $t->dateTime('converted_at')->nullable();
                $t->unsignedInteger('converted_by')->nullable();
                $t->unsignedBigInteger('contact_id')->nullable();
                $t->boolean('pending_opportunity')->default(false);
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'number']);
            });
        }

        if (!Schema::hasTable('crm_lead_answers')) {
            Schema::create('crm_lead_answers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lead_id')->index();
                $t->string('line', 20);
                $t->string('question', 60);
                $t->text('value')->nullable();                             // json for multi-select
                $t->timestamps();
                $t->unique(['lead_id', 'line', 'question']);
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $this->options((int) $companyId);
        }

        $this->permissions();
        $this->sidebar();

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    private function options(int $companyId): void
    {
        $lists = [
            'salutation' => ['Mr.', 'Ms.', 'Mrs.', 'Dr.', 'Prof.', 'Er.'],
            'preferred_contact' => ['Email', 'Phone', 'WhatsApp', 'Meeting'],
            'budget_status' => [['confirmed', 'Confirmed'], ['estimated', 'Estimated'], ['not_decided', 'Not decided']],
            'procurement_type' => [['direct', 'Direct contract'], ['tender', 'Tender'], ['rfq', 'RFQ'], ['subcontract', 'Subcontract']],
            'expected_timeline' => [['1w', 'Within 1 week'], ['1m', 'Within 1 month'], ['3m', '1-3 months'], ['6m', '3-6 months'], ['6m_plus', 'More than 6 months'], ['not_decided', 'Not decided']],
            'lead_rating' => [['hot', 'Hot'], ['warm', 'Warm'], ['cold', 'Cold']],
            'disqualify_reason' => ['Budget', 'Competitor', 'No requirement', 'No response', 'Duplicate', 'Not a fit', 'Other'],
            'nurture_reason' => ['Timing', 'Budget', 'No response', 'Lost to incumbent', 'Other'],
        ];
        $system = ['budget_status', 'procurement_type', 'expected_timeline', 'lead_rating'];

        foreach ($lists as $list => $items) {
            foreach (array_values($items) as $i => $item) {
                [$value, $label] = is_array($item) ? $item : [\Illuminate\Support\Str::slug(rtrim($item, '.'), '_'), $item];
                DB::table('crm_options')->insertOrIgnore([
                    'company_id' => $companyId, 'list' => $list, 'value' => $value, 'label' => $label, 'sort_order' => $i + 1,
                    'is_active' => 1, 'is_system' => in_array($list, $system, true) ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function permissions(): void
    {
        $moduleId = DB::table('modules')->where('module_name', 'leads')->value('id');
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

        if (!$sales || DB::table('sidebar_menus')->where('slug', 'crm-leads-index')->exists()) {
            return;
        }

        // shown to the roles below (role menus); the page itself checks view_crm_leads (own leads or all)
        $menuId = DB::table('sidebar_menus')->insertGetId([
            'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'Leads', 'slug' => 'crm-leads-index',
            'route' => 'crm.leads.index', 'level' => 1, 'sort_order' => 20, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'bd_master', 'bd_sales', 'bd_sdr'])->pluck('id') as $roleId) {
            foreach ([$sales->id, $menuId] as $id) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->where('slug', 'crm-leads-index')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        DB::table('crm_options')->whereIn('list', ['salutation', 'preferred_contact', 'budget_status', 'procurement_type', 'expected_timeline',
            'lead_rating', 'disqualify_reason', 'nurture_reason'])->delete();
        Schema::dropIfExists('crm_lead_answers');
        Schema::dropIfExists('crm_leads');
    }
};
