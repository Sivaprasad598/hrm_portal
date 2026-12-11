<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 5: Purchase Orders, payment milestones, Finance verification, and the Work project + delivery handoff
 * checklist made from a PO (docs/crm/CRM_BUILD_SPEC.md 6.5, ARO-CRM-SRS-001 5.5-5.7, AC-5.01 - 5.09, AC-5.13 - 5.15).
 *
 *   crm_purchase_orders     one row per PO (or award evidence): client PO no., dates, value, terms, verification, status
 *   crm_po_milestones       its payment milestones (must total 100 %)
 *   crm_po_projects         which Work projects a PO funds (one PO may fund several; a project may have several POs)
 *   crm_project_details     the CRM side of a Work project (1:1): PO / quote / opportunity, PE, priority, handoff state ...
 *   crm_handoff_checklists  the delivery handoff items of a project (AC-5.01 - 5.09)
 *
 * Lists: milestone triggers, project priorities. Settings: po.expiry_days 30. Permissions: view / add / edit POs.
 * Sidebar: Sales -> Purchase Orders. Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_purchase_orders' => ['View Purchase Orders', 'See POs and project handoffs (their own, or all).', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL, 'cfo' => self::ALL,
                'bd_sales' => self::OWNED]],
        'add_crm_purchase_orders' => ['Add Purchase Orders', 'Record a PO / award (makes the project and the handoff checklist).', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::ALL]],
        'edit_crm_purchase_orders' => ['Edit Purchase Orders', 'Change POs and milestones, tick the handoff checklist.', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::OWNED]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_purchase_orders')) {
            Schema::create('crm_purchase_orders', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('number', 20);                                       // PO-26-0001
                $t->string('client_po_number', 120);                            // as printed on the PO (or the client's award reference)
                $t->boolean('award_evidence')->default(false);                  // no formal PO: an email / letter award
                $t->unsignedInteger('client_id')->index();
                $t->unsignedBigInteger('opportunity_id')->index();
                $t->unsignedBigInteger('quote_id')->nullable()->index();
                $t->unsignedBigInteger('contact_id')->nullable();
                $t->date('po_date');
                $t->date('received_date');
                $t->date('expiry_date')->nullable()->index();
                $t->decimal('value', 15, 2);                                    // before tax
                $t->char('currency', 3)->default('INR');
                $t->decimal('exchange_rate', 12, 4)->nullable();
                $t->string('billing_address', 1000)->nullable();
                $t->string('payment_terms', 40)->nullable();
                $t->string('source', 40)->nullable();                           // business generated through (lead source list)
                $t->unsignedInteger('bd_member_id')->nullable()->index();       // credited for the target
                $t->string('verification', 20)->default('pending')->index();    // pending / verified / rejected
                $t->unsignedInteger('verified_by')->nullable();
                $t->dateTime('verified_at')->nullable();
                $t->string('verification_note', 500)->nullable();
                $t->string('status', 20)->default('received')->index();         // received / partially_invoiced / fully_invoiced / closed / cancelled
                $t->string('cancel_reason', 500)->nullable();
                $t->text('notes')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'number']);
                $t->index(['company_id', 'client_id', 'client_po_number'], 'crm_po_client_number');
            });
        }

        if (!Schema::hasTable('crm_po_milestones')) {
            Schema::create('crm_po_milestones', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('po_id')->index();
                $t->unsignedSmallInteger('sort_order')->default(0);
                $t->string('name', 191);
                $t->decimal('percent', 6, 2);
                $t->decimal('amount', 15, 2);
                $t->string('trigger', 20)->nullable();                          // advance / submission / ifa / ifc / completion / date
                $t->date('due_date')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_po_projects')) {
            Schema::create('crm_po_projects', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('po_id')->index();
                $t->unsignedInteger('project_id')->index();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['po_id', 'project_id']);
            });
        }

        if (!Schema::hasTable('crm_project_details')) {
            Schema::create('crm_project_details', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('project_id')->unique();
                $t->unsignedBigInteger('opportunity_id')->nullable()->index();
                $t->unsignedBigInteger('quote_id')->nullable();
                $t->unsignedBigInteger('po_id')->nullable()->index();           // the PO it was made from
                $t->string('service_line', 20)->nullable();
                $t->string('priority', 10)->default('medium');                  // high / medium / low
                $t->unsignedInteger('pe_id')->nullable()->index();              // project engineer
                $t->unsignedBigInteger('client_pm_contact_id')->nullable();
                $t->string('location', 191)->nullable();
                $t->decimal('budget_cost', 15, 2)->nullable();                  // approved internal budget
                $t->decimal('awarded_amount', 15, 2)->nullable();
                $t->string('handoff_status', 20)->default('open');              // open / submitted / accepted / returned
                $t->unsignedInteger('handoff_submitted_by')->nullable();
                $t->dateTime('handoff_submitted_at')->nullable();
                $t->unsignedInteger('handoff_accepted_by')->nullable();
                $t->dateTime('handoff_accepted_at')->nullable();
                $t->string('handoff_note', 500)->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('crm_handoff_checklists')) {
            Schema::create('crm_handoff_checklists', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('project_id')->index();
                $t->string('item', 10);                                         // ac501 ... ac509
                $t->boolean('done')->default(false);
                $t->unsignedInteger('done_by')->nullable();
                $t->dateTime('done_at')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamps();
                $t->unique(['project_id', 'item']);
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $lists = [
                'milestone_trigger' => ['advance' => 'Advance', 'submission' => 'Submission', 'ifa' => 'IFA', 'ifc' => 'IFC', 'completion' => 'Completion', 'date' => 'On a date'],
                'project_priority' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
            ];

            foreach ($lists as $list => $items) {
                $i = 0;

                foreach ($items as $value => $label) {
                    DB::table('crm_options')->insertOrIgnore(['company_id' => $companyId, 'list' => $list, 'value' => $value, 'label' => $label,
                        'sort_order' => ++$i, 'is_active' => 1, 'is_system' => 1, 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => 'po.expiry_days', 'value' => '30', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->permissions();
        $this->sidebar();

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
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

        $menuId = DB::table('sidebar_menus')->where('slug', 'crm-purchase-orders')->value('id') ?: DB::table('sidebar_menus')->insertGetId([
            'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'Purchase Orders', 'slug' => 'crm-purchase-orders',
            'route' => 'crm.pos.index', 'level' => 1, 'sort_order' => 28, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales'])->pluck('id') as $roleId) {
            foreach ([$sales->id, $menuId] as $id) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->where('slug', 'crm-purchase-orders')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        DB::table('crm_options')->whereIn('list', ['milestone_trigger', 'project_priority'])->delete();

        foreach (['crm_handoff_checklists', 'crm_project_details', 'crm_po_projects', 'crm_po_milestones', 'crm_purchase_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
