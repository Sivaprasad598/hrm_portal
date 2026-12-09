<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CRM decisions taken on 2026-12-09 (docs/crm/CRM_BUILD_SPEC.md section 9):
 *
 * D12 - two sales roles, their access decided in Settings -> Roles & Permissions:
 *       "Sales Person" (bd_sales) and "Sales Manager" (bd_master); the separate SDR role is dropped (a Sales Person
 *       adds and works leads; the lead keeps who added it). The CRM permissions get their own "Sales" module row
 *       there (they were under the old Worksuite "Leads" module), switched on for admin and employee roles.
 * D9  - quote approval limits (CRM Settings -> Approvals; editable): a quote goes to the Sales Manager when its
 *       discount is above 10 %, its margin below 25 % or its value above Rs 10 lakh; to the CEO as well above Rs 50 lakh.
 *       Only filled where still empty, so a value set by hand is kept.
 * D3  - service lines stay mapped to Divisions as seeded (GIS: GIS + Field survey; Tekla: Steel detailing + Precast;
 *       Revit: Scan to BIM + Scan to CAD); nothing to change.
 *
 * Safe to run more than once.
 */
return new class extends Migration {

    private const CRM_PERMISSIONS = ['view_crm_accounts', 'edit_crm_accounts', 'manage_crm_settings', 'view_crm_leads', 'add_crm_leads', 'edit_crm_leads'];

    public function up(): void
    {
        // D12: the two roles
        DB::table('roles')->where('name', 'bd_sales')->update(['display_name' => 'Sales Person',
            'description' => 'Adds and works leads, owns accounts, opportunities and quotes; access set in Roles & Permissions.']);
        DB::table('roles')->where('name', 'bd_master')->update(['display_name' => 'Sales Manager',
            'description' => 'Runs the sales team: every CRM record, assignment, quote approval; access set in Roles & Permissions.']);

        foreach (DB::table('roles')->where('name', 'bd_sdr')->pluck('id') as $roleId) {
            if (DB::table('role_user')->where('role_id', $roleId)->exists()) {
                DB::table('roles')->where('id', $roleId)->update(['display_name' => 'Lead Gen / SDR (old)']);   // someone holds it: keep
                continue;
            }

            DB::table('permission_role')->where('role_id', $roleId)->delete();
            DB::table('role_menus')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }

        // D12: a "Sales" module row for the CRM permissions in Roles & Permissions
        $moduleId = DB::table('modules')->where('module_name', 'sales')->value('id') ?: DB::table('modules')->insertGetId([
            'module_name' => 'sales', 'description' => 'CRM: accounts, leads, tenders, opportunities, quotes, purchase orders',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('permissions')->whereIn('name', self::CRM_PERMISSIONS)->update(['module_id' => $moduleId]);

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (['admin', 'employee'] as $type) {
                if (!DB::table('module_settings')->where(['company_id' => $companyId, 'module_name' => 'sales', 'type' => $type])->exists()) {
                    DB::table('module_settings')->insert(['company_id' => $companyId, 'module_name' => 'sales', 'type' => $type, 'status' => 'active',
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }

            // D9: quote approval limits, where not set yet
            foreach (['approval.quote.discount_pct' => '10', 'approval.quote.margin_pct' => '25', 'approval.quote.value' => '1000000',
                'approval.quote.level2_value' => '5000000', 'approval.quote.level1' => 'bd_master', 'approval.quote.level2' => 'ceo'] as $key => $value) {
                $current = DB::table('crm_settings')->where(['company_id' => $companyId, 'key' => $key])->value('value');

                if ($current === null || $current === '') {
                    DB::table('crm_settings')->updateOrInsert(['company_id' => $companyId, 'key' => $key], ['value' => $value, 'updated_at' => now()]);
                }
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $leads = DB::table('modules')->where('module_name', 'leads')->value('id');
        DB::table('permissions')->whereIn('name', self::CRM_PERMISSIONS)->update(['module_id' => $leads]);
        DB::table('module_settings')->where('module_name', 'sales')->delete();
        DB::table('modules')->where('module_name', 'sales')->delete();
        DB::table('roles')->where('name', 'bd_sales')->update(['display_name' => 'BD / Sales']);
        DB::table('roles')->where('name', 'bd_master')->update(['display_name' => 'BD Master']);
    }
};
