<?php

use AppModules\Finance\Http\Controllers\NoteController;
use AppModules\Finance\Http\Controllers\PaymentController;
use AppModules\Finance\Http\Controllers\RefundController;
use Illuminate\Support\Facades\Route;

// Finance -> Payments, Credit / Debit Notes, Refunds (money on issued invoices). Own route names (finance.*): the old
// Worksuite names (payments.*, creditnotes.*) would switch on project tabs whose code is not in this module.
Route::middleware(['web', 'auth'])->prefix('account/finance')->name('finance.')->group(function () {
    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create');
    Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::get('payments/{id}', [PaymentController::class, 'show'])->whereNumber('id')->name('payments.show');
    Route::get('payments/{id}/receipt', [PaymentController::class, 'receipt'])->whereNumber('id')->name('payments.receipt');
    Route::post('payments/{id}/cancel', [PaymentController::class, 'cancel'])->whereNumber('id')->name('payments.cancel');

    Route::get('notes', [NoteController::class, 'index'])->name('notes.index');
    Route::get('notes/create', [NoteController::class, 'create'])->name('notes.create');
    Route::post('notes', [NoteController::class, 'store'])->name('notes.store');
    Route::get('notes/{id}', [NoteController::class, 'show'])->whereNumber('id')->name('notes.show');
    Route::get('notes/{id}/sheet', [NoteController::class, 'sheet'])->whereNumber('id')->name('notes.sheet');
    Route::get('notes/{id}/download', [NoteController::class, 'download'])->whereNumber('id')->name('notes.download');
    Route::post('notes/{id}/cancel', [NoteController::class, 'cancel'])->whereNumber('id')->name('notes.cancel');

    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/create', [RefundController::class, 'create'])->name('refunds.create');
    Route::post('refunds', [RefundController::class, 'store'])->name('refunds.store');
    Route::get('refunds/{id}', [RefundController::class, 'show'])->whereNumber('id')->name('refunds.show');
    Route::get('refunds/{id}/download', [RefundController::class, 'download'])->whereNumber('id')->name('refunds.download');
    Route::post('refunds/{id}/cancel', [RefundController::class, 'cancel'])->whereNumber('id')->name('refunds.cancel');
});
