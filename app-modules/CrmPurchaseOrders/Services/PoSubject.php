<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\SubjectType;

/** A purchase order as a CRM record that files (the PO / award document), activities and history hang on. */
class PoSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return PurchaseOrders::find($id);
    }

    public function canView(object $record): bool
    {
        return PoAccess::canView($record);
    }

    public function canEdit(object $record): bool
    {
        return PoAccess::canEdit($record) || PurchaseOrders::canVerify();
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return $record->number . ' · ' . $record->client_po_number;
    }

    public function url(object $record): string
    {
        return route('crm.pos.show', $record->id);
    }
}
