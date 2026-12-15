<?php

use AppModules\Finance\Http\Controllers\ItemController;
use Illuminate\Support\Facades\Route;

// Saved items / services, a PO's lines for an invoice, and reading a bill for an expense - added 2026-12-15
Route::middleware(['web', 'auth'])->prefix('account/finance')->name('finance.')->group(function () {
    Route::get('items', [ItemController::class, 'index'])->name('items.index');
    Route::get('items/choices', [ItemController::class, 'choices'])->name('items.choices');
    Route::post('items', [ItemController::class, 'save'])->name('items.save');
    Route::post('items/{id}/toggle', [ItemController::class, 'toggle'])->whereNumber('id')->name('items.toggle');
    Route::delete('items/{id}', [ItemController::class, 'destroy'])->whereNumber('id')->name('items.destroy');
    Route::get('invoice-po/{po}', [ItemController::class, 'po'])->whereNumber('po')->name('invoice-po');
    Route::post('expenses/read-bill', [ItemController::class, 'readBill'])->middleware('throttle:20,1')->name('expenses.read-bill');
});
