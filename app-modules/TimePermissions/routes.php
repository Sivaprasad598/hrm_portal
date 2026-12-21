<?php

use AppModules\TimePermissions\Http\Controllers\Mobile\PermissionApprovalController;
use AppModules\TimePermissions\Http\Controllers\Mobile\PermissionController;
use AppModules\TimePermissions\Http\Controllers\MyPermissionsController;
use AppModules\TimePermissions\Http\Controllers\PermissionRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account')->group(function () {
    Route::get('my-permissions', [MyPermissionsController::class, 'index'])->name('my-permissions.index');
    Route::get('my-permissions/apply', [MyPermissionsController::class, 'create'])->name('my-permissions.create');
    Route::get('my-permissions/usage', [MyPermissionsController::class, 'usage'])->name('my-permissions.usage');
    Route::post('my-permissions', [MyPermissionsController::class, 'store'])->name('my-permissions.store');
    Route::post('my-permissions/{id}/withdraw', [MyPermissionsController::class, 'withdraw'])->whereNumber('id')->name('my-permissions.withdraw');

    Route::get('permission-requests', [PermissionRequestController::class, 'index'])->name('time-permissions.index');
    Route::get('permission-requests/add', [PermissionRequestController::class, 'create'])->name('time-permissions.create');
    Route::get('permission-requests/settings', [PermissionRequestController::class, 'settings'])->name('time-permissions.settings');
    Route::post('permission-requests/settings', [PermissionRequestController::class, 'saveSettings'])->name('time-permissions.settings.save');
    Route::get('permission-requests/{id}', [PermissionRequestController::class, 'show'])->whereNumber('id')->name('time-permissions.show');
    Route::post('permission-requests/{id}/decide', [PermissionRequestController::class, 'decide'])->whereNumber('id')->name('time-permissions.decide');
});

// The employee mobile app (docs: "mobile API resources/")
Route::prefix('api/mobile/v1')->middleware(['api', 'mobile.api', 'auth:sanctum', 'mobile.employee'])->group(function () {
    Route::get('permissions', [PermissionController::class, 'index']);
    Route::post('permissions', [PermissionController::class, 'store']);
    Route::get('permissions/{id}', [PermissionController::class, 'show'])->whereNumber('id');
    Route::post('permissions/{id}/withdraw', [PermissionController::class, 'withdraw'])->whereNumber('id');
    // for HR
    Route::get('permissions/approvals', [PermissionApprovalController::class, 'index']);
    Route::get('permissions/approvals/{id}', [PermissionApprovalController::class, 'show'])->whereNumber('id');
    Route::post('permissions/approvals/{id}/approve', [PermissionApprovalController::class, 'approve'])->whereNumber('id');
    Route::post('permissions/approvals/{id}/reject', [PermissionApprovalController::class, 'reject'])->whereNumber('id');
});
