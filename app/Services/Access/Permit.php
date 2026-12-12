<?php

namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/**
 * A yes/no switch for features that used to be fixed to a list of roles
 * (Finance, project profit, employee KPIs). The switch is a permission set per
 * role in Settings -> Access, so it can be changed there; on the day it was
 * added each role got exactly the access its old list gave.
 *
 * Admin always passes (so nobody can lock the admin out). If the permission
 * does not exist yet (migration not run) the old role list still decides.
 */
class Permit
{
    /** Permissions that exist, looked up once per request. */
    protected static ?array $known = null;

    public static function has(string $permission, array $fallbackRoles = []): bool
    {
        if (!user()) {
            return false;
        }

        $roles = user_roles();

        if (in_array('admin', $roles, true)) {
            return true;
        }

        self::$known ??= array_flip(DB::table('permissions')->whereIn('name', self::NAMES)->pluck('name')->all());

        if (!isset(self::$known[$permission])) {
            return (bool) array_intersect($fallbackRoles, $roles);
        }

        return user()->permission($permission) === 'all';
    }

    /** The switches this class reads (added by 2026_12_19_100001_work_finance_access). */
    const NAMES = ['finance_access', 'finance_manage', 'approve_any_expense_claim', 'view_project_profit', 'view_all_employee_kpis'];

    /** After the permissions table changes in the same request (tests, migrations). */
    public static function forget(): void
    {
        self::$known = null;
    }
}
