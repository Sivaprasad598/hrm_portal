<?php

namespace AppModules\CrmLeads;

use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM phase 2: Leads (Sales -> Leads). Needs the CRM foundation (app-modules/Crm).
 * Spec: docs/crm/CRM_BUILD_SPEC.md 6.1. Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class)) {
            return;   // the CRM foundation is not here
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmleads', __DIR__ . '/views');
        Subjects::register('lead', Services\LeadSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\LeadReminders::class]);
        }

        // follow-up / hand-off reminders: hourly, each person at most once a day, from 9:00 (runs where the scheduler runs)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:lead-reminders')->hourly()->withoutOverlapping();
        });

        Options::register('salutation', 'Salutations', 'Mr., Ms., Dr. ... on leads and contacts.');
        Options::register('preferred_contact', 'Preferred contact methods', 'How a person likes to be reached.');
        Options::register('budget_status', 'Budget status', 'Confirmed / Estimated / Not decided (scores the lead).');
        Options::register('procurement_type', 'Procurement types', 'Direct contract, Tender, RFQ, Subcontract (scores the lead).');
        Options::register('expected_timeline', 'Expected timelines', 'When the client expects to start.');
        Options::register('lead_rating', 'Lead ratings', 'Hot / Warm / Cold, set by the owner.');
        Options::register('disqualify_reason', 'Disqualify reasons', 'Needed to disqualify a lead.');
        Options::register('nurture_reason', 'Nurture reasons', 'Needed to send a lead to nurture.');
    }
}
