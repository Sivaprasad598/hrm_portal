<?php

namespace AppModules\BoardDashboard;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Board Dashboard (asked for 2026-12-11): the company's numbers for the CEO, the CFO and investors -
 * revenue from issued GST invoices, sales and the order book (CRM), projects, people and payroll - for a
 * period, against the previous period and the same period last year. An investor view hides names; the
 * page prints as a board pack.
 *
 * Read-only (Services\BoardFigures). Not shown: payments / collections, credit, debit and refund notes,
 * expenses and P&L - the portal does not have them yet.
 *
 * Who sees it: whoever holds Dashboard -> Board Dashboard in Settings -> Assign Menus.
 * Menu entry: migration 2026_12_14_100002_board_dashboard. Loaded by App\Providers\AppModulesServiceProvider.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addNamespace('boarddashboard', __DIR__ . '/views');
    }
}
