<?php

namespace AppModules\Shifts;

use App\Models\EmployeeShift;
use App\Models\EmployeeShiftSchedule;
use App\Services\Attendance\ShiftHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * My Shifts, shift change requests (approved in steps, as leave), the log of shift changes, and the early /
 * not-logged-in alerts (2026-12-19). The shifts themselves stay with App\Services\Attendance (ShiftAssignments,
 * ShiftResolver, ShiftHistory).
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views/shifts', 'shifts');
        View::addLocation(__DIR__ . '/views');   // the bell: notifications/all/shift_notice

        if ($this->app->runningInConsole()) {
            $this->commands([Console\ShiftAlertsCommand::class]);
        }

        // early arrivals, not logged in, requests nobody decided: the bell only
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('shifts:alerts')->everyFiveMinutes()->withoutOverlapping(15);
        });

        // the past keeps the shift as it was; a change of one day is logged (assignments and the bulk roster log themselves)
        EmployeeShift::updated(fn ($shift) => rescue(fn () => ShiftHistory::shiftEdited($shift)));
        EmployeeShiftSchedule::created(fn ($r) => rescue(fn () => $this->logDay($r, $this->usual($r), (int) $r->employee_shift_id)));
        EmployeeShiftSchedule::deleted(fn ($r) => rescue(fn () => $this->logDay($r, (int) $r->employee_shift_id, $this->usual($r))));
        EmployeeShiftSchedule::updated(function ($r) {
            if ($r->wasChanged('employee_shift_id')) {
                rescue(fn () => $this->logDay($r, (int) $r->getRawOriginal('employee_shift_id'), (int) $r->employee_shift_id));
            }
        });
    }

    private function usual(EmployeeShiftSchedule $row): ?int
    {
        return ShiftHistory::usualShiftId((int) $row->user_id, Carbon::parse($row->date)->toDateString());
    }

    private function logDay(EmployeeShiftSchedule $row, ?int $was, ?int $now): void
    {
        $day = Carbon::parse($row->date)->toDateString();
        ShiftHistory::log((int) $row->user_id, $day, $day, $was, $now, user() ? 'roster' : 'rotation', user()?->id, $row->remarks);
    }
}
