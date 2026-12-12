<?php

use AppModules\Finance\Http\Controllers\IrnController;
use AppModules\Finance\Http\Controllers\RecurringInvoiceController;
use Illuminate\Support\Facades\Route;

// Finance -> Recurring Invoices (schedules made from an invoice) and the e-invoice (IRN) details on an invoice.
Route::middleware(['web', 'auth'])->prefix('account/finance')->name('finance.')->group(function () {
    Route::get('recurring-invoices', [RecurringInvoiceController::class, 'index'])->name('recurring.index');
    Route::get('recurring-invoices/create', [RecurringInvoiceController::class, 'create'])->name('recurring.create');
    Route::post('recurring-invoices', [RecurringInvoiceController::class, 'store'])->name('recurring.store');
    Route::get('recurring-invoices/{id}/edit', [RecurringInvoiceController::class, 'edit'])->whereNumber('id')->name('recurring.edit');
    Route::post('recurring-invoices/{id}', [RecurringInvoiceController::class, 'update'])->whereNumber('id')->name('recurring.update');
    Route::post('recurring-invoices/{id}/toggle', [RecurringInvoiceController::class, 'toggle'])->whereNumber('id')->name('recurring.toggle');
    Route::delete('recurring-invoices/{id}', [RecurringInvoiceController::class, 'destroy'])->whereNumber('id')->name('recurring.destroy');

    Route::get('invoices/{invoice}/irn', [IrnController::class, 'edit'])->whereNumber('invoice')->name('irn.edit');
    Route::post('invoices/{invoice}/irn', [IrnController::class, 'save'])->whereNumber('invoice')->name('irn.save');
    Route::delete('invoices/{invoice}/irn', [IrnController::class, 'clear'])->whereNumber('invoice')->name('irn.clear');
});
