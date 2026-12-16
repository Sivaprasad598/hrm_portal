<?php

use AppModules\RecruitPlus\Http\Controllers\CareersController;
use AppModules\RecruitPlus\Http\Controllers\CareersSettingController;
use AppModules\RecruitPlus\Http\Controllers\FormLinkController;
use AppModules\RecruitPlus\Http\Controllers\FormLinkPageController;
use AppModules\RecruitPlus\Http\Controllers\ImportController;
use AppModules\RecruitPlus\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/recruitment')->group(function () {
    Route::get('reports', [ReportController::class, 'index'])->name('recruitment.reports');
    Route::get('reports/excel-download', [ReportController::class, 'excel'])->name('recruitment.reports.excel');

    Route::get('import', [ImportController::class, 'form'])->name('recruitment.import');
    Route::get('import/template-download', [ImportController::class, 'template'])->name('recruitment.import.template');
    Route::post('import/start', [ImportController::class, 'start'])->name('recruitment.import.start');
    Route::post('import/resume', [ImportController::class, 'resume'])->name('recruitment.import.resume');
    Route::post('import/preview', [ImportController::class, 'preview'])->name('recruitment.import.preview');
    Route::post('import/run', [ImportController::class, 'run'])->name('recruitment.import.run');

    // Form links: a personal link to the details form, emailed to a candidate
    Route::get('form-links', [FormLinkController::class, 'index'])->name('recruitment.form-links');
    Route::get('form-links/create', [FormLinkController::class, 'create'])->name('recruitment.form-links.create');
    Route::post('form-links', [FormLinkController::class, 'store'])->middleware('throttle:10,1,form-links-send')->name('recruitment.form-links.store');
    Route::post('form-links/{id}/resend', [FormLinkController::class, 'resend'])->middleware('throttle:20,1,form-links-resend')->whereNumber('id')->name('recruitment.form-links.resend');
    Route::post('form-links/{id}/cancel', [FormLinkController::class, 'cancel'])->whereNumber('id')->name('recruitment.form-links.cancel');
    Route::post('form-links/mailbox', [FormLinkController::class, 'saveMailbox'])->name('recruitment.form-links.mailbox');
    Route::post('form-links/mailbox/test', [FormLinkController::class, 'testMailbox'])->middleware('throttle:5,1,form-links-test')->name('recruitment.form-links.mailbox-test');

    Route::post('careers-page', [CareersSettingController::class, 'save'])->name('recruitment.careers-page.save');
});

// Public, no login: the careers pages. 404 until switched on in Recruitment Settings.
// (the last part of each throttle keeps its count apart: without it, pages looked at would use up the applications)
Route::middleware(['web'])->prefix('careers')->name('careers.')->group(function () {
    Route::get('/', [CareersController::class, 'index'])->middleware('throttle:120,1,careers')->name('index');
    Route::get('feed.xml', [CareersController::class, 'feed'])->middleware('throttle:60,1,careers-feed')->name('feed');
    Route::get('{code}', [CareersController::class, 'show'])->middleware('throttle:120,1,careers')->where('code', '[A-Za-z0-9._-]{1,60}')->name('show');
    Route::post('{code}', [CareersController::class, 'apply'])->middleware('throttle:10,1,careers-apply')->where('code', '[A-Za-z0-9._-]{1,60}')->name('apply');
});

// Public, no login: the form behind a form link. The secret in the address is the key, so no CSRF token: a form left
// open for a long time still goes through.
Route::middleware(['web'])->prefix('application-form')->name('form-link.')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('{token}', [FormLinkPageController::class, 'show'])->middleware('throttle:60,1,form-link')->name('show');
    Route::post('{token}', [FormLinkPageController::class, 'submit'])->middleware('throttle:10,1,form-link-send')
        ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('submit');
});
