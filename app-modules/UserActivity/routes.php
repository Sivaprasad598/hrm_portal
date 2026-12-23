<?php

use AppModules\UserActivity\Http\Controllers\UserActivityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('user-activity', [UserActivityController::class, 'index'])->name('user-activity.index');
    Route::get('user-activity/settings', [UserActivityController::class, 'settings'])->name('user-activity.settings');
    Route::post('user-activity/settings', [UserActivityController::class, 'saveSettings'])->name('user-activity.settings.save');
    // the click tracker's batches (any signed-in person; only their own actions)
    Route::post('user-activity/beacon', [UserActivityController::class, 'beacon'])->name('user-activity.beacon');
});
