<?php

namespace App\Services\Payroll;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Issues a payslip for one employee and month.
 *
 * The same rules the single-employee generator applies: a month that has not
 * started cannot be paid, a month that already holds an active payslip is
 * refused until that one is revoked, the figures must add up, the payslip is
 * numbered per financial year, and any leave encashment waiting for the
 * employee is paid on it.
 */
class PayslipWriter
{

    public function __construct(
        protected SalaryCalculator $calculator,
        protected AttendanceDays $days,
        protected PayComponents $components,
    ) {
    }

    /**
     * $anyway: HR chose "Issue anyway" for someone held only because the
     * device feed has not been pulled to the end of the period (the device
     * server down, say): the payslip is made from the attendance already in,
     * rather than nobody being paid (QA: payroll must never be stuck).
     *
     * @return array{ok: bool, message: string, payslip_id: ?int, overridable?: bool}
     */
    public function issue(int $userId, int $month, int $year, ?int $issuedBy = null, bool $anyway = false): array
    {
        $cycle = PayPeriod::forMonth($month, $year);
        $period = $cycle->label;
        // Shift assignments may have changed since this process last looked.
        \App\Services\Attendance\ShiftResolver::reset();

        if ($cycle->start->gt(now())) {
            return $this->refuse($cycle->describe() . ' has not started yet');
        }

        $employee = DB::table('users as u')
            ->join('employee_details as ed', 'ed.user_id', '=', 'u.id')
            ->leftJoin('designations as d', 'd.id', '=', 'ed.designation_id')
            ->where('u.id', $userId)
            ->first(['u.id', 'u.name', 'u.pan_number', 'u.employee_ctc', 'u.basic_for_payroll', 'u.monthly_tds',
                'ed.employee_card_id', 'ed.company_id', 'ed.attendance_exempt', 'd.name as designation']);

        if (!$employee) {
            return $this->refuse('That employee no longer exists');
        }

        // The Super Admin login is the system account, not staff: never paid.
        if (\App\Services\Access\SystemAccounts::is($userId)) {
            return $this->refuse($employee->name . ' is the Super Admin login, not an employee');
        }

        if (!$employee->employee_card_id) {
            return $this->refuse($employee->name . ' has no employee code');
        }

        if ((float) $employee->employee_ctc <= 0) {
            return $this->refuse($employee->name . ' has no CTC on record - enter it on their employee form (Salary) and run payroll again');
        }

        // The cycle must be over; the device feed waited on only when payroll uses
        // biometric attendance; and nobody is paid a whole month of LOP for want
        // of any attendance in the system unless marked "Attendance exempt"
        // (230 drafts of ~27 LOP days once came from devices not pulled).
        // See AttendanceGate - Generate One Payslip applies the same rules.
        $pipeline = new \App\Services\Iapp\Pipeline\PipelineStatus();
        $useDevice = AttendanceGate::useBiometric((int) $employee->company_id ?: null);

        if ($blocked = (new AttendanceGate())->blocker($userId, $cycle, (int) $employee->company_id ?: null, $employee->name)) {
            [$reason, $deviceLag] = $blocked;

            // The device feed lagging can be passed by HR's "Issue anyway".
            if (!$deviceLag || !$anyway) {
                return $this->refuse($reason, $deviceLag);
            }
        }

        $standing = DB::table('payslips')
            ->where('emp_id', (string) $employee->employee_card_id)->where('period', $period)
            ->where('status', 'active')->whereNull('deleted_at')->first(['id']);

        if ($standing) {
            return $this->refuse($employee->name . ' already has a payslip for ' . $period . '; revoke it first');
        }

        // Device days that have not been written into ERP attendance yet would
        // count as absence, so write them first. Skip mode: a day already holding
        // attendance from anywhere else is left as it is. Not when payroll is set
        // to pay from the system's attendance alone.
        if ($useDevice && $pipeline->deviceInUse() && $pipeline->deviceCodeFor($userId)
            && $pipeline->pendingPushDays($cycle->start, $cycle->end, [$userId]) > 0) {
            (new \App\Services\Iapp\Sync\AttendanceSync($pipeline->config()))->run(
                $cycle->start->copy()->startOfDay(),
                $cycle->end->copy()->endOfDay(),
                \App\Models\IappAttendanceSyncRun::MODE_SKIP,
                [$userId],
                $issuedBy
            );
        }

        [$count, $pay, $otBank, $bank] = $this->calculate($employee, $userId, $cycle, true);

        // Somebody whose settlement has been paid has had their final money and
        // their advances closed; another payslip would pay them twice over.
        $settled = DB::table('settlements')
            ->where('user_id', $userId)
            ->where('status', 'paid')
            ->orderByDesc('last_working_day')
            ->value('last_working_day');

        // Someone who rejoined after the settlement is paid again from the
        // rejoining date; only the break itself is refused.
        $rejoinedOn = $settled ? DB::table('employment_periods')->where('user_id', $userId)
            ->where('joined_on', '>', substr((string) $settled, 0, 10))->min('joined_on') : null;

        if ($settled && $cycle->start->gt(\Carbon\Carbon::parse($settled))
            && (!$rejoinedOn || $cycle->end->lt(\Carbon\Carbon::parse($rejoinedOn)))) {
            return $this->refuse($employee->name . ' was settled on '
                . \Carbon\Carbon::parse($settled)->format('d M Y')
                . ', so this period is after they left');
        }

        if ($pay['working_days'] < 1) {
            return $this->refuse('No working days in ' . $period . ' for ' . $employee->name);
        }

        // The month's standing pay rules and the instalment due on an advance or
        // loan are drawn in here too. They were drawn only when the Payroll Run
        // screen was opened, so a payslip issued any other way (automatically
        // after the month, say) missed the recovery. Both are idempotent: a
        // rule or an instalment is applied once per period.
        $this->components->forPeriod($userId, $cycle->start);

        $pay['days_source'] = 'system';
        $pay['day_breakdown'] = self::dayBreakdown($count);
        $values = $this->values($employee, $cycle, $pay, $issuedBy);

        // The number is the highest so far plus one, so two runs at the same
        // moment can pick the same one; the unique index catches that and the
        // loser simply takes the next.
        for ($attempt = 1; ; $attempt++) {
            try {
                $values['payslip_number'] = $this->nextNumber($period);
                $id = DB::table('payslips')->insertGetId($values);
                break;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $clash) {
                if ($attempt >= 5) {
                    throw $clash;
                }
            }
        }

        $this->claimEncashment((int) $id, (string) $employee->employee_card_id);

        // Overtime, bonuses and recoveries for this period belong to this payslip
        // now, so the next one does not pay or recover them a second time.
        $this->components->attachToPayslip($userId, $cycle->start, (int) $id);

        if ($otBank) {
            $bank->onIssue($userId, (int) $employee->company_id, $cycle, (int) $id, $otBank);
        }

        return ['ok' => true, 'message' => $employee->name . ' — ' . $period, 'payslip_id' => (int) $id];
    }

