<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\SubjectType;

/** A tender as a CRM record that activities, files, meetings and approvals hang on. Closed tenders stay editable for notes and files. */
class TenderSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Tenders::find($id);
    }

    public function canView(object $record): bool
    {
        return TenderAccess::canView($record);
    }

    public function canEdit(object $record): bool
    {
        return TenderAccess::canEdit($record);
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return $record->number . ' · ' . $record->title;
    }

    public function url(object $record): string
    {
        return route('crm.tenders.show', $record->id);
    }
}
