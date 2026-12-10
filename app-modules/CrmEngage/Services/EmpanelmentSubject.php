<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\SubjectType;

/**
 * A vendor empanelment as a CRM record that files and activities hang on. Access follows the account
 * (view / edit CRM accounts); the BD owner of the registration may also edit it when they can edit their own accounts.
 */
class EmpanelmentSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Empanelments::find($id);
    }

    public function canView(object $record): bool
    {
        return CrmAccess::canViewAccount($record) || ((int) $record->bd_owner_id === (int) user()->id && CrmAccess::accounts('view') !== 'none');
    }

    public function canEdit(object $record): bool
    {
        return CrmAccess::canEditAccount($record) || ((int) $record->bd_owner_id === (int) user()->id && CrmAccess::accounts('edit') !== 'none');
    }

    public function clientId(object $record): ?int
    {
        return (int) $record->client_id ?: null;
    }

    public function label(object $record): string
    {
        return 'Empanelment · ' . ($record->company_name ?? '');
    }

    public function url(object $record): string
    {
        return route('crm.empanelment.show', $record->id);
    }
}
