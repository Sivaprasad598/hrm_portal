<?php

namespace AppModules\Finance;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Finance -> Invoices, for India (GST): a list, a form with the invoice drawn beside it, PDFs.
 * Restored from branch hrm_v1_module_finance in a smaller form: invoices only (no payments,
 * orders, estimates, subscriptions or online gateways). Same tables and route names as before.
 * Loaded by App\Providers\AppModulesServiceProvider when this folder is present.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addLocation(__DIR__ . '/views');

        // Expenses (company bills, employee claims, recurring) - added 2026-12-11
        $this->loadRoutesFrom(__DIR__ . '/routes-expenses.php');
        // Payments received, credit / debit notes, refunds - added 2026-12-11
        $this->loadRoutesFrom(__DIR__ . '/routes-receivables.php');
        // Recurring invoices, e-invoice (IRN) details - added 2026-12-12
        $this->loadRoutesFrom(__DIR__ . '/routes-recurring.php');
        // Saved items, PO lines on invoices, reading bills - added 2026-12-15
        $this->loadRoutesFrom(__DIR__ . '/routes-items.php');
        if ($this->app->runningInConsole()) {
            $this->commands([Console\RecurringExpenses::class, Console\RecurringInvoices::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('finance:recurring-expenses')->dailyAt('06:30')->withoutOverlapping();
            $schedule->command('finance:recurring-invoices')->dailyAt('06:40')->withoutOverlapping();
        });
    }
}
