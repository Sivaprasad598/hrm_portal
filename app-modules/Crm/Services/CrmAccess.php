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

        $level = (string) (user()->permission($permission) ?: 'none');

        // inside asOwned(): a manager of some service lines is, outside them, only as wide as their team
        return self::$owned && $level === 'all' && preg_match('/^(view|edit)_crm_/', $permission) ? 'owned' : $level;
    }

    protected static bool $owned = false;

    /** @var array<int, ?array> */
    protected static array $lines = [];

    /**
     * The service lines this person manages (CRM Settings -> Service lines -> Managers of this line), or null when they
     * are not limited (admins, and managers not named on any line). SRS 2.3: managers see all records in their line.
     */
    public static function lines(): ?array
    {
        if (!user()) {
            return null;
        }
        $me = (int) user()->id;
        if (!array_key_exists($me, self::$lines)) {
            $mine = user()->hasRole('admin') ? [] : \AppModules\Crm\Support\Options::of('service_line', false)
                ->filter(fn ($l) => in_array($me, array_map('intval', (array) ($l->meta['managers'] ?? [])), true))->pluck('value')->values()->all();
            self::$lines[$me] = $mine ?: null;
        }

        return self::$lines[$me];
    }

    /** May a manager limited to some lines see a record of this line? (true when not limited) */
    public static function lineOk(?string $line): bool
    {
        $lines = self::lines();

        return self::$owned || $lines === null || in_array((string) $line, $lines, true);
    }

    /** Run a check as if "all" were "owned" (the record is outside the person's lines). */
    public static function asOwned(callable $fn)
    {
        $was = self::$owned;
        self::$owned = true;
        try {
            return $fn();
        } finally {
            self::$owned = $was;
        }
    }

    public static function forgetLines(): void
    {
        self::$lines = [];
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
