<?php

use AppModules\CrmTenders\Http\Controllers\TenderController;
use AppModules\CrmTenders\Http\Controllers\TenderImportController;
use Illuminate\Support\Facades\Route;

use AppModules\CrmTenders\Http\Controllers\BidWorkController;
use AppModules\CrmTenders\Http\Controllers\TenderToolsController;

// Sales -> Tenders
Route::middleware(['web', 'auth'])->prefix('account/crm/tenders')->name('crm.tenders.')->group(function () {
    Route::get('/', [TenderController::class, 'index'])->name('index');
    Route::get('board', [TenderToolsController::class, 'board'])->name('board');
    Route::get('calendar', [TenderToolsController::class, 'calendar'])->name('calendar');
    Route::get('securities', [TenderToolsController::class, 'securities'])->name('securities');
    Route::get('portals', [TenderToolsController::class, 'portals'])->name('portals');
    Route::post('portals', [TenderToolsController::class, 'portalSave'])->name('portals.store');
    Route::put('portals/{portal}', [TenderToolsController::class, 'portalSave'])->whereNumber('portal')->name('portals.update');
    Route::post('portals/{portal}/checked', [TenderToolsController::class, 'portalChecked'])->whereNumber('portal')->name('portals.checked');
    Route::delete('portals/{portal}', [TenderToolsController::class, 'portalDelete'])->whereNumber('portal')->name('portals.destroy');
    Route::get('library', [TenderToolsController::class, 'library'])->name('library');
    Route::get('library/create', [TenderToolsController::class, 'libraryForm'])->name('library.create');
    Route::get('library/{doc}/edit', [TenderToolsController::class, 'libraryForm'])->whereNumber('doc')->name('library.edit');
    Route::post('library', [TenderToolsController::class, 'librarySave'])->name('library.store');
    Route::post('library/{doc}', [TenderToolsController::class, 'librarySave'])->whereNumber('doc')->name('library.update');
    Route::get('library/{doc}/download', [TenderToolsController::class, 'libraryDownload'])->whereNumber('doc')->name('library.download');
    Route::delete('library/{doc}', [TenderToolsController::class, 'libraryDelete'])->whereNumber('doc')->name('library.destroy');

    // working records on a tender
    Route::post('{tender}/scorecard', [BidWorkController::class, 'scorecard'])->whereNumber('tender')->name('scorecard');
    Route::post('{tender}/securities', [BidWorkController::class, 'security'])->whereNumber('tender')->name('securities.save');
    Route::delete('{tender}/securities/{id}', [BidWorkController::class, 'deleteSecurity'])->whereNumber(['tender', 'id'])->name('securities.destroy');
    Route::post('{tender}/corrigenda', [BidWorkController::class, 'corrigendum'])->whereNumber('tender')->name('corrigenda.store');
    Route::post('{tender}/queries', [BidWorkController::class, 'query'])->whereNumber('tender')->name('queries.save');
    Route::post('{tender}/tasks', [BidWorkController::class, 'task'])->whereNumber('tender')->name('tasks.store');
    Route::post('{tender}/tasks/{task}/toggle', [BidWorkController::class, 'toggleTask'])->whereNumber(['tender', 'task'])->name('tasks.toggle');
    Route::delete('{tender}/tasks/{task}', [BidWorkController::class, 'deleteTask'])->whereNumber(['tender', 'task'])->name('tasks.destroy');
    Route::post('{tender}/bidders', [BidWorkController::class, 'bidder'])->whereNumber('tender')->name('bidders.save');
    Route::delete('{tender}/bidders/{id}', [BidWorkController::class, 'deleteBidder'])->whereNumber(['tender', 'id'])->name('bidders.destroy');
    Route::post('{tender}/documents', [BidWorkController::class, 'attach'])->whereNumber('tender')->name('documents.attach');
    Route::delete('{tender}/documents/{link}', [BidWorkController::class, 'detach'])->whereNumber(['tender', 'link'])->name('documents.detach');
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

// Tenders in the employee mobile app
Route::prefix('api/mobile/v1/crm/tenders')->middleware(['api', 'mobile.api', 'auth:sanctum', 'mobile.employee'])->group(function () {
    $c = \AppModules\CrmTenders\Http\Controllers\Api\TenderMobileController::class;
    Route::get('/', [$c, 'index']);
    Route::get('approvals', [$c, 'approvals']);
    Route::post('{tender}/decide', [$c, 'decide'])->whereNumber('tender');
});
