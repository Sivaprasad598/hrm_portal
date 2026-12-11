<?php

use AppModules\CrmPurchaseOrders\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

// Sales -> Purchase Orders, and each project's delivery handoff
Route::middleware(['web', 'auth'])->prefix('account/crm/purchase-orders')->name('crm.pos.')->group(function () {
    Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
    Route::get('create', [PurchaseOrderController::class, 'create'])->name('create');
    Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
    Route::get('{po}', [PurchaseOrderController::class, 'show'])->whereNumber('po')->name('show');
    Route::get('{po}/edit', [PurchaseOrderController::class, 'edit'])->whereNumber('po')->name('edit');
    Route::put('{po}', [PurchaseOrderController::class, 'update'])->whereNumber('po')->name('update');
    Route::post('{po}/verify', [PurchaseOrderController::class, 'verify'])->whereNumber('po')->name('verify');
    Route::post('{po}/cancel', [PurchaseOrderController::class, 'cancel'])->whereNumber('po')->name('cancel');
    Route::post('{po}/close', [PurchaseOrderController::class, 'close'])->whereNumber('po')->name('close');
    Route::post('{po}/link', [PurchaseOrderController::class, 'link'])->whereNumber('po')->name('link');
    Route::get('handoff/{project}', [PurchaseOrderController::class, 'handoff'])->whereNumber('project')->name('handoff');
    Route::post('handoff/{project}/tick', [PurchaseOrderController::class, 'handoffTick'])->whereNumber('project')->name('handoff.tick');
    Route::post('handoff/{project}/submit', [PurchaseOrderController::class, 'handoffSubmit'])->whereNumber('project')->name('handoff.submit');
    Route::post('handoff/{project}/decide', [PurchaseOrderController::class, 'handoffDecide'])->whereNumber('project')->name('handoff.decide');
});
