<?php

namespace AppModules\Crm\Services;

/**
 * Who may do what in the CRM, from the role permissions (Settings -> Roles / Access):
 * view_crm_accounts (all / none), edit_crm_accounts (all, owned = accounts they own, none), manage_crm_settings (all / none).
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

    public static function canSeeAccounts(): bool
    {
        return self::accounts('view') !== 'none';
    }

    public static function canViewAccount(object $account): bool
    {
        return self::owns(self::accounts('view'), $account);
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
