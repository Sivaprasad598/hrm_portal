<?php

use AppModules\EmailLog\Http\Controllers\EmailLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('email-log', [EmailLogController::class, 'index'])->name('email-log.index');
    Route::get('email-log/compose', [EmailLogController::class, 'compose'])->name('email-log.compose');
    Route::post('email-log/send', [EmailLogController::class, 'send'])->name('email-log.send');
    Route::get('email-log/settings', [EmailLogController::class, 'settings'])->name('email-log.settings');
    Route::post('email-log/settings', [EmailLogController::class, 'saveSettings'])->name('email-log.settings.save');
    Route::get('email-log/{id}', [EmailLogController::class, 'show'])->whereNumber('id')->name('email-log.show');
    // an alert from the bell, opened by the person it was sent to
    Route::get('alerts/{id}', [\AppModules\EmailLog\Http\Controllers\AlertController::class, 'show'])->name('email-log.alert');
});
