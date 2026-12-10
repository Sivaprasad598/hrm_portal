<?php

use AppModules\CrmTenders\Http\Controllers\TenderController;
use AppModules\CrmTenders\Http\Controllers\TenderImportController;
use Illuminate\Support\Facades\Route;

// Sales -> Tenders
Route::middleware(['web', 'auth'])->prefix('account/crm/tenders')->name('crm.tenders.')->group(function () {
    Route::get('/', [TenderController::class, 'index'])->name('index');
    Route::get('create', [TenderController::class, 'create'])->name('create');
    Route::post('/', [TenderController::class, 'store'])->name('store');
    Route::get('export', [TenderController::class, 'export'])->name('export');

    Route::get('import', [TenderImportController::class, 'form'])->name('import');
    Route::get('import/template', [TenderImportController::class, 'template'])->name('import.template');
    Route::post('import/preview', [TenderImportController::class, 'preview'])->name('import.preview');
    Route::post('import/run', [TenderImportController::class, 'run'])->name('import.run');

    Route::get('{tender}', [TenderController::class, 'show'])->whereNumber('tender')->name('show');
    Route::get('{tender}/edit', [TenderController::class, 'edit'])->whereNumber('tender')->name('edit');
    Route::put('{tender}', [TenderController::class, 'update'])->whereNumber('tender')->name('update');
    Route::get('{tender}/move/{to}', [TenderController::class, 'moveForm'])->whereNumber('tender')->where('to', '[a-z_]+')->name('move.form');
    Route::post('{tender}/move', [TenderController::class, 'move'])->whereNumber('tender')->name('move');
    Route::post('{tender}/decide', [TenderController::class, 'decide'])->whereNumber('tender')->name('decide');
    Route::delete('{tender}', [TenderController::class, 'destroy'])->whereNumber('tender')->name('destroy');
});
