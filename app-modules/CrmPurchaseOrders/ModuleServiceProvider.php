<?php

namespace AppModules\CrmPurchaseOrders;

use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM phase 5: Purchase Orders, Finance verification, the Work project made from a PO and its delivery handoff
 * (Sales -> Purchase Orders). Needs the CRM foundation and Opportunities (app-modules/CrmOpportunities).
 * Spec: docs/crm/CRM_BUILD_SPEC.md 6.5 (ARO-CRM-SRS-001 5.5-5.7). Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class) || !class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class)) {
            return;   // the CRM foundation / Opportunities are not here
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmpurchaseorders', __DIR__ . '/views');
        Subjects::register('po', Services\PoSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\PoAlerts::class]);
        }

        // PO expiry, verification waiting, handoffs waiting: each morning (runs where the scheduler runs)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:po-alerts')->dailyAt('08:40')->withoutOverlapping();
        });

        // a CRM project stays "not started" until its delivery handoff is accepted (SRS 5.7); Work's code is not changed
        \App\Models\Project::updating(function ($project) {
            if (Schema::hasTable('crm_project_details')) {
                Services\Handoff::guard($project);
            }
        });

        Options::register('milestone_trigger', 'PO milestone triggers', 'When a payment milestone falls due.');
        Options::register('project_priority', 'Project priorities', 'Set on the project made from a PO.');

        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            // load the language files first: addLines alone marks the whole group as loaded and the files are then never read
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }

            app('translator')->addLines([
                'permissions.view_crm_purchase_orders' => 'View Purchase Orders',
                'permissions.add_crm_purchase_orders' => 'Add Purchase Orders',
                'permissions.edit_crm_purchase_orders' => 'Edit Purchase Orders',
            ], $locale);
        }
    }
}
