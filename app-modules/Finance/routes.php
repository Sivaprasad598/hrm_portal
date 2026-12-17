<?php

use AppModules\Finance\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

// Finance -> Invoices (the same route names as before the split, so menus and links keep working)
Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::post('invoices/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
    Route::get('invoices/settings', [InvoiceController::class, 'settingsForm'])->name('invoices.settings');
    Route::post('invoices/settings', [InvoiceController::class, 'saveSettings'])->name('invoices.settings.save');
    Route::get('invoices/client/{client}', [InvoiceController::class, 'client'])->whereNumber('client')->name('invoices.client');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->whereNumber('invoice')->name('invoices.edit');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->name('invoices.update');
    Route::get('invoices/{invoice}/sheet', [InvoiceController::class, 'sheet'])->whereNumber('invoice')->name('invoices.sheet');
    Route::get('invoices/{invoice}/download', [InvoiceController::class, 'download'])->whereNumber('invoice')->name('invoices.download');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->whereNumber('invoice')->name('invoices.destroy');

    // the GST e-invoice portal (2026-12-17)
    Route::get('finance/e-invoice-portal', [\AppModules\Finance\Http\Controllers\IrpController::class, 'settingsForm'])->name('finance.irp.settings');
    Route::post('finance/e-invoice-portal', [\AppModules\Finance\Http\Controllers\IrpController::class, 'saveSettings'])->name('finance.irp.settings.save');
    Route::post('finance/e-invoice-portal/test', [\AppModules\Finance\Http\Controllers\IrpController::class, 'test'])->middleware('throttle:6,1')->name('finance.irp.test');
    Route::post('invoices/{invoice}/irp', [\AppModules\Finance\Http\Controllers\IrpController::class, 'generate'])->whereNumber('invoice')->middleware('throttle:20,1')->name('finance.irp.generate');
    Route::post('invoices/{invoice}/irp/cancel', [\AppModules\Finance\Http\Controllers\IrpController::class, 'cancel'])->whereNumber('invoice')->middleware('throttle:20,1')->name('finance.irp.cancel');

    // billing companies of the group (2026-12-17)
    Route::get('finance/billing-companies/create', [\AppModules\Finance\Http\Controllers\BillingEntityController::class, 'create'])->name('finance.billing-entities.create');
    Route::post('finance/billing-companies', [\AppModules\Finance\Http\Controllers\BillingEntityController::class, 'store'])->name('finance.billing-entities.store');
    Route::get('finance/billing-companies/{id}/edit', [\AppModules\Finance\Http\Controllers\BillingEntityController::class, 'edit'])->whereNumber('id')->name('finance.billing-entities.edit');
    Route::put('finance/billing-companies/{id}', [\AppModules\Finance\Http\Controllers\BillingEntityController::class, 'update'])->whereNumber('id')->name('finance.billing-entities.update');
});
