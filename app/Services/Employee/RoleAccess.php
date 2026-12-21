<?php

namespace App\Services\Employee;

use Illuminate\Support\Facades\DB;

/**
 * What the HR, Admin and CEO roles may use (the CEO role is the Chairman / MD and the CEO): the dashboards, HR (employees,
 * attendance, leave, shifts, holidays, exits), Biometric, Payroll and the
 * settings pages that belong to them (Attendance, Shift, Biometric, Leave,
 * Notice Period, Payslip and AI settings), Assets, and the Work modules -
 * Projects, Contracts and Tasks (MODULES: every permission except delete_*).
 *
 * Company-wide controls stay with the Super Admin: company / account details,
 * sign-up, business addresses, roles & permissions, modules, Data Clean.
 * Nothing here can delete (no delete_* permission is given).
 *
 * Applied by a migration to the roles on file, and again whenever a role is
 * made afresh (after Data Clean the import re-creates HR and Admin).
 */
class RoleAccess
{

    // CFO added 2026-11-24: the same pages as HR (migration 2026_11_24_100003_cfo_access_like_hr)
    public const ROLES = ['hr', 'manager_admin', 'ceo', 'vice_president', 'cfo'];   // Vice President as the CEO (2026-11-24)

    /** Granted at "all". */
    public const PERMISSIONS = [
        // dashboards
        'view_overview_dashboard', 'view_hr_dashboard',
        // employees
        'add_employees', 'view_employees', 'edit_employees', 'view_employee_menu', 'add_documents', 'view_documents',
        'edit_documents', 'view_leaves_taken', 'update_leaves_quota', 'manage_emergency_contact',
        'add_designation', 'view_designation', 'edit_designation', 'add_department', 'view_department', 'edit_department',
        'add_appreciation', 'view_appreciation', 'edit_appreciation', 'manage_award',
        'view_increment_promotion', 'manage_increment_promotion',
        // payroll
        'manage_payroll', 'payroll_prepare', 'payroll_approve', 'payroll_revoke', 'payroll_settings',
        // attendance, shifts
        'view_attendance', 'add_attendance', 'edit_attendance', 'view_shift_roster', 'manage_employee_shifts',
        // biometric: the day-to-day (device data, sync and logs - manage_biometric_system - stay with the Super Admin)
        'view_biometric', 'manage_biometric_exceptions', 'manage_biometric_mapping',
        // holidays and leave
        'add_holiday', 'view_holiday', 'edit_holiday', 'add_leave', 'view_leave', 'edit_leave', 'approve_or_reject_leaves',
        // their settings pages
        'manage_attendance_setting', 'manage_leave_setting',
        // assets
        'manage_assets',
    ];

    /**
     * Whole modules granted at "all": every permission they have, except the
     * delete_* ones (deleting stays with the Super Admin, as everywhere here).
     */
    public const MODULES = ['projects', 'contracts', 'tasks'];

    /** Left out for a role: the CEO looks at Biometric, HR and the Admin work it. */
    public const NOT_FOR = [
        'ceo' => ['manage_biometric_exceptions', 'manage_biometric_mapping'],
        'vice_president' => ['manage_biometric_exceptions', 'manage_biometric_mapping'],
    ];

    /** Given to one role only, at "all": HR runs Recruitment (positions to offers, and its settings). */
    public const ONLY_FOR = [
        'hr' => ['view_recruitment', 'manage_recruitment', 'manage_recruitment_settings'],
        'cfo' => ['view_recruitment', 'manage_recruitment', 'manage_recruitment_settings'],
    ];

    /** Sidebar entries for one role only, by route. */
    public const MENU_ONLY_FOR = [
        'hr' => [
            'recruitment.dashboard', 'job-positions.index', 'job-applications.index', 'candidates.index',
            'recruit-interviews.index', 'recruitment.reports', 'recruitment.form-links', 'recruitment-settings.index',
        ],
        'cfo' => [
            'recruitment.dashboard', 'job-positions.index', 'job-applications.index', 'candidates.index',
            'recruit-interviews.index', 'recruitment.reports', 'recruitment.form-links', 'recruitment-settings.index',
        ],
    ];

