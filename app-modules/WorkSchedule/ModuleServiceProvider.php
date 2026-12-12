<?php

namespace AppModules\WorkSchedule;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Work -> Schedule & Map: project tracker phases 3 (forecast, deadline + grace, blockers, baselines, Gantt) and
 * 4 (progress map from GeoJSON / KML / Shapefile). Reads the tracker of App\Services\Tracker; its own tables
 * tracker_baselines, tracker_map_layers, tracker_map_links. Added 2026-12-12.
 * Loaded by App\Providers\AppModulesServiceProvider when this folder is present.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        View::addLocation(__DIR__ . '/views');   // also the bell: notifications/all/work_alert

        if ($this->app->runningInConsole()) {
            $this->commands([Console\WorkAlertsCommand::class]);
        }

        // alerts (late projects, overdue work, leave clashes, overbooked people, blockers) to the bell each morning,
        // where the scheduler runs; never e-mail (added 2026-12-12)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('work-schedule:alerts')->dailyAt('08:45')->withoutOverlapping();
        });
    }
}
