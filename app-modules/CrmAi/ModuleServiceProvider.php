<?php

namespace AppModules\CrmAi;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * CRM AI helpers: fill lead / tender forms from text or files, tidy call notes, write WhatsApp / e-mail drafts, and
 * "Brief me" on leads, opportunities and accounts - on the company's AI connection (Settings -> AI Settings), each with a
 * plain fallback. Needs the CRM foundation, Leads and Engage. Table crm_ai_calls (use log). Added 2026-12-12.
 * Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!class_exists(\AppModules\Crm\Services\Subjects::class) || !class_exists(\AppModules\CrmLeads\Services\Leads::class)
            || !class_exists(\AppModules\CrmEngage\Services\Engage::class)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('crmai', __DIR__ . '/views');

        // the AI desk jobs (2026-12-13), where the server's scheduler runs; bell notices only, never e-mail
        if ($this->app->runningInConsole()) {
            $this->commands([Console\AiDeskCommand::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('crm-ai:desk nightly')->dailyAt('07:30')->withoutOverlapping();
            $schedule->command('crm-ai:desk mailbox')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('crm-ai:desk monthly')->monthlyOn(1, '08:00')->withoutOverlapping();
        });
    }
}
