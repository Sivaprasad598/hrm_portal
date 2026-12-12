<?php

namespace AppModules\CrmTenders;

use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM phase 3: Tenders (Sales -> Tenders). Needs the CRM foundation (app-modules/Crm).
 * Spec: docs/crm/CRM_BUILD_SPEC.md 6.2 (ARO-CRM-SRS-001 3.9). Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class)) {
            return;   // the CRM foundation is not here
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmtenders', __DIR__ . '/views');
        Subjects::register('tender', Services\TenderSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\TenderAlerts::class]);
        }

        // deadline alerts hourly (each tender at most once a day per person; runs where the scheduler runs)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:tender-alerts')->hourly()->withoutOverlapping();
        });

        Options::register('tender_document', 'Tender documents', 'The checklist of documents a tender bid needs.');
        Options::register('tender_loss_reason', 'Tender loss reasons', 'Needed when a tender is Not Awarded.');
        Options::register('tender_cancel_reason', 'Tender cancel reasons', 'Needed when a tender is cancelled (No-Go included).');

        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            // load the language files first: addLines alone marks the whole group as loaded and the files are then never read
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }

            app('translator')->addLines([
                'permissions.view_crm_tenders' => 'View Tenders',
                'permissions.add_crm_tenders' => 'Add Tenders',
                'permissions.edit_crm_tenders' => 'Edit Tenders (status, Go/No-Go request)',
            ], $locale);
        }
    }
}
