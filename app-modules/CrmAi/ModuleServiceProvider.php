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
    }
}
