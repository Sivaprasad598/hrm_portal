<?php

use AppModules\WhatsappLeads\Http\Controllers\WebhookController;
use AppModules\WhatsappLeads\Http\Controllers\WhatsappController;
use Illuminate\Support\Facades\Route;

// Sales -> WhatsApp Leads (Sales Managers)
Route::middleware(['web', 'auth'])->prefix('account/whatsapp-leads')->name('whatsapp-leads.')->group(function () {
    Route::get('/', [WhatsappController::class, 'index'])->name('index');
    Route::get('settings', [WhatsappController::class, 'settings'])->name('settings');
    Route::post('settings', [WhatsappController::class, 'saveSettings'])->name('settings.save');
    Route::post('check', [WhatsappController::class, 'check'])->name('check');
    Route::post('test-message', [WhatsappController::class, 'testMessage'])->name('test-message');
    Route::get('sample', [WhatsappController::class, 'sample'])->name('sample');
    Route::post('sample', [WhatsappController::class, 'runSample'])->name('sample.run');
    Route::post('samples/remove', [WhatsappController::class, 'removeSamples'])->name('samples.remove');
    Route::get('messages/{id}', [WhatsappController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('messages/{id}/retry', [WhatsappController::class, 'retry'])->whereNumber('id')->name('retry');
    Route::get('messages/{id}/download-card', [WhatsappController::class, 'file'])->whereNumber('id')->name('file');
});

// The address Meta calls (WhatsApp Cloud API webhook): no login, no session, no CSRF; behind its secret key,
// and each POST must carry the app secret's signature.
Route::middleware(['throttle:300,1'])->prefix('whatsapp/webhook')->group(function () {
    Route::get('{key}', [WebhookController::class, 'verify'])->where('key', '[A-Za-z0-9]{32}')->name('whatsapp-leads.webhook');
    Route::post('{key}', [WebhookController::class, 'receive'])->where('key', '[A-Za-z0-9]{32}')->name('whatsapp-leads.webhook.receive');
});
