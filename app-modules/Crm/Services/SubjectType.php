<?php

namespace AppModules\Crm\Services;

/** One kind of CRM record that activities / files / approvals can be attached to. */
interface SubjectType
{
    public function find(int $id): ?object;

    public function canView(object $record): bool;

    public function canEdit(object $record): bool;

    /** The account (client user id) the record belongs to, for the account's timeline. */
    public function clientId(object $record): ?int;

    /** How the record is named on screen ("ACC-0004 · Ironline Ltd"). */
    public function label(object $record): string;

    /** Where its panel / page is, to go back to after an action. */
    public function url(object $record): string;
}
