<?php

use AppModules\CrmOpportunities\Http\Controllers\OpportunityController;
use AppModules\CrmOpportunities\Http\Controllers\QuoteController;
use AppModules\CrmOpportunities\Http\Controllers\QuotePageController;
use AppModules\CrmOpportunities\Http\Controllers\QuoteSendController;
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
    Route::get('new', [QuoteSendController::class, 'choose'])->name('new');
    Route::get('{quote}/send', [QuoteSendController::class, 'show'])->whereNumber('quote')->name('send');
    Route::post('{quote}/send', [QuoteSendController::class, 'send'])->whereNumber('quote')->middleware('throttle:20,1,quote-send')->name('send.go');
    Route::post('{quote}/send/renew', [QuoteSendController::class, 'renew'])->whereNumber('quote')->name('send.renew');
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

// Public, no login: the client's page of a quote. The secret in the address is the key, so no CSRF token.
Route::middleware(['web'])->prefix('quotation')->name('quote-link.')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('{token}', [QuotePageController::class, 'show'])->middleware('throttle:60,1,quote-link')->name('show');
    Route::get('{token}/pdf', [QuotePageController::class, 'pdf'])->middleware('throttle:20,1,quote-pdf')->name('pdf');
    Route::post('{token}', [QuotePageController::class, 'answer'])->middleware('throttle:10,1,quote-answer')
        ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('answer');
});
