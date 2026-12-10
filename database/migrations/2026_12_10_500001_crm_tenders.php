<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 3: Tenders (docs/crm/CRM_BUILD_SPEC.md 6.2, ARO-CRM-SRS-001 3.9, 3.11-3.13 AC-3.07).
 *
 *   crm_tenders          one row per tender: identity, dates, money (fee, EMD), bid owner, status, checklist, outcome
 *   crm_tender_progress  each status change (from, to, note, who, when)
 *
 * Lists (CRM Settings -> Lists): tender documents (checklist), tender loss reasons, tender cancel reasons.
 * Permissions: view_crm_tenders / edit_crm_tenders (all / owned / none), add_crm_tenders (all / none).
 * Sidebar: Sales -> Tenders (by role). Go/No-Go approvers: CRM setting approval.tender_go.roles (CEO, D13).
 * Safe to run more than once.
 */
return new class extends Migration {

    private const ALL = 4;
    private const OWNED = 2;
    private const NONE = 5;

    private const PERMISSIONS = [
        'view_crm_tenders' => ['View Tenders', 'See tenders (their own as bid owner, or every tender).', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'ceo' => self::ALL, 'vice_president' => self::ALL, 'bd_master' => self::ALL, 'cfo' => self::ALL,
                'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
        'add_crm_tenders' => ['Add Tenders', 'Register tenders and import them from a sheet.', '{"all":4, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::ALL, 'bd_sdr' => self::ALL]],
        'edit_crm_tenders' => ['Edit Tenders', 'Change tenders and move their status.', '{"all":4, "owned":2, "none":5}',
            ['admin' => self::ALL, 'manager_admin' => self::ALL, 'bd_master' => self::ALL, 'bd_sales' => self::OWNED, 'bd_sdr' => self::OWNED]],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('crm_tenders')) {
            Schema::create('crm_tenders', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('number', 20);
                $t->string('status', 30)->default('identified')->index();
                $t->string('hold_from', 30)->nullable();                   // the status On Hold came from, to go back to
                // identity
                $t->string('title', 255);
                $t->string('type', 20)->default('government');            // government / private
                $t->unsignedInteger('client_id')->nullable()->index();     // the department / client (account)
                $t->string('authority', 191)->nullable();                  // tendering authority
                $t->string('reference_no', 120)->nullable();
                $t->string('portal_url', 500)->nullable();
                $t->string('service_line', 20)->nullable();
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                // dates
                $t->date('publication_date')->nullable();
                $t->dateTime('prebid_at')->nullable();
                $t->string('prebid_link', 500)->nullable();
                $t->dateTime('deadline_at')->index();
                $t->dateTime('submitted_at')->nullable();
                // money
                $t->decimal('estimated_value', 15, 2)->nullable();
                $t->char('currency', 3)->default('INR');
                $t->decimal('tender_fee', 12, 2)->nullable();
                $t->decimal('emd_amount', 15, 2)->nullable();
                $t->boolean('emd_exempt')->default(false);
                $t->string('emd_exempt_details', 255)->nullable();
                // ownership and progress
                $t->unsignedInteger('bid_owner_id')->nullable()->index();
                $t->string('checklist', 1000)->nullable();                 // comma list of tender_document values ticked
                $t->string('next_action', 191)->nullable();
                $t->date('next_action_date')->nullable()->index();
                $t->string('award_reference', 120)->nullable();
                $t->decimal('award_value', 15, 2)->nullable();
                $t->string('loss_reason', 60)->nullable();
                $t->string('competitor', 191)->nullable();
                $t->string('close_note', 500)->nullable();                 // cancel / not-awarded / disqualified note
                $t->boolean('pending_opportunity')->default(false);        // awarded before Opportunities (phase 4)
                $t->text('description')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'number']);
            });
        }

        if (!Schema::hasTable('crm_tender_progress')) {
            Schema::create('crm_tender_progress', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tender_id')->index();
                $t->string('from_status', 30)->nullable();
                $t->string('to_status', 30);
                $t->string('note', 500)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $this->options((int) $companyId);

            DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => 'tender.alert_days', 'value' => '3', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => 'tender.alert_email', 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);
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
            'tender_document' => ['Technical bid', 'Financial bid', 'Company profile', 'Experience certificates', 'Financial statements (3 years)', 'GST certificate',
                'PAN', 'MSME / Udyam certificate', 'EMD / exemption proof', 'Tender fee receipt', 'Power of attorney', 'Declarations / affidavits', 'Signed tender document'],
            'tender_loss_reason' => ['Price (L1 elsewhere)', 'Technically disqualified', 'Eligibility not met', 'Cancelled by the authority', 'Competitor relationship', 'Other'],
            'tender_cancel_reason' => ['No-Go decision', 'Not eligible', 'Deadline missed', 'Scope not a fit', 'Cancelled by the authority', 'Other'],
        ];

        foreach ($lists as $list => $items) {
            foreach (array_values($items) as $i => $label) {
                DB::table('crm_options')->insertOrIgnore([
                    'company_id' => $companyId, 'list' => $list, 'value' => \Illuminate\Support\Str::slug(str_replace(['/', '(', ')'], ' ', $label), '_'),
                    'label' => $label, 'sort_order' => $i + 1, 'is_active' => 1, 'is_system' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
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

        $menuId = DB::table('sidebar_menus')->where('slug', 'crm-tenders-index')->value('id') ?: DB::table('sidebar_menus')->insertGetId([
            'company_id' => $sales->company_id, 'parent_id' => $sales->id, 'name' => 'Tenders', 'slug' => 'crm-tenders-index',
            'route' => 'crm.tenders.index', 'level' => 1, 'sort_order' => 25, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (DB::table('roles')->whereIn('name', ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'bd_master', 'bd_sales', 'bd_sdr'])->pluck('id') as $roleId) {
            foreach ([$sales->id, $menuId] as $id) {
                DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('sidebar_menus')->where('slug', 'crm-tenders-index')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $menuIds)->delete();
        DB::table('sidebar_menus')->whereIn('id', $menuIds)->delete();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }

        DB::table('crm_options')->whereIn('list', ['tender_document', 'tender_loss_reason', 'tender_cancel_reason'])->delete();
        Schema::dropIfExists('crm_tender_progress');
        Schema::dropIfExists('crm_tenders');
    }
};
