<?php

use AppModules\CrmAi\Http\Controllers\CrmAiController;
use AppModules\CrmAi\Http\Controllers\DeskController;
use Illuminate\Support\Facades\Route;

// The CRM's AI helpers (fill forms, tidy notes, write messages, brief me) and their settings. Added 2026-12-12.
Route::middleware(['web', 'auth'])->prefix('account/crm/ai')->name('crm-ai.')->group(function () {
    Route::post('fill/{kind}', [CrmAiController::class, 'fill'])->where('kind', 'lead|tender|opportunity|po|empanelment|corrigendum')->middleware('throttle:30,1')->name('fill');
    Route::post('tidy/{type}/{id}', [CrmAiController::class, 'tidy'])->where('type', 'lead|account')->whereNumber('id')->middleware('throttle:30,1')->name('tidy');
    Route::post('apply/lead/{id}', [CrmAiController::class, 'apply'])->whereNumber('id')->name('apply');
    Route::post('draft/{type}/{id}', [CrmAiController::class, 'draft'])->where('type', 'lead|account')->whereNumber('id')->middleware('throttle:30,1')->name('draft');
    Route::get('brief/{type}/{id}', [CrmAiController::class, 'brief'])->where('type', 'lead|opportunity|account')->whereNumber('id')->name('brief');
    Route::get('settings', [CrmAiController::class, 'settings'])->name('settings');
    Route::post('settings', [CrmAiController::class, 'saveSettings'])->name('settings.save');

    // phases 2 and 3 (2026-12-13): the AI desk, quote helper, bid help, Assist actions
    Route::get('desk', [DeskController::class, 'desk'])->name('desk');
    Route::post('desk/run', [DeskController::class, 'runNow'])->middleware('throttle:5,1')->name('desk.run');
    Route::post('steps/{id}/accept', [DeskController::class, 'accept'])->whereNumber('id')->name('steps.accept');
    Route::post('steps/{id}/dismiss', [DeskController::class, 'dismiss'])->whereNumber('id')->name('steps.dismiss');
    Route::get('inbox/{id}', [DeskController::class, 'mail'])->whereNumber('id')->name('inbox.show');
    Route::post('inbox/{id}/lead', [DeskController::class, 'makeLead'])->whereNumber('id')->name('inbox.lead');
    Route::post('inbox/{id}/ignore', [DeskController::class, 'ignore'])->whereNumber('id')->name('inbox.ignore');
    Route::post('inbox/{id}/restore', [DeskController::class, 'restore'])->whereNumber('id')->name('inbox.restore');
    Route::post('inbox/fetch', [DeskController::class, 'fetch'])->middleware('throttle:6,1')->name('inbox.fetch');
    Route::post('mail-log/run', [CrmAiController::class, 'runMailLog'])->middleware('throttle:6,1')->name('mail-log.run');
    Route::post('inbox/test', [DeskController::class, 'testMail'])->middleware('throttle:6,1')->name('inbox.test');
    Route::post('review', [DeskController::class, 'review'])->middleware('throttle:10,1')->name('review');
    Route::get('quote/{opportunity}/rates', [DeskController::class, 'rates'])->whereNumber('opportunity')->name('quote.rates');
    Route::post('quote/{opportunity}/write', [DeskController::class, 'quoteWrite'])->whereNumber('opportunity')->middleware('throttle:30,1')->name('quote.write');
    Route::post('bid/{tender}', [DeskController::class, 'bid'])->whereNumber('tender')->middleware('throttle:20,1')->name('bid');
    Route::post('actions/{id}/confirm', [DeskController::class, 'confirm'])->whereNumber('id')->name('actions.confirm');
    Route::post('actions/{id}/cancel', [DeskController::class, 'cancel'])->whereNumber('id')->name('actions.cancel');

    // phase 4 (2026-12-14): suggested pre-bid queries; the fill box also reads opportunities, POs, vendor registrations, corrigenda
    Route::post('queries/{tender}', [DeskController::class, 'queries'])->whereNumber('tender')->middleware('throttle:20,1')->name('queries');

    // phase 5 (2026-12-17): tender document reader
    Route::post('tender/{tender}/read', [\AppModules\CrmAi\Http\Controllers\PhaseFiveController::class, 'readTender'])->whereNumber('tender')->middleware('throttle:10,1')->name('tender.read');
    Route::post('tender/{tender}/tasks', [\AppModules\CrmAi\Http\Controllers\PhaseFiveController::class, 'tenderTasks'])->whereNumber('tender')->name('tender.tasks');
});