    /**
     * The payslip as it would be issued now, without issuing anything: the same
     * figures as issue() (and as Payroll Run shows), worked out up to today when
     * the period is still running. Nothing is written except the period's pay
     * element lines, which Payroll Run also draws in when it is opened.
     *
     * @return array{ok: bool, message: string, values?: array, extras?: array, counted?: int, days?: int}
     */
    public function preview(int $userId, int $month, int $year): array
    {
        $cycle = PayPeriod::forMonth($month, $year);
        \App\Services\Attendance\ShiftResolver::reset();

        $employee = DB::table('users as u')
            ->join('employee_details as ed', 'ed.user_id', '=', 'u.id')
            ->leftJoin('designations as d', 'd.id', '=', 'ed.designation_id')
            ->where('u.id', $userId)
            ->first(['u.id', 'u.name', 'u.pan_number', 'u.employee_ctc', 'u.basic_for_payroll', 'u.monthly_tds',
                'ed.employee_card_id', 'ed.company_id', 'ed.attendance_exempt', 'd.name as designation']);

        if (!$employee || (float) $employee->employee_ctc <= 0 || $cycle->start->gt(now())) {
            return $this->refuse('No estimate is possible for this employee and month');
        }

        [$count, $pay] = $this->calculate($employee, $userId, $cycle, false);

        if ($pay['working_days'] < 1) {
            return $this->refuse('No days of ' . $cycle->label . ' have been counted yet');
        }

        $extras = $this->components->forPeriod($userId, $cycle->start);

        return ['ok' => true, 'message' => '', 'values' => $this->values($employee, $cycle, $pay, null),
            'extras' => array_merge($extras['earnings'], $extras['deductions']),
            'counted' => (int) $count['working_days'], 'days' => $cycle->days()];
    }

