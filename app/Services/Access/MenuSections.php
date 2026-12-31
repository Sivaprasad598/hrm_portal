<?php

namespace App\Services\Access;


/**
 * The sidebar in sections under a heading (asked for 2026-12-11): Main, HRM, CRM, Projects, Finance,
 * Workspace, Admin. Each top-level menu entry belongs to one section by its slug; the sections come in
 * this order and, inside a section, the entries keep their own order (Settings -> Assign Menus).
 * An entry not listed here (a new module) goes under Workspace, so nothing ever drops out of the sidebar.
 */
class MenuSections
{
    /** key => heading, in sidebar order. */
    public const SECTIONS = [
        'main' => 'Main',
        'hrm' => 'HRM',
        'crm' => 'CRM',
        'projects' => 'Projects',
        'finance' => 'Finance',
        'workspace' => 'Workspace',
        'admin' => 'Admin',
    ];

    /** key => Bootstrap icon shown in the heading (each heading has its own colour too: sections/menu.blade.php). */
    public const ICONS = [
        'main' => 'bi-grid-1x2',
        'hrm' => 'bi-people',
        'crm' => 'bi-graph-up-arrow',
        'projects' => 'bi-kanban',
        'finance' => 'bi-currency-rupee',
        'workspace' => 'bi-chat-square-text',
        'admin' => 'bi-shield-lock',
    ];

    /** Top-level menu slug => section. */
    public const SLUGS = [
        'dashboard' => 'main', 'my-space' => 'main', 'my-team' => 'main', 'my-calendar-index' => 'main',
        'hr' => 'hrm', 'recruitment' => 'hrm', 'leave-management' => 'hrm', 'payroll' => 'hrm', 'assets' => 'hrm', 'biometric' => 'hrm',
        'leads' => 'crm', 'sales' => 'crm', 'clients-index' => 'crm',
        'work' => 'projects',
        'finance' => 'finance',
        'tickets-index' => 'workspace', 'events-index' => 'workspace', 'messages-index' => 'workspace', 'notices-index' => 'workspace',
        'client-notes-index' => 'workspace', 'knowledgebase-index' => 'workspace',
        'reports' => 'admin', 'user-activity' => 'admin', 'email-log' => 'admin', 'settings' => 'admin',
    ];

    private const FALLBACK = 'workspace';

    /**
     * The person's top-level menus grouped: [['key' => 'hrm', 'title' => 'HRM', 'menus' => [...]], ...],
     * only sections with something in them.
     */
    public static function group(iterable $menus): array
    {
        $buckets = array_fill_keys(array_keys(self::SECTIONS), []);

        foreach ($menus as $menu) {
            $buckets[self::SLUGS[$menu->slug ?? ''] ?? self::FALLBACK][] = $menu;
        }

        $out = [];

        foreach ($buckets as $key => $items) {
            if ($items) {
                $out[] = ['key' => $key, 'title' => self::SECTIONS[$key], 'menus' => $items];
            }
        }

        return $out;
    }
}
