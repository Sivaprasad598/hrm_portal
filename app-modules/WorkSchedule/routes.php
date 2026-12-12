<?php

use AppModules\WorkSchedule\Http\Controllers\MapController;
use AppModules\WorkSchedule\Http\Controllers\ScheduleController;
use AppModules\WorkSchedule\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

// Work -> Schedule & Map (project tracker phases 3 and 4): forecasts, Gantt, baselines and the progress map.
Route::middleware(['web', 'auth'])->prefix('account/work-schedule')->name('work-schedule.')->group(function () {
    Route::get('/', [ScheduleController::class, 'index'])->name('index');
    Route::get('{project}', [ScheduleController::class, 'show'])->whereNumber('project')->name('show');

    // alerts, leave impact and suggested people (TeamController, added 2026-12-12)
    Route::get('alerts', [TeamController::class, 'alerts'])->name('alerts');
    Route::post('alerts/seen', [TeamController::class, 'seen'])->name('alerts.seen');
    Route::post('alerts/send', [TeamController::class, 'send'])->name('alerts.send');
    Route::get('{project}/suggest/{task}', [TeamController::class, 'suggest'])->whereNumber(['project', 'task'])->name('suggest');
    Route::post('{project}/suggest/{task}', [TeamController::class, 'assign'])->whereNumber(['project', 'task'])->name('assign');

    Route::get('{project}/baselines/create', [ScheduleController::class, 'baselineCreate'])->whereNumber('project')->name('baselines.create');
    Route::post('{project}/baselines', [ScheduleController::class, 'baselineStore'])->whereNumber('project')->name('baselines.store');
    Route::delete('{project}/baselines/{baseline}', [ScheduleController::class, 'baselineDestroy'])->whereNumber(['project', 'baseline'])->name('baselines.destroy');

    Route::get('{project}/layers/create', [MapController::class, 'create'])->whereNumber('project')->name('layers.create');
    Route::post('{project}/layers', [MapController::class, 'store'])->whereNumber('project')->name('layers.store');
    Route::get('{project}/layers/{layer}/edit', [MapController::class, 'edit'])->whereNumber(['project', 'layer'])->name('layers.edit');
    Route::post('{project}/layers/{layer}', [MapController::class, 'update'])->whereNumber(['project', 'layer'])->name('layers.update');
    Route::delete('{project}/layers/{layer}', [MapController::class, 'destroy'])->whereNumber(['project', 'layer'])->name('layers.destroy');
});
