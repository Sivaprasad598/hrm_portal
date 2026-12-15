<?php

use AppModules\RecruitPlus\Http\Controllers\CareersController;
use AppModules\RecruitPlus\Http\Controllers\CareersSettingController;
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
