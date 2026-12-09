<?php

use AppModules\CrmLeads\Http\Controllers\LeadController;
use AppModules\CrmLeads\Http\Controllers\LeadImportController;
use AppModules\CrmLeads\Http\Controllers\WebFormController;
use Illuminate\Support\Facades\Route;

// Sales -> Leads
Route::middleware(['web', 'auth'])->prefix('account/crm/leads')->name('crm.leads.')->group(function () {
    Route::get('/', [LeadController::class, 'index'])->name('index');
    Route::get('board', [LeadController::class, 'board'])->name('board');
    Route::get('web-form', [WebFormController::class, 'settings'])->name('webform');
    Route::post('web-form', [WebFormController::class, 'saveSettings'])->name('webform.save');
    Route::get('create', [LeadController::class, 'create'])->name('create');
    Route::post('/', [LeadController::class, 'store'])->name('store');
    Route::post('check', [LeadController::class, 'check'])->name('check');
    Route::get('export', [LeadController::class, 'export'])->name('export');
    Route::post('assign', [LeadController::class, 'assign'])->name('assign');

    Route::get('import', [LeadImportController::class, 'form'])->name('import');
    Route::get('import/template', [LeadImportController::class, 'template'])->name('import.template');
    Route::post('import/preview', [LeadImportController::class, 'preview'])->name('import.preview');
    Route::post('import/run', [LeadImportController::class, 'run'])->name('import.run');

    Route::get('{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('show');
    Route::get('{lead}/edit', [LeadController::class, 'edit'])->whereNumber('lead')->name('edit');
    Route::put('{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('update');
    Route::get('{lead}/move/{to}', [LeadController::class, 'moveForm'])->whereNumber('lead')->name('move.form');
    Route::post('{lead}/move', [LeadController::class, 'move'])->whereNumber('lead')->name('move');
    Route::post('{lead}/accept', [LeadController::class, 'accept'])->whereNumber('lead')->name('accept');
    Route::post('{lead}/reject', [LeadController::class, 'reject'])->whereNumber('lead')->name('reject');
    Route::get('{lead}/convert', [LeadController::class, 'convertForm'])->whereNumber('lead')->name('convert.form');
    Route::post('{lead}/convert', [LeadController::class, 'convert'])->whereNumber('lead')->name('convert');
    Route::delete('{lead}', [LeadController::class, 'destroy'])->whereNumber('lead')->name('destroy');
});

// The website enquiry form: public (no login), behind its secret key; no CSRF token (it is shown inside other sites);
// bots stopped by a hidden field and a signed time stamp; 5 submissions a minute per address.
Route::middleware(['web', 'throttle:20,1'])->get('enquiry/{key}', [\AppModules\CrmLeads\Http\Controllers\WebEnquiryController::class, 'show'])->where('key', '[A-Za-z0-9]{32}')->name('crm.enquiry.show');
Route::middleware(['web', 'throttle:5,1'])->post('enquiry/{key}', [\AppModules\CrmLeads\Http\Controllers\WebEnquiryController::class, 'submit'])->where('key', '[A-Za-z0-9]{32}')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('crm.enquiry.submit');