    /**
     * Attendance counted, the salary in force for the period, and OT-bank days.
     * $live: issuing for real - salary revisions due are applied and the OT bank
     * may decide its automatic cover; an estimate only reads.
     *
     * @return array{0: array, 1: array, 2: ?array, 3: OtBank}
     */
    protected function calculate(object $employee, int $userId, PayPeriod $cycle, bool $live): array
    {
        $count = $this->days->forRange($userId, $cycle->start, $cycle->end);

        // The pay in force for this month (salary revisions): an earlier month is paid at the old rate.
        if ($live) {
            (new SalaryRevisions())->applyDue();
        }
        [$ctcForMonth, $basicPct] = SalaryRevisions::payFor($userId, $cycle, (float) $employee->employee_ctc,
            $employee->basic_for_payroll !== null ? (float) $employee->basic_for_payroll : null);
        $employee->employee_ctc = $ctcForMonth;
        // The employee's own "Reduce PF / ESI for unpaid days" for this period (Payroll Run), if set.
        $prorate = PayrollSwitches::ownValue('prorate_statutory', $userId, $cycle->start->toDateString());
        $pay = $this->calculator->forEmployee((float) $employee->employee_ctc, $basicPct,
            $count['working_days'], $count['days_present'], (float) ($employee->monthly_tds ?? 0), $prorate, Statutory::flags($userId));

        // OT bank: the LOP days it covers this period are paid days - decided in
        // the payroll run, or automatically if so set. The overtime itself is
        // banked once the payslip is written (below).
        $bank = new OtBank();
        $otBank = null;

        if ($bank->enabled((int) $employee->company_id) && ($count['basis'] ?? '') === 'rules') {
            $ot = (new OvertimeCalculator())->forEmployee((int) $employee->company_id, $cycle, $count, $pay);
            $otBank = $bank->summary($userId, (int) $employee->company_id, $cycle, $count, $pay, $ot);
            if ($live) {
                $otBank = $bank->autoCompensate($userId, (int) $employee->company_id, $cycle, $otBank);
            }

            if ($otBank['comp_days'] > 0) {
                $count['days_present'] += min($otBank['comp_days'], $otBank['lop_days']);
                $pay = $this->calculator->forEmployee((float) $employee->employee_ctc, $basicPct,
                    $count['working_days'], $count['days_present'], (float) ($employee->monthly_tds ?? 0), $prorate, Statutory::flags($userId));
            }
        }


        return [$count, $pay, $otBank, $bank];
    }

