<?php


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

ApiRoute::group(['namespace' => 'App\Http\Controllers'], function () {
    ApiRoute::get('purchased-module', ['as' => 'api.purchasedModule', 'uses' => 'HomeController@installedModule']);
});

// The old /api/v1/attendances endpoints are gone: they took any user id
// with no sign-in. Attendance from outside comes in through the mobile API
// below (signed in, own records only) or the biometric sync.

/*
| Employee mobile app: /api/mobile/v1/...  (docs: "mobile API resources/")
| Sign in with e-mail and password for a bearer token; everything else needs it
| and works on the signed-in employee only.
*/
Route::prefix('mobile/v1')->middleware('mobile.api')->namespace('App\Http\Controllers\Api\Mobile')->group(function () {
    Route::post('auth/login', 'AuthController@login');
    Route::post('auth/forgot-password', 'AuthController@forgotPassword');
    Route::post('auth/verify-reset-code', 'AuthController@verifyResetCode');
    Route::post('auth/reset-password', 'AuthController@resetPassword');

    Route::middleware(['auth:sanctum', 'mobile.employee'])->group(function () {
        Route::post('auth/logout', 'AuthController@logout');
        Route::post('auth/refresh', 'AuthController@refresh');
        Route::post('auth/change-password', 'AuthController@changePassword');
        Route::get('me', 'ProfileController@show');
        Route::post('me', 'ProfileController@update');   // POST: it can carry a photo

        Route::get('assets', 'AssetController@index');
        Route::get('assets/{asset}', 'AssetController@show')->whereNumber('asset');

        Route::get('payslips', 'PayslipController@index');
        Route::get('payslips/{payslip}', 'PayslipController@show')->whereNumber('payslip');
        Route::get('payslips/{payslip}/download', 'PayslipController@download')->whereNumber('payslip');

        Route::get('attendance', 'AttendanceController@index');
        Route::get('attendance/today', 'AttendanceController@today');
        Route::post('attendance/clock-in', 'AttendanceController@clockIn');
        Route::post('attendance/clock-out', 'AttendanceController@clockOut');
        Route::post('attendance/breaks/start', 'AttendanceController@startBreak');
        Route::post('attendance/breaks/end', 'AttendanceController@endBreak');
        Route::get('attendance/calendar', 'AttendanceController@calendar');
        Route::get('attendance/day/{date}', 'AttendanceController@day');

        Route::get('calendar', 'CalendarController@index');

        Route::get('leaves/types', 'LeaveController@types');
        Route::get('leaves', 'LeaveController@index');
        Route::post('leaves', 'LeaveController@store');
        Route::get('leaves/{leave}', 'LeaveController@show')->whereNumber('leave');

        // Phase 1 (2026-12-31): withdraw, attendance corrections, home screen, team leave, approvals
        Route::post('leaves/{leave}/withdraw', 'LeaveWithdrawController@withdraw')->whereNumber('leave');

        Route::get('attendance/corrections', 'AttendanceCorrectionController@index');
        Route::post('attendance/corrections', 'AttendanceCorrectionController@store');
        Route::get('attendance/corrections/{id}', 'AttendanceCorrectionController@show')->whereNumber('id');
        Route::post('attendance/corrections/{id}/withdraw', 'AttendanceCorrectionController@withdraw')->whereNumber('id');

        Route::get('dashboard', 'DashboardController@index');
        Route::get('approvals', 'ApprovalsController@index');

        Route::get('team/leaves', 'TeamLeaveController@index');
        Route::get('team/leaves/{leave}', 'TeamLeaveController@show')->whereNumber('leave');
        Route::post('team/leaves/{leave}/approve', 'TeamLeaveController@approve')->whereNumber('leave');
        Route::post('team/leaves/{leave}/reject', 'TeamLeaveController@reject')->whereNumber('leave');
        // Phase 2 (2026-12-31): my team, team attendance, correction approvals, my overtime, celebrations
        Route::get('team/members', 'TeamController@members');
        Route::get('team/members/{user}', 'TeamController@member')->whereNumber('user');
        Route::get('team/attendance/today', 'TeamController@today');
        Route::get('team/members/{user}/attendance', 'TeamMemberAttendanceController@memberIndex')->whereNumber('user');
        Route::get('team/members/{user}/attendance/calendar', 'TeamMemberAttendanceController@memberCalendar')->whereNumber('user');
        Route::get('team/members/{user}/attendance/day/{date}', 'TeamMemberAttendanceController@memberDay')->whereNumber('user');
        Route::get('team/attendance-corrections', 'TeamCorrectionController@index');
        Route::get('team/attendance-corrections/{id}', 'TeamCorrectionController@show')->whereNumber('id');
        Route::post('team/attendance-corrections/{id}/approve', 'TeamCorrectionController@approve')->whereNumber('id');
        Route::post('team/attendance-corrections/{id}/reject', 'TeamCorrectionController@reject')->whereNumber('id');
        Route::get('overtime', 'OvertimeController@index');
        Route::get('celebrations', 'CelebrationsController@index');
        // Phase 3 (2026-12-31): Form 16, push tokens, my interviews
        Route::get('form-16', 'FormSixteenController@index');
        Route::get('form-16/download', 'FormSixteenController@download');
        Route::get('devices', 'DeviceController@index');
        Route::post('devices', 'DeviceController@store');
        Route::delete('devices/{id}', 'DeviceController@destroy')->whereNumber('id');
        Route::get('interviews', 'InterviewController@index');
        Route::get('interviews/{id}', 'InterviewController@show')->whereNumber('id');
        Route::post('interviews/{id}/feedback', 'InterviewController@feedback')->whereNumber('id');
        Route::get('interviews/{id}/resume/download', 'InterviewController@resume')->whereNumber('id');

        // Resignation (2026-12-31): my own, and HR's decision
        Route::get('resignation', 'ResignationController@index');
        Route::post('resignation', 'ResignationController@store');
        Route::get('resignation/{id}', 'ResignationController@show')->whereNumber('id');
        Route::put('resignation/{id}', 'ResignationController@update')->whereNumber('id');
        Route::delete('resignation/{id}', 'ResignationController@destroy')->whereNumber('id');
        Route::post('resignation/{id}/reply', 'ResignationController@reply')->whereNumber('id');
        Route::get('hr/resignations', 'ResignationReviewController@index');
        Route::get('hr/resignations/notice-periods', 'ResignationReviewController@noticePeriods');
        Route::get('hr/resignations/{id}', 'ResignationReviewController@show')->whereNumber('id');
        Route::post('hr/resignations/{id}/approve', 'ResignationReviewController@approve')->whereNumber('id');
        Route::post('hr/resignations/{id}/reject', 'ResignationReviewController@reject')->whereNumber('id');
        Route::post('hr/resignations/{id}/reply', 'ResignationReviewController@reply')->whereNumber('id');

        // Phase 4 (2027-01-02): my tasks, my expense claims + team claim approvals, returned assets, HR probation requests
        Route::get('tasks', 'MyTaskController@index');
        Route::get('tasks/{id}', 'MyTaskController@show')->whereNumber('id');
        Route::post('tasks/{id}/progress', 'MyTaskController@progress')->whereNumber('id');
        Route::post('tasks/{id}/status', 'MyTaskController@status')->whereNumber('id');
        Route::get('claims', 'ExpenseClaimController@index');
        Route::get('claims/options', 'ExpenseClaimController@options');
        Route::post('claims', 'ExpenseClaimController@store');
        Route::get('claims/{id}', 'ExpenseClaimController@show')->whereNumber('id');
        Route::post('claims/{id}', 'ExpenseClaimController@update')->whereNumber('id');   // POST: it can carry a bill
        Route::delete('claims/{id}', 'ExpenseClaimController@destroy')->whereNumber('id');
        Route::get('claims/{id}/bill/download', 'ExpenseClaimController@bill')->whereNumber('id');
        Route::get('team/claims', 'TeamClaimController@index');
        Route::get('team/claims/{id}', 'TeamClaimController@show')->whereNumber('id');
        Route::get('team/claims/{id}/bill/download', 'TeamClaimController@bill')->whereNumber('id');
        Route::post('team/claims/{id}/approve', 'TeamClaimController@approve')->whereNumber('id');
        Route::post('team/claims/{id}/reject', 'TeamClaimController@reject')->whereNumber('id');
        Route::get('assets/returned', 'AssetHistoryController@returned');
        Route::get('hr/probation-requests', 'ProbationReviewController@index');
        Route::get('hr/probation-requests/{id}', 'ProbationReviewController@show')->whereNumber('id');
        Route::post('hr/probation-requests/{id}/approve', 'ProbationReviewController@approve')->whereNumber('id');
        Route::post('hr/probation-requests/{id}/reject', 'ProbationReviewController@reject')->whereNumber('id');
        Route::post('hr/probation-requests/{id}/message', 'ProbationReviewController@message')->whereNumber('id');
    });
});

/*
| Recruitment intake: the company website's "join us" form posts candidates
| here (by curl, with the key from Recruitment -> Settings in X-Api-Key).
*/
Route::prefix('recruit/v1')->middleware(['recruit.api', 'throttle:30,1'])->group(function () {
    Route::post('applications', [App\Http\Controllers\Api\Recruit\IntakeController::class, 'store']);
    Route::get('positions', [App\Http\Controllers\Api\Recruit\IntakeController::class, 'positions']);
});
