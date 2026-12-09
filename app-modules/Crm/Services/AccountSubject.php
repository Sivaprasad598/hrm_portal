<?php

namespace AppModules\Crm\Services;

/** The account (an existing client): subject id = the client's user id, as everywhere else in the portal. */
class AccountSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Accounts::find($id);
    }

    public function canView(object $record): bool
    {
        return CrmAccess::canViewAccount($record);
    }

    public function canEdit(object $record): bool
    {
        return CrmAccess::canEditAccount($record);
    }

    public function clientId(object $record): ?int
    {
        return (int) $record->user_id;
    }

    public function label(object $record): string
    {
        return Accounts::number($record) . ' · ' . ($record->company_name ?: $record->name);
    }

    public function url(object $record): string
    {
        return route('crm.accounts.show', $record->user_id);
    }
}
