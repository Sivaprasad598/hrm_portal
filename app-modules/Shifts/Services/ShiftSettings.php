<?php

namespace AppModules\Shifts\Services;

use App\Services\Leaves\LeaveApprovals;
use Illuminate\Support\Facades\DB;

/** Attendance Settings -> Shift Requests & Alerts (one row a company). */
class ShiftSettings
{
    public static function get(): object
    {
        return DB::table('shift_settings')->where('company_id', company()?->id)->first() ?? (object) ['approval_levels' => '["manager","hr"]',
            'escalate_after_days' => 2, 'early_on' => 1, 'early_minutes' => 30, 'late_on' => 1, 'late_minutes' => 30];
    }

    /** The ticked steps in order; a manager's own request goes to the CEO, as for leave. @return string[] */
    public static function chain(): array
    {
        $ticked = json_decode((string) self::get()->approval_levels, true) ?: [];

        if (in_array('manager', $ticked, true)) {
            $ticked[] = 'ceo';
        }

        return array_values(array_filter(array_keys(LeaveApprovals::STEPS), fn ($s) => in_array($s, $ticked, true))) ?: ['hr'];
    }

    public static function employeesMayAsk(): bool
    {
        return (bool) DB::table('attendance_settings')->where('company_id', company()?->id)->value('allow_shift_change');
    }
}
