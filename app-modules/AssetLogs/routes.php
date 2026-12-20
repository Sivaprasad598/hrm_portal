<?php

use AppModules\AssetLogs\Http\Controllers\AssetLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('asset-logs', [AssetLogController::class, 'index'])->name('asset-logs.index');
});