    /** The payslip row as stored (issue) or shown (preview). */
    protected function values(object $employee, PayPeriod $cycle, array $pay, ?int $issuedBy): array
    {
        $period = $cycle->label;
        $settings = $this->calculator->settings();


        // Stored the way the payslip screens store it: net salary here is the
        // employee's side only (gross less their PF, ESI, PT and TDS); the
        // printed slip takes the employer's PF and ESI off as well, since CTC
        // includes them. The attendance deduction is the one the calculation
        // sheet arrives at — LOP days x per day, taken to the rounded final
        // figure — so the slip prints exactly the sheet's Net Salary.
        $netStored = $pay['gross'] - ($pay['pf_employee'] + $pay['esi_employee'] + $pay['pt'] + $pay['tds']);
        $perDay = round($pay['per_day'], 2);
        $attendanceNet = $netStored - $pay['lop_amount'];

        // The design this slip is printed in, fixed now. A payslip is a document
        // somebody was given: changing the setting later must not restyle what
        // has already been issued, e-mailed and filed.
        $template = DB::table('payslip_template_settings')
            ->when($employee->company_id, fn ($q) => $q->where('company_id', $employee->company_id))
            ->orderBy('id')
            ->value('template') ?: 'classic';

        return [
            'template' => $template,
            'gross' => $pay['gross'], 'basic_pct' => $pay['basic_pct'], 'hra_pct' => $settings->hra_pct,
            'ca_threshold' => $settings->ca_threshold, 'ca_high' => $settings->ca_high, 'ca_low' => $settings->ca_low,
            'pt' => $pay['pt'], 'tds' => $pay['tds'], 'esi_threshold' => $settings->esi_threshold, 'esi_pct' => $settings->esi_pct,
            'pf_pct' => $settings->pf_pct, 'pf_employer_pct' => $pay['pf_employer_pct'],
            'pf_wage_ceiling' => $settings->pf_wage_ceiling, 'prorate_statutory' => $pay['prorated'],
            'esi_employer_pct' => $settings->esi_employer_pct ?? null,
            'working_days' => $pay['working_days'], 'days_present' => $pay['days_present'],
            'lop_days' => $pay['lop_days'],
            'basic' => $pay['basic'], 'hra' => $pay['hra'], 'ca' => $pay['ca'],
            'lta' => $pay['lta'], 'cea' => $pay['cea'], 'others' => $pay['other'],   // others = Special Allowance
            'esi' => $pay['esi_employee'], 'pf' => $pay['pf_employee'],
            'employer_pf' => $pay['pf_employer'], 'employer_esi' => $pay['esi_employer'],
            'total_deductions' => $pay['pf_employee'] + $pay['esi_employee'] + $pay['pt'] + $pay['tds'],
            'net_salary' => $netStored, 'per_day' => $perDay, 'attendance_net' => $attendanceNet,
            'emp_name' => $employee->name, 'emp_id' => $employee->employee_card_id,
            'emp_designation' => $employee->designation, 'emp_pan' => $employee->pan_number,
            'period' => $period, 'period_start' => $cycle->start->toDateString(),
            'period_end' => $cycle->end->toDateString(),
            'user_id' => $employee->id, 'company_id' => $employee->company_id,
            'generated_by' => $issuedBy, 'generated_at' => now(), 'created_at' => now(),
        ] + (\App\Support\SchemaCache::hasColumn('payslips', 'days_source') ? [
            // where the days came from (system attendance / an uploaded sheet) and how they split (2026-12-08)
            'days_source' => $pay['days_source'] ?? null,
            'day_breakdown' => isset($pay['day_breakdown']) ? json_encode($pay['day_breakdown']) : null,
        ] : []);

    }

    /**
     * Payroll Import: the payslip row for figures worked out by the import (a
     * SalaryCalculator result, or a sheet's own figures in the same shape), so
     * an imported payslip is stored exactly as one from Payroll Run.
     */
    /**
     * The days of a period as ERP attendance counted them (AttendanceDays::forRange), for the payslip:
     * worked, paid leave, week offs, holidays, absent / unpaid; days in the period, days paid, LOP days.
     */
    public static function dayBreakdown(array $count): array
    {
        $b = $count['breakdown'] ?? [];
        $days = (int) ($count['working_days'] ?? 0);
        $paid = (float) ($count['days_present'] ?? 0);

        return array_filter([
            'days' => $days, 'paid' => round($paid, 2), 'lop' => round(max(0, $days - $paid), 2),
            'worked' => round((float) ($b['worked'] ?? 0), 2), 'paid_leave' => round((float) ($b['paid_leave'] ?? 0), 2),
            'week_off' => (int) ($b['week_off'] ?? 0), 'holiday' => (int) ($b['holiday'] ?? 0),
            'absent' => round((float) ($b['absent'] ?? 0) + (float) ($b['lop_leave'] ?? 0), 2),
            'late_deduction' => round((float) ($b['late_deduction'] ?? 0), 2),
            'hr_lop' => isset($b['hr_lop_days']) ? (float) $b['hr_lop_days'] : null,
            'basis' => $count['basis'] ?? null,
        ], fn ($v) => $v !== null);
    }

    public function rowFor(object $employee, PayPeriod $cycle, array $pay, ?int $issuedBy): array
    {
        return $this->values($employee, $cycle, $pay, $issuedBy);
    }