    /** Sidebar entries granted, by route (and the group headings they sit under). */
    public const MENU_ROUTES = [
        'dashboard', 'dashboard.advanced',
        // HR
        'departments.index', 'designations.index', 'employees.index', 'identity.index', 'probation-requests.index', 'attendances.index',
        'shifts.index', 'shift-requests.index', 'holidays.index', 'appreciations.index', 'resignations.index', 'resignation-management.index',
        'employee-exit.index', 'employee-termination.index',
        // Leave Management
        'leaves.index', 'time-permissions.index', 'leave-management.index', 'leave-year-end.index',
        // Payroll
        'my-payslips.index', 'payslips.index', 'pay-elements.index', 'payroll-run.index', 'payslips.generated',
        'payroll-register.index', 'payroll-dashboard.index', 'income-tax.index', 'statutory-returns.index', 'settlements.index', 'ot-hours.index',
        // Biometric: the day-to-day (the technical screens follow manage_biometric_system)
        'biometric.overview', 'biometric.review', 'biometric.exceptions', 'biometric.profile', 'biometric.punch-log', 'biometric.employees', 'biometric.comparison',
        // Assets
        'assets.index', 'assets.assigned', 'asset-types.index', 'asset-logs.index',
        // Work
        'projects.index', 'contracts.index', 'tasks.index',
        // Settings
        'attendance-settings.index', 'employee-shifts.index', 'leaves-settings.index',
        'notice-period-settings.index', 'payslip-settings.index', 'profile-settings.index',
    ];

    /** Give every HR / Admin role on file its access. @return array<string, int> users updated per role */
    public static function applyAll(): array
    {
        $done = [];

        foreach (self::ROLES as $name) {
            $roleId = DB::table('roles')->where('name', $name)->value('id');

            if ($roleId) {
                $done[$name] = self::apply((int) $roleId);
            }
        }

        return $done;
    }

    /** Every non-delete permission of MODULES. */
    public static function modulePermissionIds()
    {
        return DB::table('permissions as p')
            ->join('modules as m', 'm.id', '=', 'p.module_id')
            ->whereIn('m.module_name', self::MODULES)
            ->where('p.name', 'not like', 'delete\_%')
            ->pluck('p.id');
    }

    /** @return int how many people with the role had their permissions refreshed */
    public static function apply(int $roleId): int
    {
        $all = (int) DB::table('permission_types')->where('name', 'all')->value('id');
        $roleName = DB::table('roles')->where('id', $roleId)->value('name');
        $names = array_merge(array_diff(self::PERMISSIONS, self::NOT_FOR[$roleName] ?? []), self::ONLY_FOR[$roleName] ?? []);
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id')
            ->merge(self::modulePermissionIds());

        foreach ($ids as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['permission_type_id' => $all]
            );
        }

        // The menu entries, with the headings above them.
        $menus = DB::table('sidebar_menus')->whereIn('route', array_merge(self::MENU_ROUTES, self::MENU_ONLY_FOR[$roleName] ?? []))->get(['id', 'parent_id']);
        $menuIds = $menus->pluck('id')->merge($menus->pluck('parent_id'))->filter()->unique();

        foreach ($menuIds as $menuId) {
            if (!DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $menuId)->exists()) {
                DB::table('role_menus')->insert(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // A linked entry the role cannot open (the CEO's Employee Mapping) comes off.
        $levels = \App\Services\Access\MenuPermissions::roleLevels($roleId);

        foreach (DB::table('sidebar_menus')->whereIn('id', $menuIds)->get(['id', 'permission_key', 'permission_rule']) as $menu) {
            $need = \App\Services\Access\MenuPermissions::required($menu);

            if ($need && !\App\Services\Access\MenuPermissions::levelPasses($levels[$need[0]] ?? 'none', $need[1])) {
                DB::table('role_menus')->where('role_id', $roleId)->where('menu_id', $menu->id)->delete();
            }
        }

        // People with the role work with its permissions (the extra role decides them).
        $users = DB::table('role_user')->where('role_id', $roleId)->pluck('user_id');

        foreach ($users as $userId) {
            if ($user = \App\Models\User::withoutGlobalScopes()->find($userId)) {
                $user->assignUserRolePermission($roleId);
                cache()->forget('sidebar_user_perms_' . $userId);
                cache()->forget('sidebar_menus_' . $userId);
            }
        }

        return $users->count();
    }

}
