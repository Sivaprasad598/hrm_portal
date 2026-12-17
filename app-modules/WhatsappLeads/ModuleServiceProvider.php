<?php

namespace AppModules\WhatsappLeads;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * WhatsApp Leads (asked for 2026-12-12): an employee sends a business card (a photo, a PDF, or a shared contact) to the
 * company's WhatsApp number, and it becomes a CRM lead with that employee as owner. The sender is matched to an
 * employee by their mobile number; other numbers are logged and left.
 *
 * WhatsApp Cloud API (Meta) webhook -> Services\CardLeads (store, match, read, lead). Cards are read by the
 * company's AI provider (Settings -> AI Settings) through Services\CardReader; a shared contact needs no AI.
 * Page: Sales -> WhatsApp Leads (messages, connection settings, "Try a sample").
 * Tables and menu: migration 2026_12_20_100001_whatsapp_leads. Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('whatsappleads', __DIR__ . '/views');

        // the automatic client messages (2026-12-16); does nothing until they are switched on
        if ($this->app->runningInConsole()) {
            $this->commands([Console\SendAutoMessages::class, Console\SendPortalMessages::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('whatsapp:auto-messages')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('whatsapp:portal-messages')->everyFiveMinutes()->withoutOverlapping(30);
        });
    }
}
