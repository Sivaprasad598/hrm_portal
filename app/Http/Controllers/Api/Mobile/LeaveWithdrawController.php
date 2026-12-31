<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\Leave;
use App\Services\Leaves\LeaveApprovals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Withdraw one's own leave application while it is still pending (mobile app, 2026-12-31).
 *
 * The website lets HR delete leave; an employee had no way to take back a request. Here the
 * pending days of the application are closed as rejected with the reason "Withdrawn by the
 * employee" (kept, not deleted, so the history stays), the approval steps end, and a
 * "withdrawn" line goes in the approval history. Days already approved or rejected are not
 * touched: once decided, it is HR's to change. No balance moves - pending leave never took any.
 */
class LeaveWithdrawController extends MobileController
{
    const REASON = 'Withdrawn by the employee';

    public function withdraw(Request $request, int $leave)
    {
        $request->validate(['note' => 'nullable|string|max:500']);

        $one = Leave::where('user_id', $this->me()->id)->findOrFail($leave);
        $pending = Leave::whereIn('id', LeaveApprovals::group($one)->pluck('id'))->where('user_id', $this->me()->id)
            ->where('status', 'pending')->get();

        if ($pending->isEmpty()) {
            return $this->fail('Only a pending leave can be withdrawn; this one is already '
                . ($one->status === 'rejected' && str_starts_with((string) $one->reject_reason, self::REASON) ? 'withdrawn' : $one->status) . '.', 409);
        }

        $note = trim((string) $request->note);

        DB::transaction(function () use ($pending, $one, $note) {
            // A plain update: the leave observer's "rejected" mails and bells are not for a withdrawal
            Leave::whereIn('id', $pending->pluck('id'))->update([
                'status' => 'rejected',
                'reject_reason' => self::REASON . ($note !== '' ? ': ' . mb_substr($note, 0, 400) : ''),
                'approval_step' => LeaveApprovals::DONE,
                'last_updated_by' => $this->me()->id,
                'updated_at' => now(),
            ]);

            DB::table('leave_approvals')->insert([
                'leave_id' => $one->id, 'unique_id' => $one->unique_id, 'step' => $one->approval_step ?: 'hr', 'action' => 'withdrawn',
                'user_id' => $this->me()->id, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null, 'created_at' => now(),
            ]);
        });

        $days = (float) $pending->sum(fn ($l) => $l->duration === 'half day' ? 0.5 : 1);

        return $this->ok([
            'id' => $one->id,
            'withdrawn_days' => $days,
            'dates' => $pending->map(fn ($l) => $l->leave_date->toDateString())->values(),
        ], 'Leave withdrawn (' . rtrim(rtrim(number_format($days, 1), '0'), '.') . ' day' . ($days == 1 ? '' : 's') . ').');
    }
}
