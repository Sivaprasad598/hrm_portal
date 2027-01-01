<?php

namespace AppModules\Shifts\Http\Controllers;

use App\Services\Attendance\ShiftHistory;
use AppModules\Shifts\Services\ShiftMonth;
use AppModules\Shifts\Services\ShiftRequests;
use AppModules\Shifts\Services\ShiftSettings;
use Illuminate\Http\Request;

/** Asking for another shift, from My Attendance. */
class MyShiftsController extends ShiftsBaseController
{
    public function create(Request $request)
    {
        abort_403(!ShiftSettings::employeesMayAsk());

        $this->shifts = ShiftMonth::shifts();
        $this->today = ShiftHistory::today()->toDateString();
        $this->date = ($date = $this->day($request->date)) && $date >= $this->today ? $date : null;
        $this->usualId = ShiftHistory::usualShiftId((int) user()->id, $this->today);

        // the usual shift's days off, shown lighter (0 = Sunday, as in JavaScript)
        $usual = $this->shifts->firstWhere('id', $this->usualId);
        $open = $usual ? array_map('intval', json_decode((string) $usual->office_open_days, true) ?: []) : [];
        $this->offWeekdays = $open ? array_values(array_diff(range(0, 6), array_map(fn ($d) => $d % 7, $open))) : [];

        // the branch's week offs (every-week days) where it has them (Settings > Branch Attendance)
        $rule = \App\Services\Attendance\BranchCalendar::keepsOwnWeek($usual) ? null : \App\Services\Attendance\BranchCalendar::weekRuleOn((int) user()->id, $this->today);

        if ($rule !== null) {
            $this->offWeekdays = array_values(array_map(fn ($d) => (int) $d % 7, array_keys(array_filter($rule, fn ($v) => $v === 'all'))));
        }

        return $this->panel('shifts::request-form', 'Request shift change');
    }

    public function store(Request $request)
    {
        return $this->attempt(function () use ($request) {
            $kind = array_key_exists((string) $request->kind, ShiftRequests::KINDS) ? $request->kind : 'days';
            $dates = array_values(array_filter(array_map(fn ($d) => $this->day(trim($d)), explode(',', (string) $request->dates))));
            ShiftRequests::submit(user(), $kind, $dates, $this->day($request->date_from), $this->day($request->date_to), (int) $request->employee_shift_id, $request->reason);

            return 'Request sent.';
        });
    }

    public function withdraw($id)
    {
        $request = ShiftRequests::find((int) $id);
        abort_if(!$request || (int) $request->user_id !== (int) user()->id, 404);

        return $this->attempt(function () use ($request) {
            ShiftRequests::withdraw($request);

            return 'Request withdrawn.';
        });
    }
}
