<?php

use AppModules\JoiningForms\Http\Controllers\JoiningFormController;
use AppModules\JoiningForms\Http\Controllers\JoiningFormPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/joining-forms')->name('joining-forms.')->group(function () {
    Route::get('/', [JoiningFormController::class, 'index'])->name('index');
    Route::get('create', [JoiningFormController::class, 'create'])->name('create');
    Route::post('/', [JoiningFormController::class, 'store'])->middleware('throttle:20,1,joining-send')->name('store');
    Route::get('{id}', [JoiningFormController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('{id}/files/{file}', [JoiningFormController::class, 'file'])->whereNumber(['id', 'file'])->name('file');
    Route::post('{id}/email', [JoiningFormController::class, 'email'])->middleware('throttle:20,1,joining-email')->whereNumber('id')->name('email');
    Route::post('{id}/resend', [JoiningFormController::class, 'resend'])->middleware('throttle:20,1,joining-resend')->whereNumber('id')->name('resend');
    Route::post('{id}/cancel', [JoiningFormController::class, 'cancel'])->whereNumber('id')->name('cancel');
    Route::post('{id}/send-back', [JoiningFormController::class, 'sendBack'])->whereNumber('id')->name('send-back');
    Route::post('{id}/reject', [JoiningFormController::class, 'reject'])->whereNumber('id')->name('reject');
    Route::post('{id}/delete', [JoiningFormController::class, 'destroy'])->whereNumber('id')->name('delete');
});

// Public, no login: the secret in the address is the key, so no CSRF token (a form left open for a long time still saves).
Route::middleware(['web'])->prefix('joining-form/{token}')->name('joining-form.')->where(['token' => '[A-Za-z0-9]{48}'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->group(function () {
        Route::get('/', [JoiningFormPageController::class, 'show'])->middleware('throttle:60,1,joining-form')->name('show');
        Route::post('/', [JoiningFormPageController::class, 'submit'])->middleware('throttle:15,1,joining-form-submit')->name('submit');
        Route::post('save', [JoiningFormPageController::class, 'save'])->middleware('throttle:60,1,joining-form-save')->name('save');
        Route::post('files', [JoiningFormPageController::class, 'upload'])->middleware('throttle:60,1,joining-form-files')->name('upload');
        Route::get('files/{file}', [JoiningFormPageController::class, 'file'])->middleware('throttle:60,1,joining-form-view')->whereNumber('file')->name('file');
        Route::post('files/{file}/remove', [JoiningFormPageController::class, 'remove'])->middleware('throttle:60,1,joining-form-files')->whereNumber('file')->name('remove');
        Route::get('ifsc/{code}', [JoiningFormPageController::class, 'ifsc'])->middleware('throttle:30,1,joining-form-ifsc')->where('code', '[A-Za-z0-9]{11}')->name('ifsc');
    });
