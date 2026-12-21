<?php

namespace App\Services\Attendance;

use App\Services\Payroll\PayPeriod;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * An attendance upload overrides what is there.
 *
 * - Leave on a day the sheet marks otherwise (P, 0.5, A or another leave code) is deleted: approved or
 *   pending, from an earlier upload or applied by the employee, LOP included. A 0.5 keeps a half-day
 *   leave (it takes the other half). The preview lists each one before HR saves.
 * - A draft payslip does not lock the days (AttendanceImport::locks); after the upload the drafts of
 *   the people it changed are made again, so they pay the new count. An approved or paid payslip
 *   still locks its days.
 */
class ImportOverride
{
    /**
     * Delete the leave on these days that the sheet replaces (as Leave Requests' delete does: through the
     * model, so its calendar entry, OT hold and balance follow), then work the balances out again.
     *
     * @param  array<int, array{user_id: int, date: string, ids: int[]}>  $days
     * @return int  leave days taken back
     */
    public static function withdraw(array $days, ?string $file, int $by): int
    {
        $ids = array_values(array_unique(array_merge([], ...array_map(fn ($d) => array_map('intval', $d['ids'] ?? []), $days))));

        if (!$ids) {
            return 0;
        }

        // only what is still there as it was planned: approved or pending
        $leaves = DB::table('leaves')->whereIn('id', $ids)->whereIn('status', ['approved', 'pending'])
            ->get(['id', 'company_id', 'user_id', 'leave_type_id', 'leave_date', 'duration', 'unique_id', 'status', 'attendance_import_id']);

        if ($leaves->isEmpty()) {
            return 0;
        }

        foreach ($leaves as $l) {
            $model = \App\Models\Leave::withoutGlobalScopes()->find($l->id);

            if ($model) {
                $model->delete();
            }

            DB::table('leave_approvals')->where('leave_id', $l->id)->delete();

            // the rest of a leave of several days: one day left is a single day again (as Leave Requests does)
            if ($l->duration === 'multiple' && $l->unique_id && DB::table('leaves')->where('unique_id', $l->unique_id)->count() === 1) {
                DB::table('leaves')->where('unique_id', $l->unique_id)->update(['duration' => 'single', 'unique_id' => null]);
            }
        }

        Log::info('Attendance upload deleted the leave on days it marks otherwise' . ($file ? ' (' . $file . ')' : ''), [
            'by' => $by, 'leaves' => $leaves->map(fn ($l) => ['id' => $l->id, 'user' => $l->user_id, 'date' => substr((string) $l->leave_date, 0, 10),
                'type' => $l->leave_type_id, 'status' => $l->status, 'from_upload' => $l->attendance_import_id])->all(),
        ]);

        // OT hours set aside for those days come back; then the balances
        \App\Services\Payroll\OtCover::tidy($leaves->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        foreach ($leaves->unique(fn ($l) => $l->company_id . '-' . $l->user_id . '-' . $l->leave_type_id) as $l) {
            try {
                Artisan::call('app:recalculate-leaves-quotas', ['company' => $l->company_id, 'user' => $l->user_id, 'leaveType' => $l->leave_type_id]);
            } catch (\Throwable $e) {
                Log::warning('Leave balance not recalculated after an upload replaced leave', ['user' => $l->user_id, 'error' => $e->getMessage()]);
            }
        }

        \App\Services\Payroll\AttendanceDays::forgetShared();

        return $leaves->count();
    }

    /** The draft payslips (standing, not approved) these people have for the period. */
    public static function drafts(array $userIds, PayPeriod $cycle)
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        if (!$userIds) {
            return collect();
        }

        return DB::table('payslips')->whereIn('user_id', $userIds)
            ->where('status', 'active')->where('approval_status', 'draft')->whereNull('deleted_at')
            ->where(function ($q) use ($cycle) {
                $q->where(fn ($d) => $d->whereNotNull('period_start')->whereNotNull('period_end')
                        ->whereDate('period_start', '<=', $cycle->end->toDateString())
                        ->whereDate('period_end', '>=', $cycle->start->toDateString()))
                    ->orWhere(fn ($d) => $d->whereNull('period_start')->where('period', $cycle->label));
            })
            ->get(['id', 'user_id']);
    }

    /**
     * Make these people's draft payslips for the period again (as Payroll Run does when a switch
     * changes): the old draft is revoked, a new one is worked out from the attendance as it is now.
     *
     * @return array{remade: int, failed: string[]}
     */
    public static function remakeDrafts(array $userIds, PayPeriod $cycle, int $by): array
    {
        $remade = 0;
        $failed = [];

        foreach (self::drafts($userIds, $cycle) as $slip) {
            try {
                DB::transaction(function () use ($slip, $cycle, $by) {
                    DB::table('payslips')->where('id', $slip->id)->update([
                        'status' => 'revoked', 'revoke_reason' => 'Attendance upload changed this period', 'revoked_at' => now(), 'revoked_by' => $by,
                    ]);

                    if (\Illuminate\Support\Facades\Schema::hasTable('leave_encashments')) {
                        DB::table('leave_encashments')->where('payslip_id', $slip->id)->where('status', 'paid')
                            ->update(['status' => 'pending', 'payslip_id' => null, 'paid_at' => null, 'updated_at' => now()]);
                    }

                    (new \App\Services\Payroll\PayComponents())->releaseFromPayslip((int) $slip->id);
                    (new \App\Services\Payroll\OtBank())->onRevoke((int) $slip->id);

                    $result = app(\App\Services\Payroll\PayslipWriter::class)->issue((int) $slip->user_id, $cycle->month, $cycle->year, $by, true);

                    if (!$result['ok']) {
                        throw new \RuntimeException($result['message']);
                    }
                });
                $remade++;
            } catch (\Throwable $e) {
                // the old draft stays as it was (the transaction is undone); the list shows it as out of date
                $failed[] = (DB::table('users')->where('id', $slip->user_id)->value('name') ?: '#' . $slip->user_id) . ': ' . $e->getMessage();
                Log::warning('Draft payslip not made again after an attendance upload', ['payslip' => $slip->id, 'error' => $e->getMessage()]);
            }
        }

        return ['remade' => $remade, 'failed' => $failed];
    }
}
