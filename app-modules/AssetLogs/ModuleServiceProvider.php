<?php

namespace AppModules\AssetLogs;

use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\AssetType;
use AppModules\AssetLogs\Services\AssetLog;
use Illuminate\Support\ServiceProvider;

/**
 * Assets -> Asset Logs (2026-12-18): who added, changed, assigned and deleted which asset, kept in its own table
 * (asset_logs) so a deleted asset stays on record. It listens to the Assets models; the Assets screens are unchanged.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views', 'assetlogs');

        // an edit's old and new values are known when the asset is saved, the "edited" line comes just after it
        Asset::updated(fn ($asset) => rescue(fn () => AssetLog::remember($asset)));
        AssetHistory::created(fn ($history) => rescue(fn () => AssetLog::fromHistory($history)));
        Asset::deleted(fn ($asset) => rescue(fn () => AssetLog::deleted($asset)));

        foreach (['created', 'updated', 'deleted'] as $event) {
            AssetType::$event(fn ($type) => rescue(fn () => AssetLog::type($type, $event)));
        }
    }
}
