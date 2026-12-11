<?php

namespace AppModules\CrmOpportunities\Services;

use AppModules\Crm\Services\SubjectType;

/** A quote version as a CRM record (its approvals, history and files). Access follows its opportunity. */
class QuoteSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Quotes::find($id);
    }

    public function canView(object $record): bool
    {
        $o = Quotes::opportunity($record);

        return $o && OppAccess::canView($o);
    }

    public function canEdit(object $record): bool
    {
        $o = Quotes::opportunity($record);

        return $o && OppAccess::canEdit($o);
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return $record->number . ' · ' . $record->opp_name;
    }

    public function url(object $record): string
    {
        return route('crm.quotes.show', $record->id);
    }
}
