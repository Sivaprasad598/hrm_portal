<?php

namespace App\Services\Access;

use App\Models\SidebarMenu;

/**
 * My Team for HR (asked for 2026-12-20): HR has no team of its own, but every leave and shift change
 * request reaches it, so it gets Team Leaves, Team Permissions and Team Shift Requests - not Team Attendance. It opens
 * nothing new (HR already sees everybody's requests) and does not touch who approves what.
 */
class HrTeam
{

    /** The My Team pages HR gets. They are in its other menus too: opened here with team=1, so only My Team lights up. */
    private const PAGES = ['leaves.index', 'time-permissions.index', 'shift-requests.index'];

    /** Whether the signed-in person gets this My Team page as HR. */
    public static function gives(object $menu): bool
    {
        return in_array(strtok((string) $menu->route, '?'), self::PAGES, true) && user() !== null && in_array('hr', (array) user_roles(), true);
    }

    /** The entry as HR gets it (see PAGES). */
    public static function entry(SidebarMenu $menu): SidebarMenu
    {
        if ($menu->role_rule === 'has_team' && !str_contains((string) $menu->route, '?') && self::gives($menu)) {
            $menu->setAttribute('route', $menu->route . '?team=1');
        }

        return $menu;
    }

    /** Whether the page in view was opened from HR's My Team. */
    public static function viewing(): bool
    {
        return request()->boolean('team') && user() !== null && in_array('hr', (array) user_roles(), true);
    }

    /** ['team' => 1] to carry on in the page's own links, else []. */
    public static function carry(): array
    {
        return self::viewing() ? ['team' => 1] : [];
    }

}
