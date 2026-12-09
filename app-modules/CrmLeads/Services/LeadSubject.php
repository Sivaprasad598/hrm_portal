<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\SubjectType;

/** A lead as a CRM record that activities, files and approvals hang on. A converted lead is read-only. */
class LeadSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Leads::find($id);
    }

    public function canView(object $record): bool
    {
        return LeadAccess::canView($record);
    }

    public function canEdit(object $record): bool
    {
        return LeadAccess::canEdit($record) && $record->status !== 'converted';
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return $record->number . ' · ' . $record->company_name;
    }

    public function url(object $record): string
    {
        return route('crm.leads.show', $record->id);
    }
}
