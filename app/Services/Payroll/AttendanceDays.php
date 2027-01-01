<?php

namespace App\Services\Payroll;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How many days of a pay period an employee is paid for.
 *
 * Working Days is every day of the period that has happened; Days Present is
 * the paid ones — worked (half for a half day), week-offs, holidays and paid
 * leave. Absence, LOP leave and days outside employment earn nothing, so
 * unpaid days are simply Working − Present.
 *
 * The period is any stretch of dates, so a cycle running the 21st to the 20th
 * counts exactly like a calendar month. This is the same counting the payslip
 * generator does; both read it from here so an estimate and the payslip that
 * follows can never disagree.
 */
class AttendanceDays
{

    public function __construct(protected ?string $timezone = null)
    {
        $this->timezone = $timezone ?: (DB::table('companies')->value('timezone') ?: 'Asia/Kolkata');
    }

    /**
     * A calendar month, for callers that think in months.
     *
     * @return array{working_days: int, days_present: float, breakdown: array<string, float>}
     */
    public function forMonth(int $userId, int $month, int $year): array
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0, $this->timezone);

        return $this->forRange($userId, $start, $start->copy()->endOfMonth());
    }

    /**
     * @return array{working_days: int, days_present: float, breakdown: array<string, float>, days: array<int, array>}
     *
     * "days" is the same count day by day: what each date was taken as, the
     * share of a day it was paid for, the shift, and the first and last punch.
     * The attendance screens explain a payslip from it, so what they show is
     * exactly what was counted.
     */
    /** Rows loaded ahead for many employees at once (preload()), for one range. */
    protected ?array $pre = null;

    /** Half-day-for-lates settings per company, read once per instance */
    protected array $lateSettings = [];

    /**
     * Load what forRange() reads, for many employees at once: the payroll run
     * counts every employee in turn, and one query per table beats one per
     * employee per table. forRange() for a preloaded employee and the same
     * range reads from here; anything else is read as before.
     *
     * @param  int[] $userIds
     */
    public function preload(array $userIds, Carbon $from, Carbon $to): void
    {
        $tz = $this->timezone;
        $from = $from->copy()->setTimezone($tz)->startOfDay();
        $to = $to->copy()->setTimezone($tz)->startOfDay();
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        // employment periods too (payableDays), one query for everybody
        \App\Services\Employment\EmploymentPeriods::preload($userIds);

        if (!$userIds) {
            return;
        }

        $pre = ['range' => $from->toDateString() . '|' . $to->toDateString(), 'users' => array_flip($userIds)];

        $pre['employees'] = DB::table('employee_details')->whereIn('user_id', $userIds)
            ->get(['user_id', 'joining_date', 'last_date', 'company_id', 'department_id', 'designation_id', 'employment_type'])->keyBy('user_id')->all();
        $pre['flags'] = DB::table('employee_details as ed')->leftJoin('teams as t', 't.id', '=', 'ed.department_id')
            ->whereIn('ed.user_id', $userIds)->get(['ed.user_id', 'ed.attendance_exempt', 't.consider_attendance_hours'])
            ->keyBy('user_id')->all();
        $pre['leaves'] = DB::table('leaves')->whereIn('user_id', $userIds)->where('status', 'approved')
            ->whereBetween('leave_date', [$from->toDateString(), $to->toDateString()])
            ->get(['user_id', 'leave_date', 'duration', 'leave_type_id'])->groupBy('user_id')->all();
        $pre['attendances'] = DB::table('attendances')->whereIn('user_id', $userIds)
            ->whereBetween('clock_in_time', [$from->copy()->subDay()->startOfDay()->utc(), $to->copy()->addDay()->endOfDay()->utc()])
            ->get(['user_id', 'clock_in_time', 'clock_out_time'])->groupBy('user_id')->all();
        $pre['permissions'] = \AppModules\TimePermissions\Services\PermissionTime::forUsers($userIds, $from->toDateString(), $to->toDateString(), $tz);

        foreach (collect($pre['employees'])->groupBy('company_id') as $companyId => $rows) {
            \App\Services\Attendance\ShiftResolver::shared($companyId ?: null)->preload($rows->pluck('user_id')->all());
        }

        $this->pre = $pre;
    }

    /** The preloaded rows of one kind for this employee and range, or null to read them as usual. */
    protected function preloaded(string $kind, int $userId, Carbon $from, Carbon $to)
    {
        if (!$this->pre || !isset($this->pre['users'][$userId])
            || $this->pre['range'] !== $from->toDateString() . '|' . $to->toDateString()) {
            return null;
        }

        return $this->pre[$kind][$userId] ?? ($kind === 'leaves' || $kind === 'attendances' ? collect() : false);
    }

    public function forRange(int $userId, Carbon $from, Carbon $to): array
    {
        $tz = $this->timezone;
        $from = $from->copy()->setTimezone($tz)->startOfDay();
        $to = $to->copy()->setTimezone($tz)->startOfDay();
        // Dates as 'Y-m-d' keys ('Y-m-d' strings compare like the dates): the list for
        // a range is made once and used for every employee, instead of walking the
        // range with date objects twice per employee.
        $todayKey = Carbon::now($tz)->toDateString();
        $dateKeys = $this->dateKeys($from, $to);

        $employee = $this->preloaded('employees', $userId, $from, $to);
        $employee = $employee === null
            ? DB::table('employee_details')->where('user_id', $userId)->first(['joining_date', 'last_date', 'company_id', 'department_id', 'designation_id', 'employment_type'])
            : ($employee ?: null);
        $joinedOn = $employee?->joining_date ? substr((string) $employee->joining_date, 0, 10) : null;
        $leftOn = $employee?->last_date ? substr((string) $employee->last_date, 0, 10) : null;

        // The shift that applied each day - the roster, the employee's own
        // assignment, or the company default (ShiftResolver) - which decides
        // whether the day is worked (its working days), how long counts as a
        // full day, and which hours belong to the day for an overnight shift.
        $resolver = \App\Services\Attendance\ShiftResolver::shared($employee?->company_id);
        $holidays = $this->holidays($employee?->company_id, $from, $to, $employee, $userId);
        $leaveByDay = $this->leave($userId, $from, $to);
        // approved permissions (short time off): that time counts as worked
        $permissions = $this->preloaded('permissions', $userId, $from, $to);
        $permissions = $permissions === null
            ? (\AppModules\TimePermissions\Services\PermissionTime::forUsers([$userId], $from->toDateString(), $to->toDateString(), $tz)[$userId] ?? []) : ($permissions ?: []);
        $shiftByDay = [];

        foreach ($dateKeys as $key) {
            $shiftByDay[$key] = $resolver->shiftOn($userId, $key);
        }

        $worked = $this->workedSeconds($userId, $from, $to, $tz, $shiftByDay, $resolver);

        // Someone who left and rejoined: the days between their employments are
        // not employed, and days of an earlier employment already paid in its
        // final settlement are not paid again. Null for one employment only.
        $payable = app(\App\Services\Employment\EmploymentPeriods::class)
            ->payableDays($userId, $from->toDateString(), $to->toDateString());

        $breakdown = ['worked' => 0.0, 'week_off' => 0, 'holiday' => 0, 'paid_leave' => 0.0,
            'lop_leave' => 0.0, 'absent' => 0.0, 'not_employed' => 0,
            'late_marks' => 0, 'late_half_days' => 0, 'late_deduction' => 0.0,
            'ot_weekday_hours' => 0.0, 'ot_weekend_hours' => 0.0, 'ot_holiday_hours' => 0.0];
        $workingDays = 0;
        $daysPresent = 0.0;
        $days = [];

        // Working Hours & OT (WorkRules), for the days it applies to. Somebody
        // attendance-exempt is paid in full but for leave; a department that
        // does not consider hours takes any punch as a full day.
        $rules = \App\Services\Attendance\WorkRules::forCompany($employee?->company_id, $tz);
        $flags = null;

        if ($rules) {
            $flags = $this->preloaded('flags', $userId, $from, $to);
            $flags = $flags === null
                ? DB::table('employee_details as ed')->leftJoin('teams as t', 't.id', '=', 'ed.department_id')
                    ->where('ed.user_id', $userId)->first(['ed.attendance_exempt', 't.consider_attendance_hours'])
                : ($flags ?: null);
        }
        $exempt = (bool) ($flags->attendance_exempt ?? false);
        $hoursOff = $flags && $flags->consider_attendance_hours !== null && !(bool) $flags->consider_attendance_hours;
        $basis = !$rules ? 'standard' : ($exempt ? 'exempt' : ($hoursOff ? 'hours_off' : 'rules'));
        $ruleDays = 0;

        // One line per date, for the screens that explain the count.
        $day = function (string $key, string $status, float $paid, ?object $shift, array $extra = []) use (&$days, $worked) {
            $edge = $this->bounds[$key] ?? null;
            $days[] = $extra + [
                'date' => $key,
                'status' => $status,
                'paid' => $paid,
                'shift' => $shift->shift_name ?? null,
                'shift_hours' => $shift && $shift->office_start_time
                    ? substr((string) $shift->office_start_time, 0, 5) . '–' . substr((string) $shift->office_end_time, 0, 5) : null,
                'first_in' => $edge ? $this->localMinute($edge['first']) : null,
                'last_out' => $edge && $edge['last'] > $edge['first'] ? $this->localMinute($edge['last']) : null,
                'seconds' => (int) ($worked[$key] ?? 0),
            ];
        };

        foreach ($dateKeys as $key) {
            if ($key > $todayKey) {
                $day($key, 'upcoming', 0.0, $shiftByDay[$key] ?? null);

                continue;   // A day that has not happened yet is not paid for.
            }

            $workingDays++;
            $shift = $shiftByDay[$key];

            $outside = $payable !== null
                ? !($payable[$key] ?? false)
                : (($joinedOn && $key < $joinedOn) || ($leftOn && $key > $leftOn));

            if ($outside) {
                // Outside employment only time actually punched is paid: attendance
                // before the joining date usually means the date is wrong. Between
                // two employments nothing is: those days were either not worked or
                // already paid in the earlier employment's settlement.
                $credit = $payable !== null ? 0.0 : $this->attendanceCredit($worked[$key] ?? 0, $shift);
                $breakdown['worked'] += $credit;
                $breakdown['not_employed'] += 1 - $credit;
                $daysPresent += $credit;
                $day($key, 'not_employed', $credit, $shift);
                continue;
            }

            // Off by the shift's own working days ("Day Off" is never worked).
            $weekOff = !\App\Services\Attendance\ShiftResolver::worksOn($shift, $key);

            $useRules = $rules && $rules->appliesOn($key);
            $edge = $this->bounds[$key] ?? null;
            $ruleDays += $useRules ? 1 : 0;

            if ($weekOff || in_array($key, $holidays, true)) {
                $type = $weekOff ? 'weekend' : 'holiday';
                $extra = [];

                // Work on a week-off or a holiday is all overtime (Working Hours & OT).
                if ($useRules && $basis === 'rules' && $edge && $edge['last'] > $edge['first']) {
                    $ot = $rules->overtime($edge['first'], $edge['last'], $shift, $type);
                    $breakdown['ot_' . $type . '_hours'] += $ot / 3600;
                    $extra['ot_minutes'] = intdiv($ot, 60);
                    $extra['ot_type'] = $type;
                    $extra['worked_minutes'] = intdiv($rules->worked($edge['first'], $edge['last'], $shift, $key), 60);
                }

                // Sandwich rule (Leave Settings): an off day booked inside an unpaid
                // leave is unpaid too - unless they worked it.
                $offLeave = $leaveByDay[$key] ?? null;
                if ($offLeave && (float) ($offLeave['unpaid'] ?? 0) >= 1.0 && empty($extra['worked_minutes'])
                    && \App\Services\Leaves\SandwichRule::enabled()) {
                    $breakdown['lop_leave'] += 1.0;
                    $day($key, 'lop_leave', 0.0, $shift, ['note' => 'Sandwich rule: inside unpaid leave']);
                    continue;
                }

                $breakdown[$weekOff ? 'week_off' : 'holiday']++;
                $daysPresent++;
                $day($key, $weekOff ? 'week_off' : 'holiday', 1.0, $shift,
                    $extra + ($weekOff ? [] : ['note' => $this->holidayNames[$key] ?? null]));
                continue;
            }

            $leave = $leaveByDay[$key] ?? ['covered' => 0.0];
            $paidLeave = (float) ($leave['paid'] ?? 0);
            $ruleNote = [];

            if (!$useRules) {
                $seconds = $worked[$key] ?? 0;

                if ($edge && $edge['last'] > $edge['first'] && isset($permissions[$key])) {
                    [$cameIn, $wentOut] = \AppModules\TimePermissions\Services\PermissionTime::cover($permissions[$key], $edge['first'], $edge['last']);
                    $seconds += ($edge['first'] - $cameIn) + ($wentOut - $edge['last']);
                }

                $credit = min(1.0 - $leave['covered'], $this->attendanceCredit($seconds, $shift));
            } elseif ($basis === 'exempt') {
                // Paid in full; only leave they applied for changes the day.
                $credit = max(0.0, 1.0 - $leave['covered']);
                $ruleNote = ['note' => 'Attendance-exempt'];
            } elseif ($basis === 'hours_off') {
                // Any punch is a full day; no punch and no leave is still absent.
                $credit = $edge ? max(0.0, 1.0 - $leave['covered']) : 0.0;
                $ruleNote = ['note' => 'Hours not considered'];
            } else {
                $credit = 0.0;

                if ($edge) {
                    $workedSeconds = $rules->worked($edge['first'], max($edge['first'], $edge['last']), $shift, $key);
                    [$cameIn, $wentOut, $countedSeconds] = [$edge['first'], max($edge['first'], $edge['last']), $workedSeconds];

                    // away on an approved permission at the start or the end of the day: judged as if there
                    if ($edge['last'] > $edge['first'] && isset($permissions[$key])) {
                        [$cameIn, $wentOut] = \AppModules\TimePermissions\Services\PermissionTime::cover($permissions[$key], $cameIn, $wentOut);
                        $countedSeconds = $rules->worked($cameIn, $wentOut, $shift, $key);
                    }

                    $credit = $rules->dayCredit($cameIn, $wentOut, $countedSeconds, $shift, $key);

                    if ($credit > 0 && $rules->afterHalfDayMark($cameIn, $shift, $key)) {
                        $credit = min($credit, 0.5);
                        $breakdown['late_half_days']++;
                        $ruleNote['late'] = 'after the half-day mark';
                    } elseif ($credit > 0 && $rules->isLate($cameIn, $shift, $key)) {
                        $breakdown['late_marks']++;
                        $ruleNote['late'] = 'late';
                    }

                    $ot = $rules->overtime($edge['first'], $edge['last'], $shift, 'weekday');
                    $breakdown['ot_weekday_hours'] += $ot / 3600;
                    $ruleNote['ot_minutes'] = intdiv($ot, 60);
                    $ruleNote['ot_type'] = 'weekday';
                    $ruleNote['worked_minutes'] = intdiv($workedSeconds, 60);
                }

                $credit = min(1.0 - $leave['covered'], $credit);
            }

            $breakdown['paid_leave'] += $paidLeave;
            $breakdown['lop_leave'] += (float) ($leave['unpaid'] ?? 0);
            $breakdown['worked'] += $credit;
            $breakdown['absent'] += max(0.0, 1.0 - $leave['covered'] - $credit);
            $paid = min(1.0, $paidLeave + $credit);
            $daysPresent += $paid;

            // What the day was, in one word, for the screens.
            $unpaidLeave = (float) ($leave['unpaid'] ?? 0);
            $status = match (true) {
                $credit >= 1.0 => 'present',
                $paidLeave >= 1.0 => 'paid_leave',
                $unpaidLeave >= 1.0 => 'lop_leave',
                $credit > 0 && $leave['covered'] > 0 => 'half_day_leave',
                $credit > 0 => 'half_day',
                $paidLeave > 0 || $unpaidLeave > 0 => 'half_leave',
                default => 'absent',
            };
            $day($key, $status, $paid, $shift, ['leave_paid' => $paidLeave, 'leave_unpaid' => $unpaidLeave, 'credit' => $credit] + $ruleNote);
        }

        // Every Nth late in the period costs half a day (Attendance Settings ->
        // Half Day): lates one and two do not touch the day, the third does.
        // (Payroll Settings -> "Deduct late comings", or the employee's own on Payroll Run: off, the lates are counted and shown but cost nothing)
        if ($rules && $basis === 'rules' && $breakdown['late_marks'] > 0 && PayrollSwitches::applies('deduct_late_comings', $userId, $from->toDateString(), $employee?->company_id)) {
            // once per company per request (it was asked again for each late employee)
            $setting = $this->lateSettings[(int) $employee?->company_id] ??= DB::table('attendance_settings')
                ->when($employee?->company_id, fn ($q) => $q->where('company_id', $employee->company_id))
                ->first(['half_day_late_threshold', 'half_day_deduction_type']);
            $deduction = min($daysPresent, $rules->lateDeduction((int) $breakdown['late_marks'], $setting ?? (object) []));
            $breakdown['late_deduction'] = $deduction;
            $daysPresent -= $deduction;
        }

        foreach (['ot_weekday_hours', 'ot_weekend_hours', 'ot_holiday_hours'] as $k) {
            $breakdown[$k] = round($breakdown[$k], 2);
        }

        // LOP days HR set for this employee and period (Payroll Run -> Upload LOP days): the period is paid as its
        // days less these, whatever attendance says. Exactly the period asked for - a payslip, Payroll Run, an import.
        $hrLop = PayrollSwitches::hrLop($userId, $from->toDateString(), $to->toDateString());

        if ($hrLop !== null) {
            $breakdown['hr_lop_days'] = (float) $hrLop;
            $daysPresent = max(0.0, $workingDays - (float) $hrLop);
            $basis = 'hr_lop';
            $ruleDays = true;
        }

        return ['working_days' => $workingDays, 'days_present' => $daysPresent, 'breakdown' => $breakdown, 'days' => $days,
            'basis' => $ruleDays ? $basis : 'standard'];
    }

    /** The 'Y-m-d' of every day from $from to $to, made once per range. */
    protected array $dateKeysMemo = [];

    protected function dateKeys(Carbon $from, Carbon $to): array
    {
        $range = $from->toDateString() . '|' . $to->toDateString();

        if (!isset($this->dateKeysMemo[$range])) {
            $keys = [];

            for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay()) {
                $keys[] = $cursor->toDateString();
            }

            $this->dateKeysMemo = [$range => $keys];   // one range at a time is enough
        }

        return $this->dateKeysMemo[$range];
    }

    protected ?\DateTimeZone $zone = null;

    protected static ?\DateTimeZone $utc = null;

    /** A moment (unix seconds) as local 'Y-m-d H:i'. */
    protected function localMinute(int $timestamp): string
    {
        $this->zone ??= new \DateTimeZone($this->timezone);

        return (new \DateTime('@' . $timestamp))->setTimezone($this->zone)->format('Y-m-d H:i');
    }

    /** A UTC 'Y-m-d H:i:s' from the database as unix seconds. */
    protected static function utcSeconds($value): int
    {
        if (!is_string($value)) {
            return Carbon::parse($value, 'UTC')->getTimestamp();
        }

        self::$utc ??= new \DateTimeZone('UTC');

        return (new \DateTime($value, self::$utc))->getTimestamp();
    }

    /** Credit for the time worked on a day: 1, 0.5 or nothing, by the shift's thresholds. */
    protected function attendanceCredit(float $seconds, ?object $shift): float
    {
        if (!$shift || $seconds <= 0) {
            return 0.0;
        }

        $full = $half = null;

        if ($shift->min_working_hours_full_day !== null && $shift->min_working_hours_half_day !== null) {
            $full = ($shift->min_working_hours_full_day * 3600) - (($shift->min_working_hours_full_day_grace ?? 0) * 60);
            $half = ($shift->min_working_hours_half_day * 3600) - (($shift->min_working_hours_half_day_grace ?? 0) * 60);
        } elseif ($shift->office_start_time && $shift->office_end_time) {
            $s = strtotime($shift->office_start_time);
            $e = strtotime($shift->office_end_time);
            $length = $e > $s ? ($e - $s) : ($e + 86400 - $s);
            $full = $length * 0.5;
            $half = $length * 0.25;
        }

        if ($full !== null && $seconds >= $full) {
            return 1.0;
        }

        return ($half !== null && $seconds >= $half) ? 0.5 : 0.0;
    }

    /** Holiday names by date, from the last holidays() call. */
    protected array $holidayNames = [];

    /** First and last punch per day (unix seconds), from the last workedSeconds() call. */
    protected array $bounds = [];

    /** @return array<int, string> dates */
    /** Holidays and leave types, read once per request (see holidays() and leave()). */
    protected static array $holidayRows = [];

    protected static $leaveTypes = null;

    /** Forget them - after holidays or leave types change within the same process. */
    public static function forgetShared(): void
    {
        self::$holidayRows = [];
        self::$leaveTypes = null;
    }

    protected function holidays(?int $companyId, Carbon $from, Carbon $to, ?object $employee = null, ?int $userId = null): array
    {
        // Read once for every employee: the payroll run asks for each of them.
        $key = (int) $companyId . '|' . $from->toDateString() . '|' . $to->toDateString();
        $rows = self::$holidayRows[$key] ??= DB::table('holidays')
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get(array_merge(['date', 'occassion', 'department_id_json', 'designation_id_json', 'employment_type_json'],
                \App\Services\Attendance\BranchCalendar::holidaysHaveBranches() ? ['branch_id_json'] : []));

        $this->holidayNames = [];

        foreach ($rows as $row) {
            // A holiday limited to some departments, designations or employment
            // types is a paid holiday only for those people; a blank field means
            // everyone. The same rule as the holiday calendar (Holiday model).
            if ($employee && !$this->holidayAppliesTo($row, $employee)) {
                continue;
            }
            // a holiday for some branches only: the branch the person was in that day (BranchCalendar)
            if ($userId && !\App\Services\Attendance\BranchCalendar::holidayCovers($row->branch_id_json ?? null, $userId, substr((string) $row->date, 0, 10))) {
                continue;
            }
            $this->holidayNames[substr((string) $row->date, 0, 10)] = $row->occassion;
        }

        return array_keys($this->holidayNames);
    }

    /** Whether a holiday covers this employee: each limit set must include them. */
    protected function holidayAppliesTo(object $holiday, object $employee): bool
    {
        foreach ([
            'department_id_json' => $employee->department_id ?? null,
            'designation_id_json' => $employee->designation_id ?? null,
            'employment_type_json' => $employee->employment_type ?? null,
        ] as $column => $value) {
            $limit = $holiday->{$column} ?? null;
            $list = ($limit !== null && $limit !== '' && $limit !== 'null') ? json_decode($limit, true) : null;

            if (is_array($list) && $list !== []) {
                if ($value === null || $value === '' || !in_array((string) $value, array_map('strval', $list), true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array<string, array<string, float>> keyed by date */
    protected function leave(int $userId, Carbon $from, Carbon $to): array
    {
        // Which leave is unpaid: the code decides where one is set (LOP alone is
        // unpaid), otherwise the name or the type's own paid flag.
        $unpaid = [];

        foreach (self::$leaveTypes ??= DB::table('leave_types')->get(['id', 'type_name', 'code', 'paid']) as $type) {
            $code = strtoupper(trim((string) $type->code));
            $unpaid[(int) $type->id] = $code !== ''
                ? $code === 'LOP'
                : (strtolower(trim($type->type_name)) === 'lop' || (string) $type->paid === '0');
        }

        $byDay = [];

        $leaves = $this->preloaded('leaves', $userId, $from, $to)
            ?? DB::table('leaves')->where('user_id', $userId)->where('status', 'approved')
                ->whereBetween('leave_date', [$from->toDateString(), $to->toDateString()])
                ->get(['leave_date', 'duration', 'leave_type_id']);

        foreach ($leaves as $leave) {
            $key = substr((string) $leave->leave_date, 0, 10);
            $portion = $leave->duration === 'half day' ? 0.5 : 1.0;
            $kind = ($unpaid[(int) $leave->leave_type_id] ?? false) ? 'unpaid' : 'paid';
            $byDay[$key]['covered'] = min(1.0, ($byDay[$key]['covered'] ?? 0) + $portion);
            $byDay[$key][$kind] = ($byDay[$key][$kind] ?? 0) + $portion;
        }

        return $byDay;
    }

    /** Seconds worked per local day, summing every session. @return array<string, float> */
    /**
     * How long each day counts as worked.
     *
     * Measured as presence — earliest punch to latest punch — not as the sum of
     * paired sessions. A door feed cannot be relied on to pair: an exit swipe
     * with no matching entry produces a zero-length session, and a forgotten
     * exit leaves one running until the next punch, sometimes a day later. Both
     * happen in the real data, and summing pairs got the answer wrong in both
     * directions — one employee scored 0.04 hours on a day he was on site from
     * 10:38 to 18:24, while two unclosed sessions ran past 25 hours and bought
     * a full day each.
     *
     * The biometric module already measures it this way: DayTimeline computes
     * presence_minutes, and AttendanceSync notes that hours are judged on
     * presence "not paired door sessions". This brings payroll into line.
     *
     * Capped at the shift's length, so an unclosed session can never earn more
     * than the day it belongs to.
     *
     * @param  array<string, object>  $shifts  the shift that applied, keyed by date
     */
    protected function workedSeconds(int $userId, Carbon $from, Carbon $to, string $tz, array $shifts = [],
        ?\App\Services\Attendance\ShiftResolver $resolver = null): array
    {
        // A day either side: an overnight shift's morning tail falls on the next
        // calendar day, and the first day's early hours may belong to the day before.
        $fromUtc = $from->copy()->subDay()->startOfDay()->utc();
        $toUtc = $to->copy()->addDay()->endOfDay()->utc();
        $bounds = [];

        $sessions = $this->preloaded('attendances', $userId, $from, $to)
            ?? DB::table('attendances')->where('user_id', $userId)
                ->whereBetween('clock_in_time', [$fromUtc, $toUtc])
                ->get(['clock_in_time', 'clock_out_time']);

        foreach ($sessions as $row) {
            // (as unix seconds: a date object per punch was most of this page's time)
            $in = self::utcSeconds($row->clock_in_time);
            // The day the session belongs to: its shift's day, not just its calendar date.
            $key = $resolver
                ? $resolver->shiftDayOfTimestamp($userId, $in, $tz)
                : \App\Services\Attendance\ShiftResolver::localDate($in, $tz);

            if (!isset($shifts[$key]) && $resolver) {
                continue;   // outside the range asked for
            }

            // An open session still proves arrival, so it sets the start even
            // though it cannot set the end.
            $out = $row->clock_out_time ? self::utcSeconds($row->clock_out_time) : null;

            $bounds[$key]['first'] = isset($bounds[$key]['first'])
                ? min($bounds[$key]['first'], $in)
                : $in;

            $last = max($in, $out ?? $in);
            $bounds[$key]['last'] = isset($bounds[$key]['last'])
                ? max($bounds[$key]['last'], $last)
                : $last;
        }

        $seconds = [];
        $this->bounds = $bounds;

        foreach ($bounds as $date => $edge) {
            $span = max(0, $edge['last'] - $edge['first']);
            $seconds[$date] = min($span, $this->shiftSeconds($shifts[$date] ?? null));
        }

        return $seconds;
    }

    /**
     * A shift's length in seconds, or a day if the shift is unknown — the cap
     * should never be the thing that denies a day.
     */
    protected function shiftSeconds(?object $shift): int
    {
        if (!$shift || !$shift->office_start_time || !$shift->office_end_time) {
            return 86400;
        }

        $start = strtotime($shift->office_start_time);
        $end = strtotime($shift->office_end_time);

        $length = $end > $start ? ($end - $start) : ($end + 86400 - $start);

        return $length > 0 ? $length : 86400;
    }

}
