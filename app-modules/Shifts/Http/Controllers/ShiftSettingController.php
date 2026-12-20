<?php

namespace AppModules\Shifts\Http\Controllers;

use App\Helper\Reply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Attendance Settings -> Shift Requests & Alerts. */
class ShiftSettingController extends ShiftsBaseController
{
    public function save(Request $request)
    {
        abort_403(user()->permission('manage_attendance_setting') !== 'all');

        $levels = array_values(array_intersect(['manager', 'department_head', 'hr'], (array) $request->levels));

        if (!$levels) {
            return Reply::error(__('Tick at least one approval step.'));
        }

        $minutes = fn ($v) => max(5, min(240, (int) $v));

        DB::table('shift_settings')->updateOrInsert(['company_id' => company()->id], [
            'approval_levels' => json_encode($levels), 'escalate_after_days' => max(0, min(30, (int) $request->escalate_after_days)),
            'early_on' => $request->boolean('early_on'), 'early_minutes' => $minutes($request->early_minutes),
            'late_on' => $request->boolean('late_on'), 'late_minutes' => $minutes($request->late_minutes), 'updated_at' => now(),
        ]);
        // the same switch as on the Attendance tab
        DB::table('attendance_settings')->where('company_id', company()->id)->update(['allow_shift_change' => $request->boolean('allow_shift_change') ? 1 : 0]);
        cache()->forget('attendance_setting');
        session()->forget('attendance_setting');

        return Reply::success(__('Saved.'));
    }
}
