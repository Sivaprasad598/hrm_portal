<?php

use AppModules\Shifts\Http\Controllers\Mobile;
use AppModules\Shifts\Http\Controllers\MyShiftsController;
use AppModules\Shifts\Http\Controllers\ShiftRequestController;
use AppModules\Shifts\Http\Controllers\ShiftSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('my-shifts/request', [MyShiftsController::class, 'create'])->name('my-shifts.create');
    Route::post('my-shifts/request', [MyShiftsController::class, 'store'])->name('my-shifts.store');
    Route::post('my-shifts/request/{id}/withdraw', [MyShiftsController::class, 'withdraw'])->whereNumber('id')->name('my-shifts.withdraw');

    Route::get('shift-requests', [ShiftRequestController::class, 'index'])->name('shift-requests.index');
    Route::get('shift-requests/changes', [ShiftRequestController::class, 'changes'])->name('shift-requests.changes');
    Route::get('shift-requests/{id}', [ShiftRequestController::class, 'show'])->whereNumber('id')->name('shift-requests.show');
    Route::post('shift-requests/{id}/decide', [ShiftRequestController::class, 'decide'])->whereNumber('id')->name('shift-requests.decide');

    Route::post('shift-settings', [ShiftSettingController::class, 'save'])->name('shift-settings.save');
});

// The employee mobile app (docs: "mobile API resources/"): the same door as routes/api.php
Route::prefix('api/mobile/v1')->middleware(['api', 'mobile.api', 'auth:sanctum', 'mobile.employee'])->group(function () {
    Route::get('shifts', [Mobile\ShiftController::class, 'index']);
    Route::get('shifts/month', [Mobile\ShiftController::class, 'month']);
    Route::get('shifts/requests', [Mobile\ShiftController::class, 'requests']);
    Route::post('shifts/requests', [Mobile\ShiftController::class, 'store']);
    Route::get('shifts/requests/{id}', [Mobile\ShiftController::class, 'show'])->whereNumber('id');
    Route::post('shifts/requests/{id}/withdraw', [Mobile\ShiftController::class, 'withdraw'])->whereNumber('id');
    // for managers, division heads and HR
    Route::get('shifts/approvals', [Mobile\ShiftApprovalController::class, 'index']);
    Route::get('shifts/approvals/{id}', [Mobile\ShiftApprovalController::class, 'show'])->whereNumber('id');
    Route::post('shifts/approvals/{id}/approve', [Mobile\ShiftApprovalController::class, 'approve'])->whereNumber('id');
    Route::post('shifts/approvals/{id}/reject', [Mobile\ShiftApprovalController::class, 'reject'])->whereNumber('id');
    Route::get('notifications', [Mobile\NotificationController::class, 'index']);
    Route::post('notifications/read', [Mobile\NotificationController::class, 'read']);
});
