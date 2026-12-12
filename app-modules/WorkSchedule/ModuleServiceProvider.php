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
        View::addLocation(__DIR__ . '/views');
    }
}
