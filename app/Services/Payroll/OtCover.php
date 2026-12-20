<?php

namespace App\Services\Payroll;

use App\Models\Leave;
use Illuminate\Support\Facades\DB;

/**
 * Overtime that covers one day of leave: an "L" in the attendance sheet that HR settles with OT
 * (AttendanceRegisterImport). The day is saved as LOP leave and its hours as a 'compensated' row of
 * the OT bank that points at the leave. Payroll pays the day from that row (OtBank::summary); the
 * hours are off the balance at once, and come back when the leave is cancelled, changed or deleted.
 */
class OtCover
{
    /** Hours the person can still use: the balance, less what payroll has set aside and not issued yet. */
    public function free(int $userId): float
    {
        $aside = (float) DB::table('ot_ledger')->where('user_id', $userId)->whereNull('payslip_id')->whereNull('leave_id')
            ->whereIn('type', [OtBank::COMPENSATED, OtBank::ENCASHED])->sum('hours');

        return round(max(0, (new OtBank())->balance($userId) + $aside), 2);
    }

    /** Why overtime cannot cover a day of this person in this period, or null when it can. */
    public function refusal(int $userId, int $companyId, PayPeriod $cycle): ?string
    {
        $bank = new OtBank();

        if (!$bank->enabled($companyId) || !($bank->rules($companyId)->s->ot_compensate ?? true)) {
            return __('Covering LOP with OT is off in the settings');
        }

        $basis = (new AttendanceDays())->forRange($userId, $cycle->start, $cycle->end)['basis'] ?? '';

        return match ($basis) {
            'rules' => null,
            'hr_lop' => __('LOP days were uploaded in Payroll Run for this period'),
            default => __('OT does not count for this employee'),
        };
    }

    public function hold(int $leaveId, int $userId, int $companyId, PayPeriod $cycle, float $hours, string $date, int $by): void
    {
        OtBank::forgetPreload();

        DB::table('ot_ledger')->insert([
            'company_id' => $companyId, 'user_id' => $userId, 'period_start' => $cycle->start->toDateString(), 'type' => OtBank::COMPENSATED,
            'hours' => -$hours, 'days' => 1, 'amount' => null, 'payslip_id' => null, 'leave_id' => $leaveId,
            'note' => 'L on ' . date('d M Y', strtotime($date)) . ' covered at ' . OtBank::fmt($hours) . 'h (attendance sheet)',
            'created_by' => $by, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The leave was saved or deleted: the hours come back when it is no longer the LOP day they cover. */
    public static function leaveChanged(Leave $leave, bool $deleted = false): void
    {
        if ($deleted || $leave->status !== 'approved' || $leave->wasChanged(['leave_type_id', 'leave_date', 'duration', 'user_id'])) {
            if (DB::table('ot_ledger')->where('leave_id', $leave->id)->whereNull('payslip_id')->delete()) {
                OtBank::forgetPreload();
            }
        }
    }

    /** Hours held for a leave that is gone or no longer approved (removed past the model) are given back. */
    public static function tidy(array $userIds): void
    {
        DB::table('ot_ledger')->whereIn('user_id', $userIds)->whereNotNull('leave_id')->whereNull('payslip_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('leaves')->whereColumn('leaves.id', 'ot_ledger.leave_id')
                ->where('leaves.status', 'approved'))->delete();
    }

    /** @return array<int, float> leave id => OT hours that cover it */
    public static function ofLeaves(array $leaveIds): array
    {
        return $leaveIds ? DB::table('ot_ledger')->whereIn('leave_id', $leaveIds)->pluck('hours', 'leave_id')
            ->map(fn ($h) => -(float) $h)->all() : [];
    }
}
