<?php

namespace AppModules\Crm\Services;

use Illuminate\Support\Facades\DB;

/**
 * Who may do what in the CRM, from the role permissions (Settings -> Roles / Access):
 * view_crm_accounts (all, owned = those of my team and me, none), edit_crm_accounts (all, owned = accounts they own, none), manage_crm_settings (all / none).
 */
class CrmAccess
{
    public static function level(string $permission): string
    {
        if (!user()) {
            return 'none';
        }

        return (string) (user()->permission($permission) ?: 'none');
    }

    /** all / owned / none */
    public static function accounts(string $action = 'view'): string
    {
        $level = self::level($action . '_crm_accounts');

        return in_array($level, ['all', 'owned'], true) ? $level : ($level === 'both' ? 'owned' : 'none');
    }

    /** @var array<int, int[]> */
    protected static array $teams = [];

    /**
     * Me and everybody who reports to me, directly or further down (SRS 2.3: people see their own and their team's
     * records). The reporting line is the one in HR, only read here.
     *
     * @return int[]
     */
    public static function team(): array
    {
        $me = (int) user()->id;

        if (!isset(self::$teams[$me])) {
            $all = $next = [$me];

            while ($next = array_diff(DB::table('employee_details')->whereIn('reporting_to', $next)->pluck('user_id')->map(fn ($id) => (int) $id)->all(), $all)) {
                $all = array_merge($all, array_values($next));
            }

            self::$teams[$me] = array_values(array_unique($all));
        }

        return self::$teams[$me];
    }

    /** Is one of these people me or somebody in my team? */
    public static function inTeam(...$userIds): bool
    {
        return (bool) array_intersect(array_map('intval', $userIds), self::team());
    }

    public static function canSeeAccounts(): bool
    {
        return self::accounts('view') !== 'none';
    }

    public static function canViewAccount(object $account): bool
    {
        $level = self::accounts('view');

        return self::owns($level, $account) || ($level === 'owned' && self::inTeam($account->account_owner_id ?? 0));
    }

    public static function canEditAccount(object $account): bool
    {
        return self::owns(self::accounts('edit'), $account);
    }

    public static function canManageSettings(): bool
    {
        return self::level('manage_crm_settings') === 'all';
    }

    protected static function owns(string $level, object $account): bool
    {
        return $level === 'all' || ($level === 'owned' && (int) ($account->account_owner_id ?? 0) === (int) user()->id);
    }
}
