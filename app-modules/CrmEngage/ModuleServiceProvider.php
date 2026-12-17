<?php

namespace AppModules\CrmEngage;

use AppModules\Crm\Services\Subjects;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM engage (branch hrm_v2_crm_engage): the daily workspace on top of Leads and Accounts, and the SRS pieces that
 * were still missing from them.
 *   My Day (one list of what to act on today), one-click call / WhatsApp / email with templates and a 10-second
 *   call log, the qualify checklist, lead ageing, saved views, merging duplicate leads, lead automations, a daily
 *   digest in the bell, sales dashboards with quarterly targets, Company 360 with account health, lifecycle rules
 *   and parent groups, the vendor empanelment register, website-form tracking, and the field-sales mobile API.
 * Needs the CRM foundation and Leads (app-modules/Crm, app-modules/CrmLeads). Loaded by AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(Subjects::class) || !class_exists(\AppModules\CrmLeads\Services\Leads::class)) {
            return;   // the CRM foundation or Leads is not here
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmengage', __DIR__ . '/views');
        Subjects::register('empanelment', Services\EmpanelmentSubject::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\EngageAutomations::class, Console\DailyDigest::class, Console\DailyRates::class]);
        }

        // where the server's scheduler runs: automations hourly (lifecycle once a day), the digest from 9:00
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm:engage-automations')->hourly()->withoutOverlapping();
            $schedule->command('crm:daily-digest')->hourly()->withoutOverlapping();
            $schedule->command('crm:daily-rates')->dailyAt('02:30')->withoutOverlapping();   // only where it is turned on
        });

        foreach (array_unique([app()->getLocale(), 'eng', 'en']) as $locale) {
            // load the language files first: addLines alone marks the whole group as loaded and the files are then never read
            foreach (['modules', 'permissions'] as $group) {
                app('translator')->load('*', $group, $locale);
            }

            app('translator')->addLines([
                'permissions.view_crm_dashboards' => 'View Sales Dashboards',
                'permissions.manage_crm_targets' => 'Set Sales Targets',
            ], $locale);
        }
    }
}
