<?php

use AppModules\BoardDashboard\Http\Controllers\BoardDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/board-dashboard')->name('board-dashboard.')->group(function () {
    Route::get('/', [BoardDashboardController::class, 'index'])->name('index');
});
