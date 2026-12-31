<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\Access\SystemAccounts;
use App\Services\Attendance\CorrectionApprovals;
use App\Services\Leaves\LeaveApprovals;
use Illuminate\Support\Facades\DB;

/**
 * Who is in "my team" for the app's team screens (attendance, members, corrections), 2026-12-31.
 *
 * HR (the correction approvers) and anyone who sees all attendance: everybody. Others: the people
 * who report to them, the division they head, and those whose leave comes to them as manager or
 * CEO (LeaveApprovals::teamUserIds) - the same people the website's My Team pages show. Never the
 * person themselves, never the system logins, only active employees.
 */
trait TeamScope
{
    /** null = everybody, else the user ids. */
    protected function teamIds(): ?array
    {
        $me = (int) auth()->id();

        if (CorrectionApprovals::isHr($me) || user()->permission('view_attendance') === 'all') {
            return null;
        }

        return array_values(array_unique(array_merge(LeaveApprovals::teamUserIds($me), CorrectionApprovals::teamUserIds($me))));
    }

    /** The active team members, as user ids (everybody resolved for HR). */
    protected function teamMemberIds(): array
    {
        $team = $this->teamIds();

        return DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')
            ->where('u.status', 'active')->where('u.id', '!=', auth()->id())
            ->whereNotIn('u.id', SystemAccounts::forApprovals())
            ->when($team !== null, fn ($q) => $q->whereIn('u.id', $team ?: [0]))
            ->pluck('u.id')->map(fn ($id) => (int) $id)->all();
    }

    protected function inTeam(int $userId): bool
    {
        $team = $this->teamIds();

        return $userId !== (int) auth()->id() && ($team === null || in_array($userId, $team, true))
            && !in_array($userId, array_map('intval', SystemAccounts::forApprovals()), true);
    }

    /** 403 for someone with no team at all. */
    protected function teamRefusal()
    {
        return $this->teamIds() === null || $this->teamIds() ? null : $this->fail('My Team is for managers and HR.', 403);
    }
}
