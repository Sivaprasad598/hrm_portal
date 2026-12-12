<?php

namespace AppModules\ArowanaAssist;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Arowana Assist: a chat assistant for the leadership. Ask about sales (leads, tenders,
 * opportunities, quotes, POs, targets) and the company (people, attendance, leave, payroll,
 * hiring, projects, assets, invoices) in plain English or Telugu; Claude answers from read-only
 * figures (Services\Tools) and never touches the database itself.
 *
 * Who sees it: whoever holds Dashboard -> Arowana Assist in Settings -> Assign Menus.
 * The key: Settings -> AI Settings (the Anthropic key), and AI features switched on there.
 * Tables, menu entry: migration 2026_12_14_100001_arowana_assist.
 * Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('arowanaassist', __DIR__ . '/views');
    }
}
