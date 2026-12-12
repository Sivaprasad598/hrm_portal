<?php

use AppModules\Language\Http\Controllers\LanguageSwitchController;
use Illuminate\Support\Facades\Route;

// the top-bar language switch: saves the signed-in user's own language
Route::middleware(['web', 'auth'])->prefix('account/language')->name('language.')->group(function () {
    Route::post('switch', [LanguageSwitchController::class, 'switch'])->name('switch');
});
