<?php

use AppModules\Crm\Http\Controllers\AccountController;
use AppModules\Crm\Http\Controllers\ActivityController;
use AppModules\Crm\Http\Controllers\FileController;
use AppModules\Crm\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// CRM (Sales) - phase 1: accounts, CRM settings, and the shared activities / files of every CRM record
Route::middleware(['web', 'auth'])->prefix('account/crm')->name('crm.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('accounts/{client}', [AccountController::class, 'show'])->whereNumber('client')->name('accounts.show');
    Route::put('accounts/{client}', [AccountController::class, 'update'])->whereNumber('client')->name('accounts.update');

    Route::post('activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::delete('activities/{activity}', [ActivityController::class, 'destroy'])->whereNumber('activity')->name('activities.destroy');

    Route::post('files', [FileController::class, 'store'])->name('files.store');
    Route::get('files/{file}/download', [FileController::class, 'download'])->whereNumber('file')->name('files.download');
    Route::delete('files/{file}', [FileController::class, 'destroy'])->whereNumber('file')->name('files.destroy');

    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings/general', [SettingsController::class, 'saveGeneral'])->name('settings.general');
    Route::post('settings/lists/{list}', [SettingsController::class, 'saveList'])->where('list', '[a-z_]+')->name('settings.list');
    Route::post('settings/lines', [SettingsController::class, 'saveLines'])->name('settings.lines');
    Route::post('settings/numbering', [SettingsController::class, 'saveNumbering'])->name('settings.numbering');
    Route::post('settings/approvals', [SettingsController::class, 'saveApprovals'])->name('settings.approvals');
});

// Meetings on CRM records (and Sales -> Meetings)
Route::middleware(['web', 'auth'])->prefix('account/crm/meetings')->name('crm.meetings.')->group(function () {
    Route::get('/', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'index'])->name('index');
    Route::post('/', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'store'])->name('store');
    Route::post('{meeting}/complete', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'complete'])->whereNumber('meeting')->name('complete');
    Route::post('{meeting}/cancel', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'cancel'])->whereNumber('meeting')->name('cancel');
});
