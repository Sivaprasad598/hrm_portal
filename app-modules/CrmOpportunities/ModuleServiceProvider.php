<?php

namespace AppModules\CrmOpportunities;

use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM phase 4: Opportunities, technical review and Quotes (Sales -> Pipeline, Sales -> Quotes). Needs the CRM foundation
 * (app-modules/Crm) and Leads (app-modules/CrmLeads). Spec: docs/crm/CRM_BUILD_SPEC.md 6.3 / 6.4 (ARO-CRM-SRS-001 5.1-5.4).
 * Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class) || !class_exists(\AppModules\CrmLeads\Services\Questionnaire::class)) {
            return;   // the CRM foundation / Leads are not here
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmopportunities', __DIR__ . '/views');
        Subjects::register('opportunity', Services\OpportunitySubject::class);
        Subjects::register('quote', Services\QuoteSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\OpportunityAlerts::class]);
        }

        // stale deals, quote validity and expiry, waiting reviews / approvals: each morning (runs where the scheduler runs)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:opportunity-alerts')->dailyAt('08:30')->withoutOverlapping();
        });

        Options::register('opportunity_type', 'Opportunity types', 'New business, repeat, expansion, change order, tender.');
        Options::register('opportunity_loss_reason', 'Opportunity loss reasons', 'Needed when an opportunity is Closed Lost.');
        Options::register('delivery_terms', 'Quote delivery terms', 'Offered on the quote builder.');

        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            // load the language files first: addLines alone marks the whole group as loaded and the files are then never read
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }

            app('translator')->addLines([
                'permissions.view_crm_opportunities' => 'View Opportunities & Quotes',
                'permissions.add_crm_opportunities' => 'Add Opportunities',
                'permissions.edit_crm_opportunities' => 'Edit Opportunities & Quotes',
                'permissions.view_crm_margins' => 'See quote cost & margin',
            ], $locale);
        }
    }
}
