<?php

use AppModules\CrmOpportunities\Http\Controllers\OpportunityController;
use AppModules\CrmOpportunities\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

// Sales -> Pipeline (opportunities)
Route::middleware(['web', 'auth'])->prefix('account/crm/opportunities')->name('crm.opportunities.')->group(function () {
    Route::get('/', [OpportunityController::class, 'index'])->name('index');
    Route::get('board', [OpportunityController::class, 'board'])->name('board');
    Route::get('create', [OpportunityController::class, 'create'])->name('create');
    Route::post('/', [OpportunityController::class, 'store'])->name('store');
    Route::post('make', [OpportunityController::class, 'make'])->name('make');
    Route::get('export', [OpportunityController::class, 'export'])->name('export');
    Route::get('{opportunity}', [OpportunityController::class, 'show'])->whereNumber('opportunity')->name('show');
    Route::get('{opportunity}/edit', [OpportunityController::class, 'edit'])->whereNumber('opportunity')->name('edit');
    Route::put('{opportunity}', [OpportunityController::class, 'update'])->whereNumber('opportunity')->name('update');
    Route::get('{opportunity}/move/{to}', [OpportunityController::class, 'moveForm'])->whereNumber('opportunity')->where('to', '[a-z_]+')->name('move.form');
    Route::post('{opportunity}/move', [OpportunityController::class, 'move'])->whereNumber('opportunity')->name('move');
    Route::post('{opportunity}/review', [OpportunityController::class, 'review'])->whereNumber('opportunity')->name('review');
    Route::post('{opportunity}/answers', [OpportunityController::class, 'answers'])->whereNumber('opportunity')->name('answers');
    Route::delete('{opportunity}', [OpportunityController::class, 'destroy'])->whereNumber('opportunity')->name('destroy');
});

// Sales -> Quotes
Route::middleware(['web', 'auth'])->prefix('account/crm/quotes')->name('crm.quotes.')->group(function () {
    Route::get('/', [QuoteController::class, 'index'])->name('index');
    Route::get('create', [QuoteController::class, 'create'])->name('create');
    Route::post('/', [QuoteController::class, 'store'])->name('store');
    Route::post('preview', [QuoteController::class, 'preview'])->name('preview');
    Route::get('{quote}', [QuoteController::class, 'show'])->whereNumber('quote')->name('show');
    Route::get('{quote}/edit', [QuoteController::class, 'edit'])->whereNumber('quote')->name('edit');
    Route::put('{quote}', [QuoteController::class, 'update'])->whereNumber('quote')->name('update');
    Route::post('{quote}/submit', [QuoteController::class, 'submit'])->whereNumber('quote')->name('submit');
    Route::post('{quote}/decide', [QuoteController::class, 'decide'])->whereNumber('quote')->name('decide');
    Route::post('{quote}/sent', [QuoteController::class, 'sent'])->whereNumber('quote')->name('sent');
    Route::post('{quote}/outcome', [QuoteController::class, 'outcome'])->whereNumber('quote')->name('outcome');
    Route::post('{quote}/revise', [QuoteController::class, 'revise'])->whereNumber('quote')->name('revise');
    Route::get('{quote}/pdf', [QuoteController::class, 'pdf'])->whereNumber('quote')->name('pdf');
    Route::delete('{quote}', [QuoteController::class, 'destroy'])->whereNumber('quote')->name('destroy');
});
