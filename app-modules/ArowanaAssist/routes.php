<?php

use AppModules\ArowanaAssist\Http\Controllers\AssistController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/arowana-assist')->name('arowana-assist.')->group(function () {
    Route::get('/', [AssistController::class, 'index'])->name('index');
    Route::get('chat/{chat}', [AssistController::class, 'chat'])->name('chat');
    Route::post('ask', [AssistController::class, 'ask'])->name('ask');
});
