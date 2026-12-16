<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TaskBlockerController;
use App\Http\Controllers\TaskMeetingController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\AwardController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\ClientLookupController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SubTaskController;
use App\Http\Controllers\TimelogController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeExitController;
use App\Http\Controllers\ResignationController;
use App\Http\Controllers\ResignationManagementController;
use App\Http\Controllers\PassportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TaskFileController;
use App\Http\Controllers\TaskNoteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeaveFileController;
use App\Http\Controllers\QuickbookController;
use App\Http\Controllers\TaskBoardController;
use App\Http\Controllers\TaskLabelController;
use App\Http\Controllers\ProjectLabelController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\DiscussionController;
use App\Http\Controllers\StickyNoteController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\EmployeeDocController;
use App\Http\Controllers\EmployeeDocumentExpiryController;
use App\Http\Controllers\LeavesQuotaController;
use App\Http\Controllers\ProjectFileController;
use App\Http\Controllers\ProjectNoteController;
use App\Http\Controllers\SubTaskFileController;
use App\Http\Controllers\TaskCommentController;
use App\Http\Controllers\AppreciationController;
use App\Http\Controllers\ContractFileController;
use App\Http\Controllers\ContractTypeController;
use App\Http\Controllers\EmployeeVisaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TaskCalendarController;
use App\Http\Controllers\TaskCategoryController;
use App\Http\Controllers\ContractRenewController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectRatingController;
use App\Http\Controllers\UserPermissionController;
use App\Http\Controllers\DiscussionFilesController;
use App\Http\Controllers\DiscussionReplyController;
use App\Http\Controllers\ProjectCalendarController;
use App\Http\Controllers\ProjectCategoryController;
use App\Http\Controllers\ProjectTemplateController;
use App\Http\Controllers\TimelogCalendarController;
use App\Http\Controllers\RecurringTaskController;
use App\Http\Controllers\ContractTemplateController;
use App\Http\Controllers\EmergencyContactController;
use App\Http\Controllers\ProjectMilestoneController;
use App\Http\Controllers\ContractDiscussionController;
use App\Http\Controllers\DiscussionCategoryController;
use App\Http\Controllers\ProjectTemplateTaskController;
use App\Http\Controllers\ProjectTimelogBreakController;
use App\Http\Controllers\EmployeeShiftScheduleController;
use App\Http\Controllers\ProjectTemplateMemberController;
use App\Http\Controllers\ProjectTemplateSubTaskController;
use App\Http\Controllers\EmployeeShiftChangeRequestController;
use App\Http\Controllers\GanttLinkController;
use App\Http\Controllers\InvoicePaymentDetailController;
use App\Http\Controllers\MyCalendarController;
use App\Http\Controllers\ProjectSubCategoryController;
use App\Http\Controllers\ProjectTemplateMilestoneController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\TimelogWeeklyApprovalController;
use App\Http\Controllers\WeeklyTimesheetController;
use App\Http\Controllers\Auth\LogoutController;

// Clock-in / out pictures: a signed, expiring link (ClockInCapture::url), so it
// opens in the web pages and the mobile app alike without /storage on the server
Route::get('attendance-photo', [\App\Http\Controllers\AttendancePhotoController::class, 'show'])
    ->middleware('signed:relative')->name('attendance.photo');

// A candidate's answer to an offer, from the link in the offer email (App\Services\Recruit\OfferReply):
// no login, a signed and expiring link
Route::get('offer-reply/{offer}', [\App\Http\Controllers\OfferReplyController::class, 'show'])
    ->middleware(['signed:relative', 'throttle:30,1'])->name('offer-reply.show');
Route::post('offer-reply/{offer}', [\App\Http\Controllers\OfferReplyController::class, 'answer'])
    ->middleware(['signed:relative', 'throttle:10,1'])->name('offer-reply.answer');

