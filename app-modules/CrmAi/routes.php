<?php

use AppModules\CrmAi\Http\Controllers\CrmAiController;
use Illuminate\Support\Facades\Route;

// The CRM's AI helpers (fill forms, tidy notes, write messages, brief me) and their settings. Added 2026-12-12.
Route::middleware(['web', 'auth'])->prefix('account/crm/ai')->name('crm-ai.')->group(function () {
    Route::post('fill/{kind}', [CrmAiController::class, 'fill'])->where('kind', 'lead|tender')->middleware('throttle:30,1')->name('fill');
    Route::post('tidy/{type}/{id}', [CrmAiController::class, 'tidy'])->where('type', 'lead|account')->whereNumber('id')->middleware('throttle:30,1')->name('tidy');
    Route::post('apply/lead/{id}', [CrmAiController::class, 'apply'])->whereNumber('id')->name('apply');
    Route::post('draft/{type}/{id}', [CrmAiController::class, 'draft'])->where('type', 'lead|account')->whereNumber('id')->middleware('throttle:30,1')->name('draft');
    Route::get('brief/{type}/{id}', [CrmAiController::class, 'brief'])->where('type', 'lead|opportunity|account')->whereNumber('id')->name('brief');
    Route::get('settings', [CrmAiController::class, 'settings'])->name('settings');
    Route::post('settings', [CrmAiController::class, 'saveSettings'])->name('settings.save');
});
