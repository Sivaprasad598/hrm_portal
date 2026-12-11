<?php

namespace AppModules\CrmOpportunities\Services;

use AppModules\Crm\Services\SubjectType;

/** An opportunity as a CRM record that activities, files, meetings and approvals hang on. Closed ones stay open for notes and files. */
class OpportunitySubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Opportunities::find($id);
    }

    public function canView(object $record): bool
    {
        return OppAccess::canView($record);
    }

    public function canEdit(object $record): bool
    {
        return OppAccess::canEdit($record) || OppAccess::isReviewer($record);
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return $record->number . ' · ' . $record->name;
    }

    public function url(object $record): string
    {
        return route('crm.opportunities.show', $record->id);
    }
}
