<?php

use AppModules\CrmDelivery\Http\Controllers\DeliveryController;
use AppModules\CrmDelivery\Http\Controllers\FeedbackPageController;
use AppModules\CrmDelivery\Http\Controllers\RegisterImportController;
use Illuminate\Support\Facades\Route;

// Sales -> Project Delivery
Route::middleware(['web', 'auth'])->prefix('account/crm/delivery')->name('crm.delivery.')->group(function () {
    Route::get('/', [DeliveryController::class, 'index'])->name('index');
    Route::get('export', [DeliveryController::class, 'export'])->name('export');
    Route::get('import', [RegisterImportController::class, 'show'])->name('import');
    Route::post('import/check', [RegisterImportController::class, 'check'])->name('import.check');
    Route::post('import', [RegisterImportController::class, 'store'])->name('import.store');
    Route::get('{project}', [DeliveryController::class, 'show'])->whereNumber('project')->name('show');
    Route::get('{project}/edit', [DeliveryController::class, 'edit'])->whereNumber('project')->name('edit');
    Route::post('{project}', [DeliveryController::class, 'update'])->whereNumber('project')->name('update');
    Route::post('{project}/status', [DeliveryController::class, 'move'])->whereNumber('project')->name('move');
    Route::post('{project}/submissions', [DeliveryController::class, 'submit'])->whereNumber('project')->name('submit');
    Route::post('{project}/submissions/{submission}', [DeliveryController::class, 'respond'])->whereNumber(['project', 'submission'])->name('respond');
    Route::delete('{project}/submissions/{submission}', [DeliveryController::class, 'removeSubmission'])->whereNumber(['project', 'submission'])->name('submission.destroy');
    Route::post('{project}/change-orders', [DeliveryController::class, 'saveCor'])->whereNumber('project')->name('cor.save');
    Route::post('{project}/change-orders/{cor}', [DeliveryController::class, 'moveCor'])->whereNumber(['project', 'cor'])->name('cor.move');
    Route::delete('{project}/change-orders/{cor}', [DeliveryController::class, 'removeCor'])->whereNumber(['project', 'cor'])->name('cor.destroy');
    Route::post('{project}/feedback', [DeliveryController::class, 'feedback'])->whereNumber('project')->name('feedback');
});

// The client's feedback page (no login)
Route::middleware(['web', 'throttle:30,1'])->prefix('project-feedback')->name('project-feedback.')->group(function () {
    Route::get('{token}', [FeedbackPageController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('show');
    Route::post('{token}', [FeedbackPageController::class, 'store'])->where('token', '[A-Za-z0-9]{48}')->name('store');
});