    /**
     * Payroll Import: write a prepared payslip - numbered as every other, with its
     * own extra lines, the period's pay element lines on record when $attachPending
     * (simple format, as Payroll Run), and any leave encashment waiting.
     *
     * @param  array<int, array{kind: string, label: string, amount: float, note?: ?string}> $lines
     */
    public function store(array $values, PayPeriod $cycle, int $userId, string $cardId, array $lines, bool $attachPending, ?int $issuedBy): int
    {
        return DB::transaction(function () use ($values, $cycle, $userId, $cardId, $lines, $attachPending, $issuedBy) {
            for ($attempt = 1; ; $attempt++) {
                try {
                    $values['payslip_number'] = $this->nextNumber($cycle->label);
                    $id = DB::table('payslips')->insertGetId($values);
                    break;
                } catch (\Illuminate\Database\UniqueConstraintViolationException $clash) {
                    if ($attempt >= 5) {
                        throw $clash;
                    }
                }
            }

            foreach ($lines as $line) {
                DB::table('payslip_components')->insert([
                    'company_id' => $values['company_id'] ?? null,
                    'user_id' => $userId,
                    'period_start' => $cycle->start->toDateString(),
                    'payslip_id' => $id,
                    'kind' => $line['kind'] === 'earning' ? 'earning' : 'deduction',
                    'element_type_id' => $line['type_id'] ?? null,   // a pay element's own column
                    'label' => mb_substr($line['label'], 0, 191),
                    'amount' => round((float) $line['amount'], 2),
                    'note' => $line['note'] ?? null,
                    'created_by' => $issuedBy,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($attachPending) {
                $this->components->attachToPayslip($userId, $cycle->start, (int) $id);
            }

            $this->claimEncashment((int) $id, $cardId);

            return (int) $id;
        });
    }

    /** AROW/2026-27/000123, one run of numbers per financial year. */
    protected function nextNumber(string $period): string
    {
        $date = strtotime('first day of ' . str_replace(' - ', ' ', $period)) ?: time();
        $start = (int) date('n', $date) >= 4 ? (int) date('Y', $date) : (int) date('Y', $date) - 1;
        $label = $start . '-' . substr((string) ($start + 1), -2);

        $highest = (int) DB::table('payslips')
            ->where('payslip_number', 'like', 'AROW/' . $label . '/%')
            ->selectRaw("COALESCE(MAX(CAST(SUBSTRING_INDEX(payslip_number, '/', -1) AS UNSIGNED)), 0) AS n")
            ->value('n');

        return sprintf('AROW/%s/%06d', $label, $highest + 1);
    }

    /**
     * Leave encashed at a year end is paid on the employee's next payslip, and
     * each ledger row records the payslip it went out on so it is never paid twice.
     */
    protected function claimEncashment(int $payslipId, string $cardId): void
    {
        try {
            $userId = DB::table('employee_details')->where('employee_card_id', $cardId)->value('user_id');

            if (!$userId) {
                return;
            }

            $pending = DB::table('leave_encashments')->where('user_id', $userId)->where('status', 'pending')->get();
            $days = 0.0;
            $amount = 0.0;

            foreach ($pending as $row) {
                $claimed = DB::table('leave_encashments')->where('id', $row->id)->where('status', 'pending')
                    ->update(['status' => 'paid', 'payslip_id' => $payslipId, 'paid_at' => now(), 'updated_at' => now()]);

                if ($claimed === 1) {
                    $days += (float) $row->days;
                    $amount += (float) $row->amount;
                }
            }

            if ($amount > 0) {
                DB::table('payslips')->where('id', $payslipId)
                    ->update(['leave_encashment' => round($amount, 2), 'encashed_days' => $days]);
            }
        } catch (\Throwable) {
            // The payslip stands on its own; the encashment waits for the next one.
        }
    }

    /** @return array{ok: bool, message: string, payslip_id: null} */
    protected function refuse(string $message, bool $overridable = false): array
    {
        return ['ok' => false, 'message' => $message, 'payslip_id' => null, 'overridable' => $overridable];
    }

}