Route::group(['middleware' => 'auth', 'prefix' => 'account'], function () {
    // Its own name: "logout" is Fortify's /logout, which every sign-out button uses,
    // and two routes with one name stop the route cache from being built.
    Route::post('logout', LogoutController::class)->name('account.logout');
    Route::post('image/upload', [ImageController::class, 'store'])->name('image.store');


    Route::get('account-unverified', [DashboardController::class, 'accountUnverified'])->name('account_unverified');
    Route::get('checklist', [DashboardController::class, 'checklist'])->name('checklist');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('dashboard/universal-bundle-alert-dismiss', [DashboardController::class, 'dismissUniversalBundleAlert'])->name('dashboard.universal_bundle_alert_dismiss');
    Route::get('dashboard-advanced', [DashboardController::class, 'advancedDashboard'])->name('dashboard.advanced');
    // the company on one page for Super Admin, Admin, CEO and CFO (Company and Finance views)
    Route::get('executive-dashboard', [App\Http\Controllers\ExecutiveDashboardController::class, 'index'])->name('executive-dashboard.index');
    Route::post('dashboard/widget/{dashboardType}', [DashboardController::class, 'widget'])->name('dashboard.widget');
    Route::post('dashboard/week-timelog', [DashboardController::class, 'weekTimelog'])->name('dashboard.week_timelog');
    Route::get('dashboard/lead-data/{id}', [DashboardController  ::class, 'getLeadStage'])->name('dashboard.deal-stage-data');

    Route::get('attendances/clock-in-modal', [DashboardController::class, 'clockInModal'])->name('attendances.clock_in_modal');
    Route::post('attendances/store-clock-in', [DashboardController::class, 'storeClockIn'])->name('attendances.store_clock_in');
    Route::get('attendances/update-clock-in', [DashboardController::class, 'updateClockIn'])->name('attendances.update_clock_in');
    // The same handler over POST. The GET above cannot carry a photograph —
    // a data URL runs to tens of kilobytes and query strings do not. Left in
    // place rather than converted so nothing already pointing at it breaks.
    Route::post('attendances/store-clock-out', [DashboardController::class, 'updateClockIn'])->name('attendances.store_clock_out');
    Route::get('attendances/show_clocked_hours', [DashboardController::class, 'showClockedHours'])->name('attendances.show_clocked_hours');
    Route::get('dashboard/private_calendar', [DashboardController::class, 'privateCalendar'])->name('dashboard.private_calendar');
    Route::get('/pusher/beams-auth', [DashboardController::class, 'beamAuth'])->name('dashboard.beam_auth');

    Route::get('settings/change-language', [SettingsController::class, 'changeLanguage'])->name('settings.change_language');
    Route::resource('settings', SettingsController::class)->only(['edit', 'update', 'index', 'change_language']);


    Route::post('clients/ajax-details/{id}', [ClientLookupController::class, 'ajaxDetails'])->name('clients.ajax_details');
    Route::get('clients/client-details/{id}', [ClientLookupController::class, 'clientDetails'])->name('clients.client_details');
    Route::post('clients/project-list/{id}', [ClientLookupController::class, 'projectList'])->name('clients.project_list');




    // client category & subcategory


    // employee Promotion
    Route::resource('promotions', PromotionController::class);

    // employee routes
    Route::post('employees/apply-quick-action', [EmployeeController::class, 'applyQuickAction'])->name('employees.apply_quick_action');
    Route::post('employees/assignRole', [EmployeeController::class, 'assignRole'])->name('employees.assign_role');
    // Just the password, without saving (and so re-checking) the whole employee record
    Route::post('employees/{id}/password', [EmployeeController::class, 'updatePassword'])->name('employees.update_password');
    Route::get('employees/byDepartment/{id}', [EmployeeController::class, 'byDepartment'])->name('employees.by_department');
    Route::get('employees/invite-member', [EmployeeController::class, 'inviteMember'])->name('employees.invite_member');
    Route::get('employees/import', [EmployeeController::class, 'importMember'])->name('employees.import');
    Route::post('employees/import', [EmployeeController::class, 'importStore'])->name('employees.import.store');
    Route::post('employees/import/process', [EmployeeController::class, 'importProcess'])->name('employees.import.process');
    // The HR master sheet: upload, review, then import (EmployeeMasterImportController).
    Route::get('employees/import/sample', [App\Http\Controllers\EmployeeMasterImportController::class, 'sample'])->name('employees.import.sample');
    Route::post('employees/import/review', [App\Http\Controllers\EmployeeMasterImportController::class, 'review'])->name('employees.import.review');
    Route::post('employees/import/apply', [App\Http\Controllers\EmployeeMasterImportController::class, 'apply'])->name('employees.import.apply');
    Route::get('employees/import/report', [App\Http\Controllers\EmployeeMasterImportController::class, 'report'])->name('employees.import.report');
    Route::get('employees/import/rows/export', [App\Http\Controllers\EmployeeMasterImportController::class, 'rows'])->name('employees.import.rows');
    Route::get('import/process/{name}/{id}', [ImportController::class, 'getImportProgress'])->name('import.process.progress');

    Route::get('employees/import/exception/{name}', [ImportController::class, 'getQueueException'])->name('import.process.exception');
    Route::post('employees/send-invite', [EmployeeController::class, 'sendInvite'])->name('employees.send_invite');
    Route::post('employees/create-link', [EmployeeController::class, 'createLink'])->name('employees.create_link');
    Route::post('/get-exit-date-message', [EmployeeController::class, 'getExitDateMessage'])->name('getExitDateMessage');

    // Helpers the Add / Edit Employee form calls while it is filled in
    Route::post('employees/onboarding/resume', [App\Http\Controllers\EmployeeOnboardingController::class, 'resume'])->name('employees.onboarding.resume');
    Route::get('employees/onboarding/ifsc/{code}', [App\Http\Controllers\EmployeeOnboardingController::class, 'ifsc'])->name('employees.onboarding.ifsc');
    Route::get('employees/onboarding/salary', [App\Http\Controllers\EmployeeOnboardingController::class, 'salary'])->name('employees.onboarding.salary');

    // Rejoin: a former employee comes back as the same employee
    Route::get('employees/{id}/rejoin', [App\Http\Controllers\EmployeeRejoinController::class, 'create'])->name('employees.rejoin.create');
    Route::post('employees/{id}/rejoin', [App\Http\Controllers\EmployeeRejoinController::class, 'store'])->name('employees.rejoin.store');
    Route::post('employee-rejoins/{rejoin}/cancel', [App\Http\Controllers\EmployeeRejoinController::class, 'cancel'])->name('employees.rejoin.cancel');
    Route::post('employment-periods/{period}/eligibility', [App\Http\Controllers\EmployeeRejoinController::class, 'eligibility'])->name('employees.rejoin.eligibility');

    Route::resource('employees', EmployeeController::class);

    // Assets: the register, hand-over to employees and return.
    Route::get('assets/assigned', [App\Http\Controllers\AssetController::class, 'assigned'])->name('assets.assigned');
    Route::get('assets/handover', [App\Http\Controllers\AssetController::class, 'handover'])->name('assets.handover');
    Route::get('assets/import', [App\Http\Controllers\AssetController::class, 'importForm'])->name('assets.import');
    Route::get('assets/import/template', [App\Http\Controllers\AssetController::class, 'importTemplate'])->name('assets.import.template');
    Route::post('assets/import/preview', [App\Http\Controllers\AssetController::class, 'importPreview'])->name('assets.import.preview');
    Route::post('assets/import/run', [App\Http\Controllers\AssetController::class, 'importRun'])->name('assets.import.run');
    Route::get('assets/assign', [App\Http\Controllers\AssetController::class, 'assignForm'])->name('assets.assign-form');
    Route::post('assets/assign', [App\Http\Controllers\AssetController::class, 'assign'])->name('assets.assign');
    Route::get('assets/return/{assignment}', [App\Http\Controllers\AssetController::class, 'returnForm'])->name('assets.return-form');
    Route::post('assets/return/{assignment}', [App\Http\Controllers\AssetController::class, 'returnAsset'])->name('assets.return');
    Route::get('assets/{asset}/status', [App\Http\Controllers\AssetController::class, 'statusForm'])->name('assets.status-form');
    Route::post('assets/{asset}/status', [App\Http\Controllers\AssetController::class, 'status'])->name('assets.status');
    // Servicing, repairs and renewals of an asset.
    Route::get('assets/{asset}/service', [App\Http\Controllers\AssetUpkeepController::class, 'serviceForm'])->name('assets.service-form');
    Route::post('assets/{asset}/service', [App\Http\Controllers\AssetUpkeepController::class, 'serviceStore'])->name('assets.service');
    Route::get('assets/services/{service}/complete', [App\Http\Controllers\AssetUpkeepController::class, 'completeForm'])->name('assets.service-complete-form');
    Route::post('assets/services/{service}/complete', [App\Http\Controllers\AssetUpkeepController::class, 'complete'])->name('assets.service-complete');
    Route::get('assets/{asset}/renewal', [App\Http\Controllers\AssetUpkeepController::class, 'renewalForm'])->name('assets.renewal-form');
    Route::post('assets/{asset}/renewal', [App\Http\Controllers\AssetUpkeepController::class, 'renewalStore'])->name('assets.renewal');
    Route::delete('assets/renewals/{renewal}', [App\Http\Controllers\AssetUpkeepController::class, 'renewalDestroy'])->name('assets.renewal-destroy');
    Route::resource('assets', App\Http\Controllers\AssetController::class);
    Route::resource('asset-types', App\Http\Controllers\AssetTypeController::class)->only(['index', 'store', 'update', 'destroy']);

    // Project tracker (on the Projects module): Settings -> Project Tracker, and each project's Tracker tab
    Route::get('project-tracker/settings', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'index'])->name('project-tracker-settings.index');
    Route::post('project-tracker/settings/hours', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'hours'])->name('project-tracker-settings.hours');
    Route::post('project-tracker/settings/money', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'money'])->name('project-tracker-settings.money');
    Route::post('project-tracker/settings/categories/{category}', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'category'])->name('project-tracker-settings.category');
    Route::get('project-tracker/types/create', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'create'])->name('project-types.create');
    Route::post('project-tracker/types', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'store'])->name('project-types.store');
    Route::get('project-tracker/types/{type}/edit', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'edit'])->name('project-types.edit');
    Route::put('project-tracker/types/{type}', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'update'])->name('project-types.update');
    Route::delete('project-tracker/types/{type}', [App\Http\Controllers\Tracker\TrackerSettingController::class, 'destroy'])->name('project-types.destroy');
    Route::get('projects/{project}/tracker/setup', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'setupForm'])->name('project-tracker.setup-form');
    Route::post('projects/{project}/tracker/setup', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'setup'])->name('project-tracker.setup');
    Route::get('projects/{project}/tracker/items/create', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'itemForm'])->name('project-tracker.items.create');
    Route::post('projects/{project}/tracker/items', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'storeItem'])->name('project-tracker.items.store');
    Route::get('projects/{project}/tracker/items/{task}/edit', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'itemForm'])->name('project-tracker.items.edit');
    Route::put('projects/{project}/tracker/items/{task}', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'updateItem'])->name('project-tracker.items.update');
    Route::post('projects/{project}/tracker/items/{task}/stage', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'stage'])->name('project-tracker.items.stage');
    Route::post('projects/{project}/tracker/items/{task}/progress', [App\Http\Controllers\Tracker\ProjectTrackerController::class, 'progress'])->name('project-tracker.items.progress');

    Route::get('project-tracker/dashboard', [App\Http\Controllers\Tracker\TrackerPlannerController::class, 'dashboard'])->name('project-tracker.dashboard');
    Route::get('project-tracker/planner', [App\Http\Controllers\Tracker\TrackerPlannerController::class, 'planner'])->name('project-tracker.planner');
    Route::get('project-tracker/people/{user}', [App\Http\Controllers\Tracker\TrackerPlannerController::class, 'person'])->name('project-tracker.person');
    Route::get('project-tracker/my-work', [App\Http\Controllers\Tracker\TrackerWorkController::class, 'index'])->name('project-tracker.my-work');
    Route::get('project-tracker/my-work/{task}', [App\Http\Controllers\Tracker\TrackerWorkController::class, 'edit'])->name('project-tracker.my-work.edit');
    Route::post('project-tracker/my-work/{task}', [App\Http\Controllers\Tracker\TrackerWorkController::class, 'update'])->name('project-tracker.my-work.update');
    Route::get('project-tracker/kpis', [App\Http\Controllers\Tracker\TrackerKpiController::class, 'index'])->name('project-tracker.kpis');
    Route::get('project-tracker/kpis/{user}', [App\Http\Controllers\Tracker\TrackerKpiController::class, 'show'])->name('project-tracker.kpis.show');
    Route::get('project-tracker/check', [App\Http\Controllers\Tracker\TrackerPlannerController::class, 'check'])->name('project-tracker.check');

    // Recruitment: positions, candidates (careers mailbox, website, HR), interviews, offers, joining.
    Route::get('recruitment', [App\Http\Controllers\Recruit\RecruitDashboardController::class, 'index'])->name('recruitment.dashboard');
    Route::get('recruitment/settings', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'index'])->name('recruitment-settings.index');
    Route::post('recruitment/settings', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'update'])->name('recruitment-settings.update');
    Route::post('recruitment/settings/test-mailbox', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'testMailbox'])->name('recruitment-settings.test-mailbox');
    Route::post('recruitment/settings/fetch', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'fetch'])->name('recruitment-settings.fetch');
    Route::post('recruitment/settings/api-key', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'apiKey'])->name('recruitment-settings.api-key');
    Route::get('recruitment/incoming', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'inbox'])->name('recruitment-settings.inbox');
    Route::get('recruitment/incoming/{id}', [App\Http\Controllers\Recruit\RecruitSettingController::class, 'inboxShow'])->name('recruitment-settings.inbox-show');
    Route::resource('job-positions', App\Http\Controllers\Recruit\JobPositionController::class);
    Route::get('job-applications', [App\Http\Controllers\Recruit\JobApplicationController::class, 'index'])->name('job-applications.index');
    Route::get('job-applications/create', [App\Http\Controllers\Recruit\JobApplicationController::class, 'create'])->name('job-applications.create');
    Route::post('job-applications', [App\Http\Controllers\Recruit\JobApplicationController::class, 'store'])->name('job-applications.store');
    Route::get('candidates/{candidate}/quick', [App\Http\Controllers\Recruit\JobApplicationController::class, 'candidateQuick'])->name('candidates.quick');
    Route::get('job-applications/{application}/quick',[App\Http\Controllers\Recruit\JobApplicationController::class, 'quick'])->name('job-applications.quick');
    Route::get('job-applications/{application}/move',[App\Http\Controllers\Recruit\JobApplicationController::class, 'moveForm'])->name('job-applications.move-form');
    Route::post('job-applications/{application}/move', [App\Http\Controllers\Recruit\JobApplicationController::class, 'move'])->name('job-applications.move');
    Route::post('candidates/ai-preview', [App\Http\Controllers\Recruit\CandidateController::class, 'aiPreview'])->name('candidates.ai-preview');
    Route::post('candidates/{candidate}/ai', [App\Http\Controllers\Recruit\CandidateController::class, 'aiFill'])->name('candidates.ai');
    Route::post('candidates/{candidate}/files', [App\Http\Controllers\Recruit\CandidateController::class, 'uploadFile'])->name('candidates.files.store');
    Route::delete('candidates/files/{file}', [App\Http\Controllers\Recruit\CandidateController::class, 'deleteFile'])->name('candidates.files.destroy');
    Route::get('candidate-files/{file}', [App\Http\Controllers\Recruit\CandidateController::class, 'file'])->name('candidate-files.show');
    Route::post('candidates/{candidate}/note', [App\Http\Controllers\Recruit\CandidateController::class, 'note'])->name('candidates.note');
    Route::get('candidates/{candidate}/convert', [App\Http\Controllers\Recruit\CandidateController::class, 'convert'])->name('candidates.convert');
    Route::resource('candidates', App\Http\Controllers\Recruit\CandidateController::class);
    Route::get('recruit-interviews', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'index'])->name('recruit-interviews.index');
    Route::get('recruit-interviews/create', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'create'])->name('recruit-interviews.create');
    Route::post('recruit-interviews', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'store'])->name('recruit-interviews.store');
    Route::get('recruit-interviews/{interview}/edit', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'edit'])->name('recruit-interviews.edit');
    Route::put('recruit-interviews/{interview}', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'update'])->name('recruit-interviews.update');
    Route::get('recruit-interviews/{interview}/close', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'closeForm'])->name('recruit-interviews.close-form');
    Route::post('recruit-interviews/{interview}/close', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'close'])->name('recruit-interviews.close');
    // The rounds the system runs: confirm a suggested slot, a test's marks, HR's decision on a round
    Route::post('recruit-interviews/{interview}/confirm', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'confirm'])->name('recruit-interviews.confirm');
    Route::post('recruit-interviews/{interview}/marks', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'marks'])->name('recruit-interviews.marks');
    Route::get('recruit-interviews/{interview}/decide', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'decideForm'])->name('recruit-interviews.decide-form');
    Route::post('recruit-interviews/{interview}/decide', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'decide'])->name('recruit-interviews.decide');
    Route::get('my-interviews', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'mine'])->name('my-interviews.index');
    Route::get('recruit-interviews/{interview}', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'feedbackForm'])->name('recruit-interviews.feedback');
    Route::post('recruit-interviews/{interview}/feedback', [App\Http\Controllers\Recruit\RecruitInterviewController::class, 'feedback'])->name('recruit-interviews.feedback.store');
    Route::get('job-offers/create', [App\Http\Controllers\Recruit\JobOfferController::class, 'create'])->name('job-offers.create');
    Route::post('job-offers', [App\Http\Controllers\Recruit\JobOfferController::class, 'store'])->name('job-offers.store');
    Route::get('job-offers/{offer}/edit', [App\Http\Controllers\Recruit\JobOfferController::class, 'edit'])->name('job-offers.edit');
    Route::put('job-offers/{offer}', [App\Http\Controllers\Recruit\JobOfferController::class, 'update'])->name('job-offers.update');
    Route::get('job-offers/{offer}/respond', [App\Http\Controllers\Recruit\JobOfferController::class, 'respondForm'])->name('job-offers.respond-form');
    Route::post('job-offers/{offer}/respond', [App\Http\Controllers\Recruit\JobOfferController::class, 'respond'])->name('job-offers.respond');
    Route::post('job-offers/{offer}/email', [App\Http\Controllers\Recruit\JobOfferController::class, 'email'])->name('job-offers.email');
    Route::get('job-offers/{offer}/letter', [App\Http\Controllers\Recruit\JobOfferController::class, 'letter'])->name('job-offers.letter');

    // Employee Exit Management
    Route::get('employee-exit/initiate/{userId}', [EmployeeExitController::class, 'initiate'])->name('employee-exit.initiate');
    Route::post('employee-exit/store', [EmployeeExitController::class, 'store'])->name('employee-exit.store');
    Route::get('employee-exit/{id}/checklist', [EmployeeExitController::class, 'checklist'])->name('employee-exit.checklist');
    Route::patch('employee-exit/{id}/checklist', [EmployeeExitController::class, 'updateChecklist'])->name('employee-exit.update-checklist');
    Route::get('employee-exit/{id}/interview', [EmployeeExitController::class, 'interview'])->name('employee-exit.interview');
    Route::post('employee-exit/{id}/interview', [EmployeeExitController::class, 'storeInterview'])->name('employee-exit.store-interview');
    Route::get('employee-exit/history/{userId}', [EmployeeExitController::class, 'history'])->name('employee-exit.history');
    Route::post('employee-exit/confirm', [EmployeeExitController::class, 'confirmEmployee'])->name('employee-exit.confirm');
    Route::patch('employee-exit/{id}/offboard', [EmployeeExitController::class, 'offboard'])->name('employee-exit.offboard');
    Route::get('employee-exit/{id}', [EmployeeExitController::class, 'show'])->name('employee-exit.show');
    Route::get('employee-exit/{id}/edit', [EmployeeExitController::class, 'edit'])->name('employee-exit.edit');
    Route::put('employee-exit/{id}', [EmployeeExitController::class, 'update'])->name('employee-exit.update');
    Route::get('employee-exit', [EmployeeExitController::class, 'index'])->name('employee-exit.index');

    // Employee self-service resignation
    Route::get('resignation', [ResignationController::class, 'index'])->name('resignations.index');
    Route::post('resignation', [ResignationController::class, 'store'])->name('resignations.store');
    Route::put('resignation/{id}', [ResignationController::class, 'update'])->name('resignations.update');
    Route::delete('resignation/{id}', [ResignationController::class, 'destroy'])->name('resignations.destroy');
    Route::post('resignation/{id}/reply', [ResignationController::class, 'reply'])->name('resignations.reply');

    // Admin / HR resignation management
    Route::get('resignation-management', [ResignationManagementController::class, 'index'])->name('resignation-management.index');
    Route::get('resignation-management/notice-periods', [ResignationManagementController::class, 'noticePeriods'])->name('resignation-management.notice_periods');
    Route::get('resignation-management/{id}', [ResignationManagementController::class, 'show'])->name('resignation-management.show');
    Route::post('resignation-management/{id}/approve', [ResignationManagementController::class, 'approve'])->name('resignation-management.approve');
    Route::post('resignation-management/{id}/reject', [ResignationManagementController::class, 'reject'])->name('resignation-management.reject');
    Route::post('resignation-management/{id}/undo', [ResignationManagementController::class, 'undo'])->name('resignation-management.undo');
    Route::post('resignation-management/{id}/reply', [ResignationManagementController::class, 'reply'])->name('resignation-management.reply');

    Route::resource('passport', PassportController::class);
    Route::resource('employee-visa', EmployeeVisaController::class);

    Route::resource('emergency-contacts', EmergencyContactController::class);

    Route::get('employee-docs/download/{id}', [EmployeeDocController::class, 'download'])->name('employee-docs.download');
    Route::resource('employee-docs', EmployeeDocController::class);

    Route::get('employee-document-expiries/download/{id}', [EmployeeDocumentExpiryController::class, 'download'])->name('employee-document-expiries.download');
    Route::resource('employee-document-expiries', EmployeeDocumentExpiryController::class);

    Route::get('employee-leaves/employeeLeaveTypes/{id}', [LeavesQuotaController::class, 'employeeLeaveTypes'])->name('employee-leaves.employee_leave_types');
    Route::resource('employee-leaves', LeavesQuotaController::class);

    Route::get('designations/designation-hierarchy', [DesignationController::class, 'hierarchyData'])->name('designation.hierarchy');
    Route::post('designations/changeParent', [DesignationController::class, 'changeParent'])->name('designation.changeParent');
    Route::post('designations/search-filter', [DesignationController::class, 'searchFilter'])->name('designation.srchFilter');
    Route::post('designations/apply-quick-action', [DesignationController::class, 'applyQuickAction'])->name('designations.apply_quick_action');
    Route::resource('designations', DesignationController::class);

    Route::post('departments/apply-quick-action', [DepartmentController::class, 'applyQuickAction'])->name('departments.apply_quick_action');
    Route::get('departments/department-hierarchy', [DepartmentController::class, 'hierarchyData'])->name('department.hierarchy');
    Route::post('department/changeParent', [DepartmentController::class, 'changeParent'])->name('department.changeParent');
    Route::get('department/search', [DepartmentController::class, 'searchDepartment'])->name('departments.search');
    Route::get('department/{id}', [DepartmentController::class, 'getMembers'])->name('departments.members');
    Route::resource('departments', DepartmentController::class);

    Route::resource('branches', BranchController::class)->only(['create', 'store']);

    Route::post('user-permissions/customPermissions/{id}', [UserPermissionController::class, 'customPermissions'])->name('user-permissions.custom_permissions');
    Route::post('user-permissions/resetPermissions/{id}', [UserPermissionController::class, 'resetPermissions'])->name('user-permissions.reset_permissions');
    Route::resource('user-permissions', UserPermissionController::class);

    // =========================================================
    // SIDEBAR MENU MANAGEMENT — CRUD over `sidebar_menus`
    // The two bare GETs are declared before the resource, or /get-submenus
    // would be captured by menu-management/{menu}.
    // =========================================================
    Route::get('menu-management/get-submenus', [App\Http\Controllers\MenuController::class, 'getSubmenus'])->name('menu-management.get-submenus');
    Route::get('menu-management/next-priority', [App\Http\Controllers\MenuController::class, 'getNextPriority'])->name('menu-management.next-priority');
    Route::resource('menu-management', App\Http\Controllers\MenuController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

    // =========================================================
    // ASSIGN MENUS — which roles may see which menus
    // =========================================================
    Route::get('assign-menus', [App\Http\Controllers\AssignMenuController::class, 'index'])->name('assign-menus.index');
    Route::get('assign-menus/{roleId}/access', [App\Http\Controllers\AssignMenuController::class, 'getRoleAccess'])->name('assign-menus.access');
    Route::post('assign-menus/{roleId}/access', [App\Http\Controllers\AssignMenuController::class, 'updateRoleAccess'])->name('assign-menus.update-access');
    Route::post('assign-menus/{roleId}/assign-all', [App\Http\Controllers\AssignMenuController::class, 'assignAllMenus'])->name('assign-menus.assign-all');
    Route::post('assign-menus/{roleId}/revoke-all', [App\Http\Controllers\AssignMenuController::class, 'revokeAllMenus'])->name('assign-menus.revoke-all');
    // a module still being built: its pages show Coming soon (App\Services\Access\ComingSoon)
    Route::get('coming-soon/{menu}', [App\Http\Controllers\ComingSoonController::class, 'show'])->whereNumber('menu')->name('coming-soon.show');
    Route::post('assign-menus/modules/{menuId}/coming-soon', [App\Http\Controllers\AssignMenuController::class, 'toggleComingSoon'])->name('assign-menus.coming-soon');

    // =========================================================
    // APP LAUNCHER SETTINGS — the tiles in the topbar launcher
    // =========================================================
    Route::get('app-launcher-settings', [App\Http\Controllers\AppLauncherController::class, 'index'])->name('app-launcher-settings.index');
    Route::get('app-launcher-settings/create', [App\Http\Controllers\AppLauncherController::class, 'create'])->name('app-launcher-settings.create');
    Route::post('app-launcher-settings', [App\Http\Controllers\AppLauncherController::class, 'store'])->name('app-launcher-settings.store');
    Route::get('app-launcher-settings/{id}/edit', [App\Http\Controllers\AppLauncherController::class, 'edit'])->name('app-launcher-settings.edit');
    Route::put('app-launcher-settings/{id}', [App\Http\Controllers\AppLauncherController::class, 'update'])->name('app-launcher-settings.update');
    Route::delete('app-launcher-settings/{id}', [App\Http\Controllers\AppLauncherController::class, 'destroy'])->name('app-launcher-settings.destroy');
    Route::post('app-launcher-settings/{id}/toggle-active', [App\Http\Controllers\AppLauncherController::class, 'toggleActive'])->name('app-launcher-settings.toggle-active');

    /* PROJECTS */
    Route::resource('projectCategory', ProjectCategoryController::class);
    Route::post('projects/change-status', [ProjectController::class, 'changeProjectStatus'])->name('projects.change_status');

    Route::resource('ProjectSubCategory', ProjectSubCategoryController::class);
    Route::get('get_project_sub_category/{id}', [ProjectSubCategoryController::class, 'getSubCategories'])->name('project.get_project_sub_category');


    Route::group(
        ['prefix' => 'projects'],
        function () {

            Route::get('import', [ProjectController::class, 'importProject'])->name('projects.import');
            Route::post('import', [ProjectController::class, 'importStore'])->name('projects.import.store');
            Route::post('import/process', [ProjectController::class, 'importProcess'])->name('projects.import.process');

            Route::post('assignProjectAdmin', [ProjectController::class, 'assignProjectAdmin'])->name('projects.assign_project_admin');
            Route::post('archive-restore/{id}', [ProjectController::class, 'archiveRestore'])->name('projects.archive_restore');
            Route::post('archive-delete/{id}', [ProjectController::class, 'archiveDestroy'])->name('projects.archive_delete');
            Route::get('archive', [ProjectController::class, 'archive'])->name('projects.archive');
            Route::post('apply-quick-action', [ProjectController::class, 'applyQuickAction'])->name('projects.apply_quick_action');
            Route::post('updateStatus/{id}', [ProjectController::class, 'updateStatus'])->name('projects.update_status');
            Route::post('store-pin', [ProjectController::class, 'storePin'])->name('projects.store_pin');
            Route::post('destroy-pin/{id}', [ProjectController::class, 'destroyPin'])->name('projects.destroy_pin');
            Route::post('gantt-data', [ProjectController::class, 'ganttData'])->name('projects.gantt_data');
            Route::post('invoiceList/{id}', [ProjectController::class, 'invoiceList'])->name('projects.invoice_list');
            Route::get('duplicate-project/{id}', [ProjectController::class, 'duplicateProject'])->name('projects.duplicate_project');

            Route::get('members/{id}', [ProjectController::class, 'members'])->name('projects.members');
            Route::get('pendingTasks/{id}', [ProjectController::class, 'pendingTasks'])->name('projects.pendingTasks');
            Route::get('labels/{id}', [TaskLabelController::class, 'labels'])->name('projects.labels');
            Route::resource('project-label', ProjectLabelController::class);

            Route::post('project-members/save-group', [ProjectMemberController::class, 'storeGroup'])->name('project-members.store_group');
            Route::resource('project-members', ProjectMemberController::class);

            Route::post('files/store-link', [ProjectFileController::class, 'storeLink'])->name('files.store_link');
            Route::get('files/download/{id}', [ProjectFileController::class, 'download'])->name('files.download');
            Route::get('files/thumbnail', [ProjectFileController::class, 'thumbnailShow'])->name('files.thumbnail');
            Route::post('files/multiple-upload', [ProjectFileController::class, 'storeMultiple'])->name('files.multiple_upload');
            Route::resource('files', ProjectFileController::class);

            Route::get('milestones/byProject/{id}', [ProjectMilestoneController::class, 'byProject'])->name('milestones.by_project');
            Route::post('/milestones/{id}/update-status', [ProjectMilestoneController::class, 'updateStatus'])->name('milestones.updateStatus');
            Route::resource('milestones', ProjectMilestoneController::class);


            // Discussion category routes
            Route::resource('discussion-category', DiscussionCategoryController::class);
            Route::post('discussion/setBestAnswer', [DiscussionController::class, 'setBestAnswer'])->name('discussion.set_best_answer');
            Route::resource('discussion', DiscussionController::class);
            Route::get('discussion-reply/get-replies/{id}', [DiscussionReplyController::class, 'getReplies'])->name('discussion-reply.get_replies');
            Route::resource('discussion-reply', DiscussionReplyController::class);

            // Discussion Files
            Route::get('discussion-files/download/{id}', [DiscussionFilesController::class, 'download'])->name('discussion_file.download');
            Route::resource('discussion-files', DiscussionFilesController::class);

            // Rating routes
            Route::resource('project-ratings', ProjectRatingController::class);

            Route::get('projects/burndown/{projectId?}', [ProjectController::class, 'burndown'])->name('projects.burndown');

            /* PROJECT TEMPLATE */
            Route::post('project-template/apply-quick-action', [ProjectTemplateController::class, 'applyQuickAction'])->name('project_template.apply_quick_action');
            Route::resource('project-template', ProjectTemplateController::class);
            Route::post('project-template-members/save-group', [ProjectTemplateMemberController::class, 'storeGroup'])->name('project_template_members.store_group');
            Route::resource('project-template-member', ProjectTemplateMemberController::class);
            Route::get('project-template-task/data/{templateId?}', [ProjectTemplateTaskController::class, 'data'])->name('project_template_task.data');
            Route::get('project-template-milestones/byProject/{id}', [ProjectTemplateMilestoneController::class, 'byProject'])->name('project-template-milestone.by_project');
            Route::post('/project-template-milestones/{id}/update-status', [ProjectTemplateMilestoneController::class, 'updateStatus'])->name('project-template-milestone.updateStatus');
            Route::resource('project-template-task', ProjectTemplateTaskController::class);
            Route::resource('project-template-milestone', ProjectTemplateMilestoneController::class);
            Route::resource('project-template-sub-task', ProjectTemplateSubTaskController::class);
            Route::resource('project-calendar', ProjectCalendarController::class);

        }
    );

    Route::get('project-notes/ask-for-password/{id}', [ProjectNoteController::class, 'askForPassword'])->name('project_notes.ask_for_password');
    Route::post('project-notes/check-password', [ProjectNoteController::class, 'checkPassword'])->name('project_notes.check_password');
    Route::post('project-notes/apply-quick-action', [ProjectNoteController::class, 'applyQuickAction'])->name('project_notes.apply_quick_action');
    Route::resource('project-notes', ProjectNoteController::class);
    Route::get('projects-ajax', [ProjectController::class, 'ajaxLoadProject'])->name('get.projects-ajax');
    Route::get('get-projects', [ProjectController::class, 'getProjects'])->name('get.projects');
    Route::resource('projects', ProjectController::class);

    /* PRODUCTS */



    /* Product Import */
    Route::group(
        ['prefix' => 'products'],
        function () {
        }
    );


    /* PRODUCT FILES */

    /* INVOICE FILES */


    /* Payments */

    /* Payments */


    /* Orders */


    /* NOTICE */

    /* Notice files */

    /* User Appreciation */
    Route::group(
        ['prefix' => 'appreciations'],
        function () {
            Route::post('awards/apply-quick-action', [AwardController::class, 'applyQuickAction'])->name('awards.apply_quick_action');
            Route::post('awards/change-status/{id?}', [AwardController::class, 'changeStatus'])->name('awards.change-status');
            Route::get('awards/quick-create', [AwardController::class, 'quickCreate'])->name('awards.quick-create');
            Route::post('awards/quick-store', [AwardController::class, 'quickStore'])->name('awards.quick-store');
            Route::resource('awards', AwardController::class);
        });
    Route::post('appreciations/apply-quick-action', [AppreciationController::class, 'applyQuickAction'])->name('appreciations.apply_quick_action');
    Route::resource('appreciations', AppreciationController::class);

    /* KnowledgeBase: app-modules/KnowledgeBase (branch hrm_v1_module_knowledge-base) */


    Route::group(['prefix' => 'events'], function () {
    });

    /* EVENTS */

    /* My Calendar */
    Route::get('my-calendar', [MyCalendarController::class, 'index'])->name('my-calendar.index');


    /* Event Files */

    /* TASKS */
    Route::get('tasks/client-detail', [TaskController::class, 'clientDetail'])->name('tasks.clientDetail');
    Route::post('tasks/change-status', [TaskController::class, 'changeStatus'])->name('tasks.change_status');
    Route::post('tasks/change-milestone', [TaskController::class, 'milestoneChange'])->name('tasks.change_milestone');

    Route::post('tasks/apply-quick-action', [TaskController::class, 'applyQuickAction'])->name('tasks.apply_quick_action');
    Route::post('tasks/store-pin', [TaskController::class, 'storePin'])->name('tasks.store_pin');
    Route::post('tasks/reminder', [TaskController::class, 'reminder'])->name('tasks.reminder');
    Route::post('tasks/destroy-pin/{id}', [TaskController::class, 'destroyPin'])->name('tasks.destroy_pin');
    Route::post('tasks/check-task/{taskID}', [TaskController::class, 'checkTask'])->name('tasks.check_task');
    Route::post('tasks/send-approval', [TaskController::class, 'sendApproval'])->name('tasks.send_approval');
    Route::post('tasks/gantt-task-update/{id}', [TaskController::class, 'updateTaskDuration'])->name('tasks.gantt_task_update');
    Route::get('tasks/members/{id}', [TaskController::class, 'members'])->name('tasks.members');
    Route::get('tasks/project_tasks/{id}', [TaskController::class, 'projectTasks'])->name('tasks.project_tasks');
    Route::get('tasks/check-leaves', [TaskController::class, 'checkLeaves'])->name('tasks.checkLeaves');
    Route::get('tasks/waiting-approval', [TaskController::class, 'waitingApproval'])->name('tasks.waiting-approval');
    Route::get('tasks/import', [TaskController::class, 'importTask'])->name('tasks.import');
    Route::post('tasks/import', [TaskController::class, 'importStore'])->name('tasks.import.store');
    Route::post('tasks/import/process', [TaskController::class, 'importProcess'])->name('tasks.import.process');
    Route::get('tasks/show-waiting-approval-change-status-modal', [TaskController::class, 'statusReason'])->name('tasks.show_status_reason_modal');
    Route::post('tasks/store-status-reason', [TaskController::class, 'storeStatusReason'])->name('tasks.store_comment_on_change_status');

    /* Task roadblocks */
    Route::get('task-blockers/user-tasks', [TaskBlockerController::class, 'userTasks'])->name('task-blockers.user_tasks');
    Route::resource('task-blockers', TaskBlockerController::class)->only(['index', 'create', 'store', 'edit', 'update']);

    /* Task meetings */
    Route::post('task-meetings/{id}/respond', [TaskMeetingController::class, 'respond'])->name('task-meetings.respond');
    Route::post('task-meetings/{id}/cancel', [TaskMeetingController::class, 'cancel'])->name('task-meetings.cancel');
    Route::get('task-meetings/{id}/minutes', [TaskMeetingController::class, 'minutes'])->name('task-meetings.minutes');
    Route::post('task-meetings/{id}/minutes', [TaskMeetingController::class, 'storeMinutes'])->name('task-meetings.store_minutes');
    Route::resource('task-meetings', TaskMeetingController::class)->only(['create', 'store', 'edit', 'update']);

    Route::group(['prefix' => 'tasks'], function () {

        Route::post('recurring-task/apply-quick-action', [RecurringTaskController::class, 'applyQuickAction'])->name('recurring-task.apply_quick_action');
        Route::resource('recurring-task', RecurringTaskController::class);

        Route::resource('task-label', TaskLabelController::class);
        Route::resource('taskCategory', TaskCategoryController::class);
        Route::post('taskComment/save-comment-like', [TaskCommentController::class, 'saveCommentLike'])->name('taskComment.save_comment_like');
        Route::post('taskComment/bulk-delete', [TaskCommentController::class, 'bulkDestroy'])->name('taskComment.bulk_delete');
        Route::resource('taskComment', TaskCommentController::class);
        Route::resource('task-note', TaskNoteController::class);

        // task files routes
        Route::get('task-files/download/{id}', [TaskFileController::class, 'download'])->name('task_files.download');
        Route::post('task-files/bulk-delete', [TaskFileController::class, 'bulkDestroy'])->name('task-files.bulk_delete');
        Route::resource('task-files', TaskFileController::class);

        // Sub task routes
        Route::post('sub-task/change-status', [SubTaskController::class, 'changeStatus'])->name('sub_tasks.change_status');
        Route::resource('sub-tasks', SubTaskController::class);

        // Task files routes
        Route::get('sub-task-files/download/{id}', [SubTaskFileController::class, 'download'])->name('sub-task-files.download');
        Route::resource('sub-task-files', SubTaskFileController::class);

        // Taskboard routes
        Route::post('taskboards/collapseColumn', [TaskBoardController::class, 'collapseColumn'])->name('taskboards.collapse_column');
        Route::post('taskboards/updateIndex', [TaskBoardController::class, 'updateIndex'])->name('taskboards.update_index');
        Route::get('taskboards/loadMore', [TaskBoardController::class, 'loadMore'])->name('taskboards.load_more');
        Route::resource('taskboards', TaskBoardController::class);

        Route::resource('task-calendar', TaskCalendarController::class);
    });

    Route::resource('tasks', TaskController::class);

    // Holidays
    Route::get('holidays/mark-holiday', [HolidayController::class, 'markHoliday'])->name('holidays.mark_holiday');
    Route::post('holidays/mark-holiday-store', [HolidayController::class, 'markDayHoliday'])->name('holidays.mark_holiday_store');
    Route::get('holidays/table-view', [HolidayController::class, 'tableView'])->name('holidays.table_view');
    Route::post('holidays/apply-quick-action', [HolidayController::class, 'applyQuickAction'])->name('holidays.apply_quick_action');
    Route::resource('holidays', HolidayController::class);

    // Lead Files

    // Follow up

    // Change status


    // Lead Category

    // Lead Note


    // Deal Note

    // deal board routes


    Route::group(['prefix' => 'deals'], function () {
    });

    Route::group(['prefix' => 'lead-contact'], function () {
    });

    // deals route



    // leaves files routes
    Route::get('leave-files/download/{id}', [LeaveFileController::class, 'download'])->name('leave-files.download');
    Route::resource('leave-files', LeaveFileController::class);

    /* LEAVES */
    Route::get('leaves/leaves-date', [LeaveController::class, 'getDate'])->name('leaves.date');
    Route::get('leaves/personal', [LeaveController::class, 'personalLeaves'])->name('leaves.personal');
    Route::get('leaves/calendar', [LeaveController::class, 'leaveCalendar'])->name('leaves.calendar');
    Route::post('leaves/data', [LeaveController::class, 'data'])->name('leaves.data');
    Route::post('leaves/leaveAction', [LeaveController::class, 'leaveAction'])->name('leaves.leave_action');
    Route::get('leaves/show-reject-modal', [LeaveController::class, 'rejectLeave'])->name('leaves.show_reject_modal');
    Route::get('leaves/show-approved-modal', [LeaveController::class, 'approveLeave'])->name('leaves.show_approved_modal');
    Route::post('leaves/pre-approve-leave', [LeaveController::class, 'preApprove'])->name('leaves.pre_approve_leave');
    Route::post('leaves/apply-quick-action', [LeaveController::class, 'applyQuickAction'])->name('leaves.apply_quick_action');
    Route::get('leaves/view-related-leave/{id}', [LeaveController::class, 'viewRelatedLeave'])->name('leaves.view_related_leave');
    Route::get('leaves/export-all-leave', [LeaveController::class, 'exportAllLeaves'])->name('leaves.export_all_leave');
    Route::resource('leaves', LeaveController::class);

    // Messages

    // Chat Files

    // Invoices



    Route::group(['prefix' => 'invoices'], function () {
        // Invoice recurring

        // Subscriptions — admin

        // Subscriptions — client-facing
    });

    Route::resource('invoices-payment-details', InvoicePaymentDetailController::class);

    // Estimates


    // Proposals

    // Proposal Template

    // Payments


    // Credit notes



    // Bank account



    // Expenses
    Route::group(['prefix' => 'expenses'], function () {
    });

    // Timelogs
    Route::group(['prefix' => 'timelogs'], function () {
        Route::resource('timelog-calendar', TimelogCalendarController::class);
        Route::resource('timelog-break', ProjectTimelogBreakController::class);
        Route::get('by-employee', [TimelogController::class, 'byEmployee'])->name('timelogs.by_employee');
        Route::get('export', [TimelogController::class, 'export'])->name('timelogs.export');
        Route::get('export-time-logs', [TimelogController::class, 'exportTimeLogs'])->name('timelogs.export_time_logs');
        Route::get('show-active-timer', [TimelogController::class, 'showActiveTimer'])->name('timelogs.show_active_timer');
        Route::get('show-timer', [TimelogController::class, 'showTimer'])->name('timelogs.show_timer');
        Route::post('start-timer', [TimelogController::class, 'startTimer'])->name('timelogs.start_timer');
        Route::get('timer-data', [TimelogController::class, 'timerData'])->name('timelogs.timer_data');
        Route::post('stop-timer', [TimelogController::class, 'stopTimer'])->name('timelogs.stop_timer');
        Route::post('pause-timer', [TimelogController::class, 'pauseTimer'])->name('timelogs.pause_timer');
        Route::post('resume-timer', [TimelogController::class, 'resumeTimer'])->name('timelogs.resume_timer');
        Route::post('apply-quick-action', [TimelogController::class, 'applyQuickAction'])->name('timelogs.apply_quick_action');

        Route::post('employee_data', [TimelogController::class, 'employeeData'])->name('timelogs.employee_data');
        Route::post('user_time_logs', [TimelogController::class, 'userTimelogs'])->name('timelogs.user_time_logs');
        Route::post('approve_timelog', [TimelogController::class, 'approveTimelog'])->name('timelogs.approve_timelog');
        Route::post('revert-timelog-to-pending', [TimelogController::class, 'revertTimelogToPending'])->name('timelogs.revert_to_pending');
        Route::get('stopper-alert/{id}', [TimelogController::class, 'stopperAlert'])->name('timelogs.stopper_alert');
        Route::get('check-project-time-limit/{projectId}', [TimelogController::class, 'checkProjectTimeLimit'])->name('timelogs.check_project_time_limit');

        Route::post('change-status', [WeeklyTimesheetController::class, 'changeStatus'])->name('weekly-timesheets.change_status');
        Route::get('pending-approval', [WeeklyTimesheetController::class, 'pendingApproval'])->name('weekly-timesheets.pending_approval');
        Route::resource('weekly-timesheets', WeeklyTimesheetController::class);
    });

    Route::get('show-reject-modal', [WeeklyTimesheetController::class, 'showRejectModal'])->name('weekly-timesheets.show_reject_modal');
    Route::post('timelogs/timelogAction', [TimelogController::class, 'timelogAction'])->name('timelogs.timelog_action');
    Route::get('timelogs/show-reject-modal', [TimelogController::class, 'rejectTimelog'])->name('timelogs.show_reject_modal');
    Route::post('/calculate-time', [TimelogController::class, 'calculateTime'])->name('calculateTime');
    Route::resource('timelogs', TimelogController::class);

    // Contracts
    Route::post('contracts/apply-quick-action', [ContractController::class, 'applyQuickAction'])->name('contracts.apply_quick_action');
    Route::get('contracts/download/{id}', [ContractController::class, 'download'])->name('contracts.download');
    Route::post('contracts/sign/{id}', [ContractController::class, 'sign'])->name('contracts.sign');
    Route::post('companySign/sign/{id}', [ContractController::class, 'companySign'])->name('companySign.sign');
    Route::get('companySignStore/sign/{id}', [ContractController::class, 'companiesSign'])->name('companySignStore.sign');
    Route::post('contracts/project-detail/{id}', [ContractController::class, 'projectDetail'])->name('contracts.project_detail');
    Route::get('contracts/company-sig/{id}', [ContractController::class, 'companySig'])->name('contracts.company_sig');


    Route::group(['prefix' => 'contracts'], function () {
        Route::resource('contractDiscussions', ContractDiscussionController::class);
        Route::get('contractFiles/download/{id}', [ContractFileController::class, 'download'])->name('contractFiles.download');
        Route::resource('contractFiles', ContractFileController::class);
        Route::resource('contractTypes', ContractTypeController::class);
    });

    Route::resource('contracts', ContractController::class);
    Route::resource('contract-renew', ContractRenewController::class);

    // Contract template
    Route::post('contract-template/apply-quick-action', [ContractTemplateController::class, 'applyQuickAction'])->name('contract_template.apply_quick_action');
    Route::resource('contract-template', ContractTemplateController::class);
    Route::get('contract-template/download/{id}', [ContractTemplateController::class, 'download'])->name('contract-template.download');

    // Attendance
    Route::get('attendances/export-attendance/{year}/{month}/{id}', [AttendanceController::class, 'exportAttendanceByMember'])->name('attendances.export_attendance');
    Route::get('attendances/export-all-attendance/{year}/{month}/{id}/{department}/{designation}', [AttendanceController::class, 'exportAllAttendance'])->name('attendances.export_all_attendance');
    Route::get('attendances/export-all-attendance-clock/{year}/{month}/{id}/{department}/{designation}', [AttendanceController::class, 'exportAllAttendanceClock'])->name('attendances.export_all_attendance_clock');
    Route::post('attendances/employee-data', [AttendanceController::class, 'employeeData'])->name('attendances.employee_data');
    Route::get('attendances/mark/{id}/{day}/{month}/{year}', [AttendanceController::class, 'mark'])->name('attendances.mark');
    Route::get('attendances/cycle-day/{userId}/{date}', [AttendanceController::class, 'cycleDay'])->name('attendances.cycle-day');
    Route::get('attendances/calendar/{id}/{month}/{year}', [AttendanceController::class, 'calendar'])->name('attendances.calendar');
    Route::post('attendances/day-status', [AttendanceController::class, 'saveDayStatus'])->name('attendances.save_day_status');
    Route::post('attendances/apply-late-half-day', [AttendanceController::class, 'applyLateHalfDay'])->name('attendances.apply_late_half_day');
    Route::get('attendances/by-member', [AttendanceController::class, 'byMember'])->name('attendances.by_member');
    Route::get('attendances/by-hour', [AttendanceController::class, 'byHour'])->name('attendances.by_hour');
    Route::get('attendances/dashboard', [AttendanceController::class, 'dashboard'])->name('attendances.dashboard');
    // Attendance -> Dashboard -> "Attendance Rules": how a day is counted, from the settings in force.
    Route::get('attendance-rules', [App\Http\Controllers\AttendanceRulesController::class, 'index'])->name('attendance-rules.index');
    Route::post('attendances/bulk-mark', [AttendanceController::class, 'bulkMark'])->name('attendances.bulk_mark');
    Route::get('attendances/import', [AttendanceController::class, 'importAttendance'])->name('attendances.import');
    Route::post('attendances/import', [AttendanceController::class, 'importStore'])->name('attendances.import.store');
    Route::post('attendances/import/process', [AttendanceController::class, 'importProcess'])->name('attendances.import.process');
    Route::delete('attendances/import/delete', [AttendanceController::class, 'deleteImportedAttendance'])->name('attendances.import.delete');
    Route::delete('attendances/user/delete', [AttendanceController::class, 'deleteUserMonthAttendance'])->name('attendances.user.delete');
    Route::get('attendances/by-map-location', [AttendanceController::class, 'byMapLocation'])->name('attendances.by_map_location');
    Route::get('attendances/by-request', [AttendanceController::class, 'byRequest'])->name('attendances.by_request');
    Route::post('attendances/regularisationStore', [AttendanceController::class, 'regularisationStore'])->name('attendances.regularisationStore');
    Route::post('attendances/status/accept', [AttendanceController::class, 'acceptStatus'])->name('attendances.accept_status');
    Route::post('attendances/status/reject', [AttendanceController::class, 'rejectStatus'])->name('attendances.reject_status');
    Route::get('edit-attendance-regularisation/{id}', [AttendanceController::class, 'editAttendanceRegularisation'])->name('attendances.edit_attendance_regularisation');
    Route::post('edit-attendance-regularisation/{id}', [AttendanceController::class, 'updateAttendanceRegularisation'])->name('attendances.update_attendance_regularisation');
    Route::get('view-attendance-regularisation/{id}', [AttendanceController::class, 'viewAttendanceRegularisation'])->name('attendances.view_attendance_regularisation');
    Route::get('attendances/show-reject-modal/{id}', [AttendanceController::class, 'rejectAttendance'])->name('attendances.show_reject_modal');
    Route::resource('attendances', AttendanceController::class);
    Route::get('attendance/{id}/{day}/{month}/{year}', [AttendanceController::class, 'addAttendance'])->name('attendances.add-user-attendance');
    Route::get('attendances/{id}/{day}/{month}/{year}', [AttendanceController::class, 'requestRegulisation'])->name('attendances.request-regulisation');
    Route::get('attendances/pending/{id}/{day}/{month}/{year}', [AttendanceController::class, 'pendingRequest'])->name('attendances.request-pending');
    Route::delete('attendances/pending/{id}', [AttendanceController::class, 'deleteRegularisationRequest'])->name('attendances.delete_request');
    Route::post('attendances/check-half-day', [AttendanceController::class, 'checkHalfDay'])->name('attendances.check_half_day');
    Route::get('check-qr-login/{hash}', [AttendanceController::class, 'qrClockInOut'])->name('settings.qr-login');
    Route::post('change-qr-code-status', [AttendanceController::class, 'qrCodeStatus'])->name('settings.change-qr-code-status');

    // Biometric & Access Control (iApp device data)
    Route::get('biometric/overview', [App\Http\Controllers\BiometricController::class, 'overview'])->name('biometric.overview');
    Route::get('biometric/review', [App\Http\Controllers\BiometricController::class, 'review'])->name('biometric.review');
    Route::post('biometric/review/resolve', [App\Http\Controllers\BiometricController::class, 'resolveReview'])->name('biometric.review.resolve');
    Route::post('biometric/review/run', [App\Http\Controllers\BiometricController::class, 'runReview'])->name('biometric.review.run');
    Route::get('biometric/attendance-sync', [App\Http\Controllers\BiometricController::class, 'attendanceSync'])->name('biometric.attendance-sync');
    Route::post('biometric/attendance-sync/preview', [App\Http\Controllers\BiometricController::class, 'previewAttendanceSync'])->name('biometric.attendance-sync.preview');
    Route::post('biometric/attendance-sync/run', [App\Http\Controllers\BiometricController::class, 'runAttendanceSync'])->name('biometric.attendance-sync.run');
    Route::post('biometric/attendance-sync/review', [App\Http\Controllers\BiometricController::class, 'reviewAttendanceDay'])->name('biometric.attendance-sync.review');
    Route::get('biometric/comparison', [App\Http\Controllers\BiometricController::class, 'comparison'])->name('biometric.comparison');
    Route::post('biometric/comparison/create', [App\Http\Controllers\BiometricController::class, 'createFromDevice'])->name('biometric.comparison.create');
    Route::get('biometric/calendar', [App\Http\Controllers\BiometricController::class, 'calendar'])->name('biometric.calendar');
    Route::post('biometric/backfill/start', [App\Http\Controllers\BiometricController::class, 'startBackfill'])->name('biometric.backfill.start');
    Route::post('biometric/backfill/step', [App\Http\Controllers\BiometricController::class, 'stepBackfill'])->name('biometric.backfill.step');
    Route::get('biometric/backfill/status', [App\Http\Controllers\BiometricController::class, 'backfillStatus'])->name('biometric.backfill.status');
    Route::post('biometric/backfill/control', [App\Http\Controllers\BiometricController::class, 'controlBackfill'])->name('biometric.backfill.control');
    Route::get('biometric/attendance', [App\Http\Controllers\BiometricController::class, 'attendance'])->name('biometric.attendance');
    Route::get('biometric/punch-log', [App\Http\Controllers\BiometricController::class, 'punchLog'])->name('biometric.punch-log');
    Route::get('biometric/devices', [App\Http\Controllers\BiometricController::class, 'devices'])->name('biometric.devices');
    Route::get('biometric/sync-logs', [App\Http\Controllers\BiometricController::class, 'syncLogs'])->name('biometric.sync-logs');
    // Enrolments belonging to people who have left. Read-only, like everything
    // else here: it says what to remove on the device, it does not remove it.
    Route::get('biometric/actions', [App\Http\Controllers\BiometricController::class, 'actions'])->name('biometric.actions');
    Route::post('biometric/sync', [App\Http\Controllers\BiometricController::class, 'sync'])->name('biometric.sync');
    Route::get('biometric/employees', [App\Http\Controllers\BiometricController::class, 'employees'])->name('biometric.employees');
    Route::get('biometric/profile', [App\Http\Controllers\BiometricController::class, 'profile'])->name('biometric.profile');
    Route::get('biometric/exceptions', [App\Http\Controllers\BiometricController::class, 'exceptions'])->name('biometric.exceptions');
    Route::post('biometric/exceptions/action', [App\Http\Controllers\BiometricController::class, 'exceptionAction'])->name('biometric.exceptions.action');
    Route::post('biometric/exceptions/resync', [App\Http\Controllers\BiometricController::class, 'resyncDay'])->name('biometric.exceptions.resync');
    Route::get('biometric/shifts', [App\Http\Controllers\BiometricController::class, 'shifts'])->name('biometric.shifts');
    Route::post('biometric/employees/sync', [App\Http\Controllers\BiometricController::class, 'syncEmployees'])->name('biometric.employees.sync');
    Route::post('biometric/employees/machine-list', [App\Http\Controllers\BiometricController::class, 'uploadMachineList'])->name('biometric.employees.machine-list');
    // Linking before any punch: everyone by Employee ID (GET = what would happen), or one typed code
    Route::match(['get', 'post'], 'biometric/employees/prelink', [App\Http\Controllers\BiometricController::class, 'prelinkEmployees'])->name('biometric.employees.prelink');
    Route::post('biometric/employees/link-code', [App\Http\Controllers\BiometricController::class, 'linkTypedCode'])->name('biometric.employees.link-code');
    // Upload device list -> cross-check (side panel, nothing saved) -> Apply / Excel
    Route::post('biometric/employees/machine-list/check', [App\Http\Controllers\BiometricController::class, 'previewMachineList'])->name('biometric.employees.machine-list.preview');
    Route::get('biometric/employees/machine-list/{token}', [App\Http\Controllers\BiometricController::class, 'machineListCheck'])->name('biometric.employees.machine-list.check');
    Route::post('biometric/employees/machine-list/{token}/apply', [App\Http\Controllers\BiometricController::class, 'applyMachineList'])->name('biometric.employees.machine-list.apply');
    Route::get('biometric/employees/machine-list/{token}/export', [App\Http\Controllers\BiometricController::class, 'exportMachineList'])->name('biometric.employees.machine-list.export');
    Route::post('biometric/employees/{id}/map', [App\Http\Controllers\BiometricController::class, 'mapEmployee'])->name('biometric.employees.map');
    Route::post('biometric/employees/bulk-map', [App\Http\Controllers\BiometricController::class, 'bulkMapEmployees'])->name('biometric.employees.bulk-map');


    Route::get('shifts/mark/{id}/{day}/{month}/{year}', [EmployeeShiftScheduleController::class, 'mark'])->name('shifts.mark');
    Route::get('shifts/export-all/{year}/{month}/{id}/{department}/{startDate}/{viewType}', [EmployeeShiftScheduleController::class, 'exportAllShift'])->name('shifts.export_all');

    Route::get('shifts/employee-shift-calendar', [EmployeeShiftScheduleController::class, 'employeeShiftCalendar'])->name('shifts.employee_shift_calendar');
    Route::post('shifts/bulk-shift', [EmployeeShiftScheduleController::class, 'bulkShift'])->name('shifts.bulk_shift');

    Route::group(['prefix' => 'shifts'], function () {
        Route::post('shifts-change/approve_request/{id}', [EmployeeShiftChangeRequestController::class, 'approveRequest'])->name('shifts-change.approve_request');
        Route::post('shifts-change/decline_request/{id}', [EmployeeShiftChangeRequestController::class, 'declineRequest'])->name('shifts-change.decline_request');
        Route::post('shifts-change/apply-quick-action', [EmployeeShiftChangeRequestController::class, 'applyQuickAction'])->name('shifts-change.apply_quick_action');
        Route::resource('shifts-change', EmployeeShiftChangeRequestController::class);
    });

    Route::resource('shifts', EmployeeShiftScheduleController::class);

    // Tickets

    // Ticket Custom Embed From






    Route::resource('time-log-weekly-report', TimelogWeeklyApprovalController::class);
    Route::get('weekly-pending-time-log-report', [TimelogWeeklyApprovalController::class,'pendingTimelogReportIndex'])->name('weekly-pending-time-log-report.report');



    Route::get('leave-report/leave-quota/export-all-leave-quota/{id}/{year}/{month}', [LeavesQuotaController::class, 'exportAllLeaveQuota'])->name('leave_quota.export_all_leave_quota');








    Route::resource('sticky-notes', StickyNoteController::class);

    Route::post('show-notifications', [NotificationController::class, 'showNotifications'])->name('show_notifications');









    Route::get('all-notifications', [NotificationController::class, 'all'])->name('all-notifications');
    Route::post('mark-read', [NotificationController::class, 'markRead'])->name('mark_single_notification_read');
    Route::post('mark_notification_read', [NotificationController::class, 'markAllRead'])->name('mark_notification_read');

    Route::resource('search', SearchController::class);

    // Remove in v 5.2.5
    Route::get('hide-webhook-url', [SettingsController::class, 'hideWebhookAlert'])->name('hideWebhookAlert');

    // Estimate Template

    Route::get('quickbooks/{hash}/callback', [QuickbookController::class, 'callback'])->name('quickbooks.callback');
    Route::get('quickbooks', [QuickbookController::class, 'index'])->name('quickbooks.index');

    // Estimate Request

    Route::post('gantt_link.task_update', [GanttLinkController::class, 'taskUpdateController'])->name('gantt_link.task_update');
    Route::resource('gantt_link', GanttLinkController::class);

    // Admin-only embedded pages for existing standalone PHP tools
    Route::get('identity', [App\Http\Controllers\LegacyController::class, 'identity'])->name('identity.index');

    Route::get('offer-letter', [App\Http\Controllers\LegacyController::class, 'offerLetter'])->name('offer-letter.index');

    // Offer letters for employees (Employees list / profile / Offer Letters page): checked, numbered, printed, kept.
    Route::get('offer-letters', [App\Http\Controllers\OfferLetterController::class, 'index'])->name('offer-letters.index');
    Route::get('offer-letters/check/{userId}', [App\Http\Controllers\OfferLetterController::class, 'check'])->name('offer-letters.check');
    Route::post('offer-letters/issue/{userId}', [App\Http\Controllers\OfferLetterController::class, 'issue'])->name('offer-letters.issue');
    Route::get('offer-letters/{id}', [App\Http\Controllers\OfferLetterController::class, 'show'])->whereNumber('id')->name('offer-letters.show');
    Route::get('offer-letters/{id}/view', [App\Http\Controllers\OfferLetterController::class, 'view'])->whereNumber('id')->name('offer-letters.view');
    Route::get('offer-letters/{id}/pdf', [App\Http\Controllers\OfferLetterController::class, 'pdf'])->whereNumber('id')->name('offer-letters.pdf');
    Route::post('offer-letters/{id}/cancel', [App\Http\Controllers\OfferLetterController::class, 'cancel'])->whereNumber('id')->name('offer-letters.cancel');

    // Letter Generator: offer / relieving letters typed into a form, drawn live (?type=offer|relieving).
    Route::get('letters/generate', [App\Http\Controllers\LetterGeneratorController::class, 'create'])->name('offer-letters.generate');
    Route::get('letters/generate/prefill/{userId}', [App\Http\Controllers\LetterGeneratorController::class, 'prefill'])->whereNumber('userId')->name('offer-letters.generate.prefill');
    Route::post('letters/generate/preview', [App\Http\Controllers\LetterGeneratorController::class, 'preview'])->name('offer-letters.generate.preview');
    Route::post('letters/generate', [App\Http\Controllers\LetterGeneratorController::class, 'store'])->name('offer-letters.generate.store');
    Route::post('letters/generate/payslip', [App\Http\Controllers\LetterGeneratorController::class, 'payslipPdf'])->name('offer-letters.generate.payslip');
    Route::get('letters/payslips/{id}/pdf', [App\Http\Controllers\LetterGeneratorController::class, 'generatedPayslip'])->whereNumber('id')->name('offer-letters.generated-payslip');
    // Issued letters: correct (Edit) or remove (Delete) after they were generated
    Route::get('letters/issued/{kind}/{id}/edit', [App\Http\Controllers\IssuedLetterController::class, 'edit'])->where('kind', 'offer|relieving')->whereNumber('id')->name('issued-letters.edit');
    Route::post('letters/issued/{kind}/{id}', [App\Http\Controllers\IssuedLetterController::class, 'update'])->where('kind', 'offer|relieving')->whereNumber('id')->name('issued-letters.update');
    Route::delete('letters/issued/{kind}/{id}', [App\Http\Controllers\IssuedLetterController::class, 'destroy'])->where('kind', 'offer|relieving|payslip')->whereNumber('id')->name('issued-letters.destroy');

    // Relieving cum experience letters: exited employees only (Exited Employees list), after clearances.
    Route::get('relieving-letters/check/{userId}', [App\Http\Controllers\RelievingLetterController::class, 'check'])->name('relieving-letters.check');
    Route::post('relieving-letters/issue/{userId}', [App\Http\Controllers\RelievingLetterController::class, 'issue'])->name('relieving-letters.issue');
    Route::get('relieving-letters/{id}', [App\Http\Controllers\RelievingLetterController::class, 'show'])->whereNumber('id')->name('relieving-letters.show');
    Route::get('relieving-letters/{id}/view', [App\Http\Controllers\RelievingLetterController::class, 'view'])->whereNumber('id')->name('relieving-letters.view');
    Route::get('relieving-letters/{id}/pdf', [App\Http\Controllers\RelievingLetterController::class, 'pdf'])->whereNumber('id')->name('relieving-letters.pdf');

    Route::get('probation-period-requests', [App\Http\Controllers\LegacyController::class, 'probationPeriodRequests'])->name('probation-requests.index');

    Route::get('employee-termination', [App\Http\Controllers\LegacyController::class, 'employeeTermination'])->name('employee-termination.index');

    Route::get('payslips/legacy', function () {
        ob_start();
        include base_path('payslips.php');
        return ob_get_clean();
    })->name('payslips.legacy');

    // The legacy PHP pages, served behind this login instead of straight off
    // /legacy/*.php, which asked for no authentication at all.
    Route::match(['get', 'post'], 'legacy/{page}', [App\Http\Controllers\LegacyPageController::class, 'show'])
        ->name('legacy.page');

    // What a month's payroll will cost, and issuing it in one run.
    Route::get('payroll-run', [App\Http\Controllers\PayrollRunController::class, 'index'])->name('payroll-run.index');
    Route::get('payroll-run/export', [App\Http\Controllers\PayrollRunController::class, 'export'])->name('payroll-run.export');
    Route::get('payroll-run/rows', [App\Http\Controllers\PayrollRunController::class, 'rowsChunk'])->name('payroll-run.rows');
    Route::get('payroll-run/lop-days/export', [App\Http\Controllers\PayrollRunController::class, 'lopSheetExport'])->name('payroll-run.lop-sheet');
    Route::post('payroll-run/lop-days', [App\Http\Controllers\PayrollRunController::class, 'lopUpload'])->name('payroll-run.lop-upload');
    Route::post('payroll-run/generate', [App\Http\Controllers\PayrollRunController::class, 'generate'])->name('payroll-run.generate');
    Route::post('payroll-run/component', [App\Http\Controllers\PayrollRunController::class, 'addComponent'])->name('payroll-run.component.add');
    Route::post('payroll-run/component/remove', [App\Http\Controllers\PayrollRunController::class, 'removeComponent'])->name('payroll-run.component.remove');
    Route::post('payroll-run/tds', [App\Http\Controllers\PayrollRunController::class, 'setTds'])->name('payroll-run.tds');
    Route::post('payroll-run/switch', [App\Http\Controllers\PayrollRunController::class, 'saveSwitch'])->name('payroll-run.switch');
    Route::post('payroll-run/row-switch', [App\Http\Controllers\PayrollRunController::class, 'rowSwitch'])->name('payroll-run.row-switch');
    Route::post('payroll-run/overtime', [App\Http\Controllers\PayrollRunController::class, 'calculateOvertime'])->name('payroll-run.overtime');
    Route::post('payroll-run/ot-bank', [App\Http\Controllers\PayrollRunController::class, 'otBankDecide'])->name('payroll-run.ot-bank');
    Route::post('payroll-run/ot-bank/adjust', [App\Http\Controllers\PayrollRunController::class, 'otBankAdjust'])->name('payroll-run.ot-bank.adjust');
    // Payroll -> OT Hours: everyone's overtime by month, used, encashed, held.
    // HR -> Salary Revisions: hikes, promotions, appraisal cycles; CFO -> CEO approval; letters.
    Route::get('salary-revisions', [App\Http\Controllers\SalaryRevisionController::class, 'index'])->name('salary-revisions.index');
    Route::get('salary-revisions/create', [App\Http\Controllers\SalaryRevisionController::class, 'create'])->name('salary-revisions.create');
    Route::post('salary-revisions', [App\Http\Controllers\SalaryRevisionController::class, 'store'])->name('salary-revisions.store');
    Route::get('salary-revisions/rows', [App\Http\Controllers\SalaryRevisionController::class, 'rows'])->name('salary-revisions.rows');
    Route::get('salary-revisions/applies', [App\Http\Controllers\SalaryRevisionController::class, 'applies'])->name('salary-revisions.applies');
    Route::get('salary-revisions/template', [App\Http\Controllers\SalaryRevisionController::class, 'template'])->name('salary-revisions.template');
    Route::post('salary-revisions/import', [App\Http\Controllers\SalaryRevisionController::class, 'import'])->name('salary-revisions.import');
    Route::match(['get', 'post'], 'salary-revisions/settings', [App\Http\Controllers\SalaryRevisionController::class, 'settings'])->name('salary-revisions.settings');
    Route::get('salary-revisions/letter/{id}', [App\Http\Controllers\SalaryRevisionController::class, 'letter'])->name('salary-revisions.letter');
    Route::get('salary-revisions/{id}', [App\Http\Controllers\SalaryRevisionController::class, 'show'])->whereNumber('id')->name('salary-revisions.show');
    Route::get('salary-revisions/{id}/edit', [App\Http\Controllers\SalaryRevisionController::class, 'edit'])->whereNumber('id')->name('salary-revisions.edit');
    Route::post('salary-revisions/{id}/action', [App\Http\Controllers\SalaryRevisionController::class, 'action'])->whereNumber('id')->name('salary-revisions.action');
    Route::get('salary-revisions/{id}/letters', [App\Http\Controllers\SalaryRevisionController::class, 'letters'])->whereNumber('id')->name('salary-revisions.letters');
    Route::get('ot-hours', [App\Http\Controllers\OtHoursController::class, 'index'])->name('ot-hours.index');
    Route::get('ot-hours/days', [App\Http\Controllers\OtHoursController::class, 'days'])->name('ot-hours.days');
    // Past OT (before go-live): by month on the employee's OT Bank tab, or imported for everybody.
    Route::get('ot-past/year', [App\Http\Controllers\OtPastController::class, 'year'])->name('ot-past.year');
    Route::post('ot-past/year', [App\Http\Controllers\OtPastController::class, 'saveYear'])->name('ot-past.year.save');
    Route::post('ot-past/day', [App\Http\Controllers\OtPastController::class, 'saveDay'])->name('ot-past.day');
    Route::post('ot-past/delete', [App\Http\Controllers\OtPastController::class, 'destroy'])->name('ot-past.delete');
    Route::get('ot-past/import/template', [App\Http\Controllers\OtPastController::class, 'template'])->name('ot-past.import.template');
    Route::post('ot-past/import/preview', [App\Http\Controllers\OtPastController::class, 'importPreview'])->name('ot-past.import.preview');
    Route::post('ot-past/import/run', [App\Http\Controllers\OtPastController::class, 'importRun'])->name('ot-past.import.run');
    // Pay that sits outside the standard salary: overtime, bonuses, advances.
    Route::get('pay-elements', [App\Http\Controllers\PayElementsController::class, 'index'])->name('pay-elements.index');
    Route::post('pay-elements/type', [App\Http\Controllers\PayElementsController::class, 'storeType'])->name('pay-elements.type.store');
    Route::post('pay-elements/type/toggle', [App\Http\Controllers\PayElementsController::class, 'toggleType'])->name('pay-elements.type.toggle');
    Route::post('pay-elements/assign', [App\Http\Controllers\PayElementsController::class, 'storeElements'])->name('pay-elements.assign');
    Route::post('pay-elements/remove', [App\Http\Controllers\PayElementsController::class, 'removeElement'])->name('pay-elements.remove');
    Route::post('pay-elements/arrangement', [App\Http\Controllers\PayElementsController::class, 'storeArrangement'])->name('pay-elements.arrangement.store');
    Route::post('pay-elements/arrangement/cancel', [App\Http\Controllers\PayElementsController::class, 'cancelArrangement'])->name('pay-elements.arrangement.cancel');
    Route::post('pay-elements/rule', [App\Http\Controllers\PayElementsController::class, 'storeRule'])->name('pay-elements.rule.store');
    Route::post('pay-elements/rule/stop', [App\Http\Controllers\PayElementsController::class, 'stopRule'])->name('pay-elements.rule.stop');
    Route::post('pay-elements/group', [App\Http\Controllers\PayElementsController::class, 'storeGroup'])->name('pay-elements.group.store');
    Route::post('pay-elements/group/delete', [App\Http\Controllers\PayElementsController::class, 'destroyGroup'])->name('pay-elements.group.delete');
    // An employee's own payslips: the list, the slip, and a PDF of it. Every
    // one of these is scoped to the person signed in by the controller.
    Route::get('my-payslips', [App\Http\Controllers\MyPayslipsController::class, 'index'])->name('my-payslips.index');
    Route::get('my-payslips/{id}', [App\Http\Controllers\MyPayslipsController::class, 'show'])->name('my-payslips.show');
    Route::get('my-payslips/{id}/pdf', [App\Http\Controllers\MyPayslipsController::class, 'pdf'])->name('my-payslips.pdf');
    Route::get('my-form-16', [App\Http\Controllers\MyPayslipsController::class, 'formSixteen'])->name('my-payslips.form-16');
    // A reporting manager's team (the people who report to them)
    Route::get('my-team/attendance', [App\Http\Controllers\MyTeamController::class, 'attendance'])->name('my-team.attendance');
    // The record of what a month actually paid, from the payslips themselves.
    Route::get('payroll-register', [App\Http\Controllers\PayrollRegisterController::class, 'index'])->name('payroll-register.index');
    Route::get('payroll-register/export', [App\Http\Controllers\PayrollRegisterController::class, 'export'])->name('payroll-register.export');
    // Where the money went, over any stretch of dates, with every card openable.
    Route::get('payroll-dashboard', [App\Http\Controllers\PayrollDashboardController::class, 'index'])->name('payroll-dashboard.index');
    Route::get('payroll-dashboard/breakdown', [App\Http\Controllers\PayrollDashboardController::class, 'breakdown'])->name('payroll-dashboard.breakdown');
    // Filling in salary and statutory details for everyone from a spreadsheet.
    Route::get('employee-import', [App\Http\Controllers\EmployeeImportController::class, 'index'])->name('employee-import.index');
    Route::get('employee-import/template', [App\Http\Controllers\EmployeeImportController::class, 'template'])->name('employee-import.template');
    Route::post('employee-import/preview', [App\Http\Controllers\EmployeeImportController::class, 'preview'])->name('employee-import.preview');
    Route::post('employee-import/apply', [App\Http\Controllers\EmployeeImportController::class, 'apply'])->name('employee-import.apply');
    Route::get('employee-import/discard', [App\Http\Controllers\EmployeeImportController::class, 'discard'])->name('employee-import.discard');
    // A pay period's payslips from a spreadsheet (simple or detailed), generated on confirmation.
    Route::get('payroll-import', [App\Http\Controllers\PayrollImportController::class, 'index'])->name('payroll-import.index');
    Route::get('payroll-import/download', [App\Http\Controllers\PayrollImportController::class, 'download'])->name('payroll-import.download');
    Route::get('payroll-import/sample-download', [App\Http\Controllers\PayrollImportController::class, 'sample'])->name('payroll-import.sample-download');
    Route::post('payroll-import/preview', [App\Http\Controllers\PayrollImportController::class, 'preview'])->name('payroll-import.preview');
    Route::post('payroll-import/apply', [App\Http\Controllers\PayrollImportController::class, 'apply'])->name('payroll-import.apply');
    Route::get('payroll-import/history', [App\Http\Controllers\PayrollImportHistoryController::class, 'list'])->name('payroll-import.history');   // import history
    Route::get('payroll-import/history/{id}', [App\Http\Controllers\PayrollImportHistoryController::class, 'show'])->whereNumber('id')->name('payroll-import.history.show');
    Route::get('payroll-import/history/{id}/download', [App\Http\Controllers\PayrollImportHistoryController::class, 'uploadedSheet'])->whereNumber('id')->name('payroll-import.history.download');
    Route::post('payroll-import/discard', [App\Http\Controllers\PayrollImportController::class, 'discard'])->name('payroll-import.discard');
    // A pay period's attendance from a spreadsheet, until payroll for it is generated.
    Route::get('attendance-import', [App\Http\Controllers\AttendanceImportController::class, 'index'])->name('attendance-import.index');
    Route::get('attendance-import/download', [App\Http\Controllers\AttendanceImportController::class, 'download'])->name('attendance-import.download');
    Route::get('attendance-import/sample-download', [App\Http\Controllers\AttendanceImportController::class, 'sample'])->name('attendance-import.sample-download');
    Route::post('attendance-import/preview', [App\Http\Controllers\AttendanceImportController::class, 'preview'])->name('attendance-import.preview');
    Route::post('attendance-import/apply', [App\Http\Controllers\AttendanceImportController::class, 'apply'])->name('attendance-import.apply');
    Route::post('attendance-import/discard', [App\Http\Controllers\AttendanceImportController::class, 'discard'])->name('attendance-import.discard');
    Route::get('attendance-import/uploads', [App\Http\Controllers\AttendanceUploadHistoryController::class, 'list'])->name('attendance-import.uploads');   // upload history
    Route::get('attendance-import/uploads/{id}/download', [App\Http\Controllers\AttendanceUploadHistoryController::class, 'uploadedSheet'])->whereNumber('id')->name('attendance-import.uploads.download');
    Route::get('attendance-import/uploads/{id}', [App\Http\Controllers\AttendanceImportController::class, 'show'])->whereNumber('id')->name('attendance-import.show');
    // Income tax: worked out rather than typed in, and Form 16.
    Route::get('income-tax', [App\Http\Controllers\IncomeTaxController::class, 'index'])->name('income-tax.index');
    Route::get('income-tax/workings', [App\Http\Controllers\IncomeTaxController::class, 'workings'])->name('income-tax.workings');
    Route::post('income-tax/declaration', [App\Http\Controllers\IncomeTaxController::class, 'storeDeclaration'])->name('income-tax.declaration');
    Route::post('income-tax/apply', [App\Http\Controllers\IncomeTaxController::class, 'apply'])->name('income-tax.apply');
    Route::post('income-tax/rates', [App\Http\Controllers\IncomeTaxController::class, 'saveRates'])->name('income-tax.rates');
    Route::get('income-tax/form-16', [App\Http\Controllers\IncomeTaxController::class, 'formSixteen'])->name('income-tax.form-16');
    // The monthly filings: provident fund, employee insurance, professional tax.
    Route::get('statutory-returns', [App\Http\Controllers\StatutoryReturnsController::class, 'index'])->name('statutory-returns.index');
    Route::get('statutory-returns/pf', [App\Http\Controllers\StatutoryReturnsController::class, 'providentFund'])->name('statutory-returns.pf');
    Route::get('statutory-returns/sheet', [App\Http\Controllers\StatutoryReturnsController::class, 'spreadsheet'])->name('statutory-returns.spreadsheet');
    Route::get('statutory-returns/bundle', [App\Http\Controllers\StatutoryReturnsController::class, 'bundle'])->name('statutory-returns.bundle');
    Route::get('payroll-dashboard/table', [App\Http\Controllers\PayrollDashboardController::class, 'table'])->name('payroll-dashboard.table');
    // What is owed when somebody leaves.
    // One employee's attendance for one salary period, as payroll counts it.
    Route::get('payroll/attendance/{userId}', [App\Http\Controllers\PayrollAttendanceController::class, 'show'])->name('payroll.attendance');
    Route::get('settlements', [App\Http\Controllers\SettlementController::class, 'index'])->name('settlements.index');
    Route::get('settlements/draft', [App\Http\Controllers\SettlementController::class, 'draft'])->name('settlements.draft');
    Route::post('settlements', [App\Http\Controllers\SettlementController::class, 'store'])->name('settlements.store');
    Route::post('settlements/agree', [App\Http\Controllers\SettlementController::class, 'agree'])->name('settlements.agree');
    Route::post('settlements/paid', [App\Http\Controllers\SettlementController::class, 'markPaid'])->name('settlements.paid');
    Route::post('settlements/cancel', [App\Http\Controllers\SettlementController::class, 'cancel'])->name('settlements.cancel');
    Route::get('settlements/statement', [App\Http\Controllers\SettlementController::class, 'statement'])->name('settlements.statement');

    Route::get('payslips/generated', [App\Http\Controllers\PayslipListController::class, 'index'])->name('payslips.generated');
    Route::get('payslips/generated/{id}/pdf', [App\Http\Controllers\PayslipListController::class, 'pdf'])->name('payslips.generated.pdf');
    Route::post('payslips/generated/email', [App\Http\Controllers\PayslipListController::class, 'email'])->name('payslips.generated.email');
    Route::post('payslips/generated/approve', [App\Http\Controllers\PayslipListController::class, 'approve'])->name('payslips.generated.approve');
    Route::post('payslips/generated/mark-paid', [App\Http\Controllers\PayslipListController::class, 'markPaid'])->name('payslips.generated.paid');
    Route::post('payslips/generated/{id}/revoke', [App\Http\Controllers\PayslipListController::class, 'revoke'])->name('payslips.generated.revoke');
    Route::post('payslips/generated/bulk-delete', [App\Http\Controllers\PayslipListController::class, 'bulkDestroy'])->name('payslips.generated.bulk-delete');
    Route::post('payslips/generated/{id}/delete', [App\Http\Controllers\PayslipListController::class, 'destroy'])->name('payslips.generated.delete');
    Route::get('payslips', [App\Http\Controllers\LegacyController::class, 'payslips'])->name('payslips.index');

    Route::get('payslip-entry', [App\Http\Controllers\LegacyController::class, 'payslipEntry'])->name('payslip-entry.index');

    Route::get('leave-management', [App\Http\Controllers\LegacyController::class, 'leaveManagement'])->name('leave-management.index');
    Route::get('leave-year-end', [App\Http\Controllers\LeaveYearEndController::class, 'index'])->name('leave-year-end.index');
    Route::post('leave-year-end/apply', [App\Http\Controllers\LeaveYearEndController::class, 'apply'])->name('leave-year-end.apply');
});



