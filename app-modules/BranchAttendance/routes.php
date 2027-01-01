<?php

use AppModules\BranchAttendance\Http\Controllers\BranchAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/settings')->group(function () {
    Route::get('branch-attendance', [BranchAttendanceController::class, 'index'])->name('branch-attendance.index');
    Route::get('branch-attendance/shifts', [BranchAttendanceController::class, 'shifts'])->name('branch-attendance.shifts');
    Route::post('branch-attendance/shifts', [BranchAttendanceController::class, 'saveShifts'])->name('branch-attendance.shifts.save');
    Route::get('branch-attendance/hr-access', [BranchAttendanceController::class, 'hrAccess'])->name('branch-attendance.hr');
    Route::post('branch-attendance/hr-access', [BranchAttendanceController::class, 'saveHrAccess'])->name('branch-attendance.hr.save');
    Route::get('branch-attendance/{branch}', [BranchAttendanceController::class, 'edit'])->whereNumber('branch')->name('branch-attendance.edit');
    Route::post('branch-attendance/{branch}', [BranchAttendanceController::class, 'update'])->whereNumber('branch')->name('branch-attendance.update');
});
