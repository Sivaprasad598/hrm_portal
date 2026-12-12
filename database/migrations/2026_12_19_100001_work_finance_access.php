<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Role-based access for Work, Finance and Clients: the features that were fixed
 * to a list of roles become permissions, so Settings -> Access can switch them
 * per role. Each role (and each person, through their roles) gets exactly what
 * the old list gave - nothing changes on the day this runs.
 *
 * Idempotent: a permission already there is left as it is, rows are only
 * added (insertOrIgnore), never overwritten.
 */
return new class extends Migration
{
    private const ALL = 4;

    private const NONE = 5;

    /** name => [label, description, module, roles that had it] */
    private const PERMISSIONS = [
        'finance_access' => ['Finance: use', 'Invoices, payments, credit/debit notes, refunds, recurring invoices and e-invoices', 'invoices',
            ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'hr']],
        'finance_manage' => ['Finance: manage', 'Invoice settings, cancel receipts/notes/refunds, pay claims and bills, expense categories', 'invoices',
            ['admin', 'manager_admin', 'cfo']],
        'approve_any_expense_claim' => ['Approve any expense claim', 'Approve claims of people who do not report to them', 'expenses',
            ['admin', 'manager_admin', 'cfo', 'ceo', 'vice_president']],
        'view_project_profit' => ['Project money and profit', 'Project cost, billing and profit (dashboards, project page, profitability)', 'projects',
            ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo']],
        'view_all_employee_kpis' => ['Everyone\'s KPIs', 'Employee KPIs of all people (others see their own)', 'projects',
            ['admin', 'manager_admin', 'ceo', 'vice_president', 'cfo', 'hr', 'manager']],
    ];

    public function up(): void
    {
        $roles = DB::table('roles')->get(['id', 'name']);
        $userRoles = DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->get(['ru.user_id', 'r.name'])->groupBy('user_id');
        $users = DB::table('users')->pluck('id');

        foreach (self::PERMISSIONS as $name => [$label, $description, $module, $had]) {
            $moduleId = DB::table('modules')->where('module_name', $module)->value('id');

            $permissionId = DB::table('permissions')->where('name', $name)->value('id') ?: DB::table('permissions')->insertGetId([
                'name' => $name, 'display_name' => $label, 'description' => $description, 'module_id' => $moduleId,
                'is_custom' => 1, 'allowed_permissions' => '{"all":4, "none":5}', 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($roles as $role) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $permissionId,
                    'permission_type_id' => in_array($role->name, $had, true) ? self::ALL : self::NONE]);
            }

            $rows = [];

            foreach ($users as $userId) {
                $names = isset($userRoles[$userId]) ? $userRoles[$userId]->pluck('name')->all() : [];
                $rows[] = ['user_id' => $userId, 'permission_id' => $permissionId,
                    'permission_type_id' => array_intersect($had, $names) ? self::ALL : self::NONE];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('user_permissions')->insertOrIgnore($chunk);
            }
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PERMISSIONS) as $name) {
            if ($id = DB::table('permissions')->where('name', $name)->value('id')) {
                DB::table('user_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
    }
};
