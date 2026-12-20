<?php

namespace App\Services\Access;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules still being built (Settings -> Assign Menus -> Modules, sidebar_menus.coming_soon).
 *
 * A marked module keeps its menu (tagged "Soon"), but its pages answer with a Coming soon page
 * for everybody except the Super Admin, who goes on seeing the real pages to build them.
 *
 * One menu can also be marked for one role only (Menu Access -> Give Access, role_menus.coming_soon):
 * the same tag and page, for the people of that role. As with the menus themselves, a person's own
 * roles decide and Employee counts only when it is their only role; a menu one of their roles has
 * open stays open.
 *
 * Which pages belong to a module is read from its menu entries (the module's own entry and
 * everything under it):
 *  - the entry's route itself, e.g. invoices.index;
 *  - and the rest of that route's family, e.g. invoices.create / invoices.show, as long as no
 *    module that is open uses the same family (My Space links into employees.show, so marking
 *    My Space must not close the employee pages HR works in).
 * An entry that opens a shared page with a tab or a person ("employees.show|{me}?tab=kpi") is
 * left alone for the same reason.
 */
class ComingSoon
{

    private const CACHE = 'coming_soon_rules_';

    /** Entries marked and opened with their module: those in another menu (My Space, Reports), and Finance's and Work's
     *  own pages, which can also be marked one by one (Finance open for Invoices and Expenses, Work for the task pages). */
    private const WITH = [
        'sales' => ['crm-my-day', 'lead-report-index'],
        'finance' => ['my-expense-claims', 'finance-report-index', 'income-expense-report-index', 'expense-report-index',
            'proposals-index', 'estimates-index', 'invoices-index', 'finance-recurring-invoices', 'payments-index', 'creditnotes-index',
            'finance-refunds', 'expenses-index', 'bankaccounts-index', 'products-index', 'orders-index'],
        'work' => ['project-dashboard', 'contracts-index', 'projects-index', 'work-schedule', 'resource-planner', 'tasks-index', 'taskboards',
            'timelogs-index', 'weekly-timesheets', 'employee-kpis'],
    ];

    /** Lookups of a module that forms of another one use (Contracts: the client's details; Tasks and the timer: a project's
     *  members, labels and open tasks): never closed. */
    private const SHARED = ['clients.client_details', 'clients.ajax_details', 'projects.members', 'projects.labels', 'projects.pendingTasks'];

    /** @var array<int, array>|null per company, for this request */
    private static array $rules = [];

    /** @var array<int, array<int, int>> per person, for this request */
    private static array $marks = [];

    /** The menus marked Coming soon for the signed-in person through their roles. @return array<int, int> */
    public static function roleMarks(): array
    {
        $roles = user() ? (array) user_roles() : [];

        if (!$roles || in_array('admin', $roles, true)) {
            return [];
        }

        return self::$marks[user()->id] ??= (function () use ($roles) {
            if (!\App\Support\SchemaCache::hasColumn('role_menus', 'coming_soon')) {
                return [];
            }

            $own = array_diff($roles, ['employee']);

            return DB::table('role_menus as rm')->join('role_user as ru', 'ru.role_id', '=', 'rm.role_id')->join('roles as r', 'r.id', '=', 'rm.role_id')
                ->where('ru.user_id', user()->id)
                ->when($own, fn ($q) => $q->where('r.name', '<>', 'employee'))
                ->whereIn('rm.menu_id', fn ($q) => $q->select('menu_id')->from('role_menus')->where('coming_soon', 1))
                ->groupBy('rm.menu_id')->havingRaw('min(rm.coming_soon) = 1')
                ->pluck('rm.menu_id')->map(fn ($id) => (int) $id)->all();
        })();
    }

    /** Whether this menu carries the Soon tag for the signed-in person. */
    public static function tagged(\App\Models\SidebarMenu $menu): bool
    {
        return $menu->coming_soon || in_array((int) $menu->id, self::roleMarks(), true);
    }

