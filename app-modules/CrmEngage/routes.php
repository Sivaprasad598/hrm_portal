<?php

use AppModules\CrmEngage\Http\Controllers\AccountHubController;
use AppModules\CrmEngage\Http\Controllers\ContactController;
use AppModules\CrmEngage\Http\Controllers\DashboardController;
use AppModules\CrmEngage\Http\Controllers\EmpanelmentController;
use AppModules\CrmEngage\Http\Controllers\LeadToolsController;
use AppModules\CrmEngage\Http\Controllers\MyDayController;
use AppModules\CrmEngage\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('account/crm')->name('crm.')->group(function () {
    // Sales -> My Day
    Route::get('my-day', [MyDayController::class, 'index'])->name('my-day');
    Route::post('my-day/snooze', [MyDayController::class, 'snooze'])->name('my-day.snooze');

    // one-click contact (call / WhatsApp / email with a template) and the quick call log
    Route::get('contact/{type}/{id}', [ContactController::class, 'show'])->where('type', 'lead|account')->whereNumber('id')->name('contact');
    Route::get('quick-log/{type}/{id}', [ContactController::class, 'logForm'])->where('type', 'lead|account')->whereNumber('id')->name('quick-log');
    Route::post('quick-log/{type}/{id}', [ContactController::class, 'log'])->where('type', 'lead|account')->whereNumber('id')->name('quick-log.store');

    // message templates (CRM Settings)
    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('templates/create', [TemplateController::class, 'create'])->name('templates.create');
    Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::get('templates/{template}/edit', [TemplateController::class, 'edit'])->whereNumber('template')->name('templates.edit');
    Route::put('templates/{template}', [TemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
    Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');

    // lead tools: saved views, merge
    Route::post('views', [LeadToolsController::class, 'saveView'])->name('views.store');
    Route::delete('views/{view}', [LeadToolsController::class, 'deleteView'])->whereNumber('view')->name('views.destroy');
    Route::get('leads/{lead}/merge', [LeadToolsController::class, 'mergeForm'])->whereNumber('lead')->name('leads.merge.form');
    Route::post('leads/{lead}/merge', [LeadToolsController::class, 'merge'])->whereNumber('lead')->name('leads.merge');

    // dashboards and targets
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('targets', [DashboardController::class, 'targets'])->name('targets');
    Route::post('targets', [DashboardController::class, 'saveTargets'])->name('targets.save');
    Route::post('targets/rates', [DashboardController::class, 'saveRates'])->name('targets.rates');
    Route::post('targets/rates/today', [DashboardController::class, 'ratesToday'])->name('targets.rates.today');

    // Company 360, account groups
    Route::get('accounts/{client}/360', [AccountHubController::class, 'show'])->whereNumber('client')->name('accounts.360');
    Route::post('accounts/{client}/group', [AccountHubController::class, 'setGroup'])->whereNumber('client')->name('accounts.group');
    Route::get('account-groups', [AccountHubController::class, 'groups'])->name('groups.index');
    Route::get('account-groups/create', [AccountHubController::class, 'groupForm'])->name('groups.create');
    Route::get('account-groups/{group}/edit', [AccountHubController::class, 'groupForm'])->whereNumber('group')->name('groups.edit');
    Route::post('account-groups', [AccountHubController::class, 'saveGroup'])->name('groups.store');
    Route::put('account-groups/{group}', [AccountHubController::class, 'saveGroup'])->whereNumber('group')->name('groups.update');
    Route::delete('account-groups/{group}', [AccountHubController::class, 'deleteGroup'])->whereNumber('group')->name('groups.destroy');

    // vendor empanelment register
    Route::get('empanelment', [EmpanelmentController::class, 'index'])->name('empanelment.index');
    Route::get('empanelment/create', [EmpanelmentController::class, 'create'])->name('empanelment.create');
    Route::post('empanelment', [EmpanelmentController::class, 'store'])->name('empanelment.store');
    Route::get('empanelment/{id}', [EmpanelmentController::class, 'show'])->whereNumber('id')->name('empanelment.show');
    Route::get('empanelment/{id}/edit', [EmpanelmentController::class, 'edit'])->whereNumber('id')->name('empanelment.edit');
    Route::put('empanelment/{id}', [EmpanelmentController::class, 'update'])->whereNumber('id')->name('empanelment.update');
    Route::get('empanelment/{id}/status', [EmpanelmentController::class, 'statusForm'])->whereNumber('id')->name('empanelment.status.form');
    Route::post('empanelment/{id}/status', [EmpanelmentController::class, 'status'])->whereNumber('id')->name('empanelment.status');
    Route::delete('empanelment/{id}', [EmpanelmentController::class, 'destroy'])->whereNumber('id')->name('empanelment.destroy');
});

// Field sales in the employee mobile app: /api/mobile/v1/crm/... (the app's sign-in and answer shape)
Route::prefix('api/mobile/v1/crm')->middleware(['api', 'mobile.api', 'auth:sanctum', 'mobile.employee'])->group(function () {
    $c = \AppModules\CrmEngage\Http\Controllers\Api\CrmMobileController::class;
    Route::get('my-day', [$c, 'myDay']);
    Route::get('options', [$c, 'options']);
    Route::get('leads', [$c, 'leads']);
    Route::post('leads', [$c, 'storeLead']);
    Route::get('leads/{lead}', [$c, 'lead'])->whereNumber('lead');
    Route::post('leads/{lead}/activities', [$c, 'logActivity'])->whereNumber('lead');
    Route::post('leads/{lead}/snooze', [$c, 'snooze'])->whereNumber('lead');
});
