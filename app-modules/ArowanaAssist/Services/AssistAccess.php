<?php

namespace AppModules\ArowanaAssist\Services;

/**
 * Who may use Arowana Assist: the people whose roles hold Dashboard -> Arowana Assist
 * (Settings -> Assign Menus). The Super Admin holds every entry.
 */
class AssistAccess
{
    public const ROUTE = 'arowana-assist.index';

    private static array $cache = [];

    public static function allowed(): bool
    {
        $user = user();

        if (!$user) {
            return false;
        }

        return self::$cache[$user->id] ??= (function () use ($user) {
            try {
                return $user->hasMenuAccess(self::ROUTE);
            } catch (\Throwable $e) {
                report($e);

                return false;
            }
        })();
    }
}