    /** The module a route belongs to when that module is marked Coming soon, else null. */
    public static function moduleFor(?string $routeName): ?string
    {
        if (!$routeName || !user() || in_array($routeName, self::SHARED, true)) {
            return null;
        }

        $rules = self::rules();

        if (isset($rules['routes'][$routeName])) {
            return $rules['routes'][$routeName];
        }

        foreach ($rules['families'] as $family => $module) {
            if (str_starts_with($routeName, $family)) {
                return $module;
            }
        }

        return null;
    }

    /** Whether the signed-in person sees this route as Coming soon (the Super Admin never does). */
    public static function blocks(?string $routeName): ?string
    {
        $module = self::moduleFor($routeName);

        if ($module === null || in_array('admin', user_roles(), true)) {
            return null;
        }

        return $module;
    }

    /** The module's entries in other menus follow it. Call forget() after. */
    public static function markWith(string $slug, bool $soon, ?int $companyId = null): void
    {
        DB::table('sidebar_menus')->whereIn('slug', self::WITH[$slug] ?? [])->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->update(['coming_soon' => $soon, 'updated_at' => now()]);
    }

    /** The modules (top-level menus) and whether each is marked, for the settings page. */
    public static function modules(): \Illuminate\Support\Collection
    {
        return \App\Models\SidebarMenu::forCompany(company()?->id)
            ->whereNull('parent_id')
            ->where('is_active', 1)
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    public static function forget(): void
    {
        self::$rules = [];
        self::$marks = [];

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            cache()->forget(self::CACHE . $companyId);
        }
    }

    /** ['routes' => [route => module], 'families' => ['invoices.' => module]] for this company. */
    private static function rules(): array
    {
        $companyId = (int) company()?->id;

        // marked for their role: worked out for this person (few have any, so not cached)
        if ($marks = self::roleMarks()) {
            return self::$rules['u' . user()->id] ??= self::build($companyId, $marks);
        }

        return self::$rules[$companyId] ??= cache()->remember(self::CACHE . $companyId, now()->addDay(), fn () => self::build($companyId));
    }

    /** @param array<int, int> $marks menus marked on top of the ones marked for everyone */
    private static function build(int $companyId, array $marks = []): array
    {
        $none = ['routes' => [], 'families' => []];

        if (!Schema::hasColumn('sidebar_menus', 'coming_soon')) {
            return $none;
        }

        $menus = \App\Models\SidebarMenu::forCompany($companyId ?: null)->where('is_active', 1)
            ->get(['id', 'parent_id', 'name', 'route', 'coming_soon'])->keyBy('id');

        foreach ($marks as $id) {
            $menus->get($id)?->setAttribute('coming_soon', true);
        }

        if (!$menus->contains('coming_soon', true)) {
            return $none;
        }

        // the highest marked entry an entry sits in (itself, its group or its module); else null
        $markedModule = function ($menu) use ($menus) {
            $marked = null;
            $m = $menu;

            for ($guard = 0; $m && $guard < 10; $guard++) {
                $marked = $m->coming_soon ? $m->name : $marked;
                if (!$m->parent_id || !$menus->has($m->parent_id)) {
                    break;
                }
                $m = $menus->get($m->parent_id);
            }

            return $marked;
        };

        $split = function (?string $route): array {
            $route = trim((string) $route);
            $base = strtok($route, '|?') ?: '';

            return [$base, $base !== $route];
        };
        $family = fn (string $base) => str_contains($base, '.') ? substr($base, 0, strrpos($base, '.') + 1) : null;

        $openRoutes = [];
        $openFamilies = [];

        foreach ($menus as $menu) {
            [$base] = $split($menu->route);

            if ($base !== '' && $markedModule($menu) === null) {
                $openRoutes[$base] = true;
                if ($f = $family($base)) {
                    $openFamilies[$f] = true;
                }
            }
        }

        $rules = $none;

        foreach ($menus as $menu) {
            [$base, $shared] = $split($menu->route);
            $module = $base !== '' ? $markedModule($menu) : null;

            if ($module === null || $shared || isset($openRoutes[$base])) {
                continue;
            }

            $rules['routes'][$base] = $module;

            if (($f = $family($base)) && !isset($openFamilies[$f])) {
                $rules['families'][$f] = $module;
            }
        }

        return $rules;
    }

}
