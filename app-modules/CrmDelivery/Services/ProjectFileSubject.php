<?php

namespace AppModules\CrmDelivery\Services;

/** The project's files: its team only when the data security level is Confidential / Restricted. */
class ProjectFileSubject extends ProjectSubject
{
    public function canView(object $record): bool
    {
        return parent::canView($record) && DeliveryAccess::canSeeFiles((int) $record->id);
    }

    public function canEdit(object $record): bool
    {
        return DeliveryAccess::canEdit($record) && DeliveryAccess::canSeeFiles((int) $record->id);
    }
}
