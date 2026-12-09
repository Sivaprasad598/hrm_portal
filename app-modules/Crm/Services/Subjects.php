<?php

namespace AppModules\Crm\Services;

/**
 * The CRM records activities, files, audits and approvals can hang on ("subject types"): account now;
 * lead, tender, opportunity, quote, po as their phases are added. Each type has a class that finds the
 * record and says who may see / change it, so the shared activity and file screens check access the
 * same way the record's own screen does.
 */
class Subjects
{
    /** @var array<string, class-string<SubjectType>> */
    protected static array $types = [];

    public static function register(string $type, string $class): void
    {
        self::$types[$type] = $class;
    }

    public static function type(string $type): ?SubjectType
    {
        return isset(self::$types[$type]) ? app(self::$types[$type]) : null;
    }

    public static function types(): array
    {
        return array_keys(self::$types);
    }

    /** The record, or a 404 / 403 for the current user. */
    public static function resolve(string $type, int $id, bool $forEdit): array
    {
        $handler = self::type($type);
        abort_if(!$handler, 404);
        $record = $handler->find($id);
        abort_if(!$record, 404);
        abort_403(!($forEdit ? $handler->canEdit($record) : $handler->canView($record)));

        return [$handler, $record];
    }
}
