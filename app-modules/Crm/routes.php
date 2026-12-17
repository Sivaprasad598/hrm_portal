<?php

use AppModules\Crm\Http\Controllers\AccountController;
use AppModules\Crm\Http\Controllers\ActivityController;
use AppModules\Crm\Http\Controllers\FileController;
use AppModules\Crm\Http\Controllers\PeopleController;
use AppModules\Crm\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// CRM (Sales) - phase 1: accounts, CRM settings, and the shared activities / files of every CRM record
Route::middleware(['web', 'auth'])->prefix('account/crm')->name('crm.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('accounts/export', [AccountController::class, 'export'])->name('accounts.export');
    Route::get('accounts/{client}', [AccountController::class, 'show'])->whereNumber('client')->name('accounts.show');
    Route::put('accounts/{client}', [AccountController::class, 'update'])->whereNumber('client')->name('accounts.update');

    // the people at the accounts
    Route::get('contacts', [PeopleController::class, 'index'])->name('people.index');
    Route::get('contacts/export', [PeopleController::class, 'export'])->name('people.export');
    Route::get('contacts/create', [PeopleController::class, 'create'])->name('people.create');
    Route::post('contacts', [PeopleController::class, 'store'])->name('people.store');
    Route::get('contacts/{contact}', [PeopleController::class, 'edit'])->whereNumber('contact')->name('people.edit');
    Route::post('contacts/{contact}', [PeopleController::class, 'update'])->whereNumber('contact')->name('people.update');
    Route::get('contacts/{contact}/replace', [PeopleController::class, 'replaceForm'])->whereNumber('contact')->name('people.replace');
    Route::post('contacts/{contact}/replace', [PeopleController::class, 'replace'])->whereNumber('contact')->name('people.replace.save');

    Route::get('activities', [\AppModules\Crm\Http\Controllers\ActivityLogController::class, 'index'])->name('activities.index');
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
    Route::post('{meeting}/move', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'move'])->whereNumber('meeting')->name('move');
    Route::post('{meeting}/cancel', [\AppModules\Crm\Http\Controllers\MeetingController::class, 'cancel'])->whereNumber('meeting')->name('cancel');
});
