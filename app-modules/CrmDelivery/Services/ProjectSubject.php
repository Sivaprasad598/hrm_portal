<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\SubjectType;

/** A project as a CRM record that activities and history hang on. */
class ProjectSubject implements SubjectType
{
    public function find(int $id): ?object
    {
        return Delivery::find($id);
    }

    public function canView(object $record): bool
    {
        return DeliveryAccess::canView($record);
    }

    public function canEdit(object $record): bool
    {
        return DeliveryAccess::mayWork($record) || DeliveryAccess::view() !== 'none' && DeliveryAccess::canView($record);
    }

    public function clientId(object $record): ?int
    {
        return $record->client_id ? (int) $record->client_id : null;
    }

    public function label(object $record): string
    {
        return ($record->project_short_code ?: '#' . $record->id) . ' · ' . $record->project_name;
    }

    public function url(object $record): string
    {
        return route('crm.delivery.show', $record->id);
    }
}
