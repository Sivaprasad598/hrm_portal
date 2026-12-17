<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sales and Work menus in the order the work flows (2026-12-17), and My Day under My Space (first).
 * By slug, for every company; a menu that is not there is left alone. Running it again changes nothing.
 */
return new class extends Migration {
    private const SALES = ['crm-dashboard', 'crm-leads-index', 'whatsapp-leads', 'crm-tenders-index', 'crm-accounts-index', 'crm-contacts', 'crm-empanelment',
        'crm-pipeline', 'crm-quotes', 'crm-purchase-orders', 'crm-delivery', 'crm-meetings-index', 'crm-activities', 'crm-ai-desk', 'crm-settings-index'];

    private const WORK = ['project-dashboard', 'contracts-index', 'projects-index', 'work-schedule', 'resource-planner', 'tasks-index', 'taskboards', 'timelogs-index',
        'weekly-timesheets', 'employee-kpis'];

    public function up(): void
    {
        foreach (DB::table('sidebar_menus')->distinct()->pluck('company_id') as $cid) {
            $parent = fn ($name) => DB::table('sidebar_menus')->where('company_id', $cid)->whereNull('parent_id')->where('name', $name)->value('id');
            $space = $parent('My Space');
            if ($space) {
                DB::table('sidebar_menus')->where('company_id', $cid)->where('slug', 'crm-my-day')->update(['parent_id' => $space, 'sort_order' => -1, 'updated_at' => now()]);
            }
            foreach (['Sales' => self::SALES, 'Work' => self::WORK] as $name => $order) {
                if ($id = $parent($name)) {
                    foreach ($order as $i => $slug) {
                        DB::table('sidebar_menus')->where('company_id', $cid)->where('parent_id', $id)->where('slug', $slug)->update(['sort_order' => ($i + 1) * 5, 'updated_at' => now()]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('sidebar_menus')->distinct()->pluck('company_id') as $cid) {
            $sales = DB::table('sidebar_menus')->where('company_id', $cid)->whereNull('parent_id')->where('name', 'Sales')->value('id');
            if ($sales) {
                DB::table('sidebar_menus')->where('company_id', $cid)->where('slug', 'crm-my-day')->update(['parent_id' => $sales, 'sort_order' => 5]);
            }
        }
    }
};
