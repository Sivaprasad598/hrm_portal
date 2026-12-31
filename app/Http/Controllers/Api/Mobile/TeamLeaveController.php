<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Helper\LeaveHelper;
use App\Models\EmployeeDetails;
use App\Models\EmployeeLeaveQuota;
use App\Models\Leave;
use App\Models\User;
use App\Services\Leaves\LeaveApprovals;
use App\Services\Leaves\LeaveRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * My Team -> Team Leaves in the app (2026-12-31): the leave of the people a manager approves for,
 * and deciding it - the website's rules, nothing chosen by the app.
 *
 * Who sees whom: HR / anyone with "view leave: all" sees everybody; a manager, department head
 * or CEO sees the people whose leave comes to them (LeaveApprovals::teamUserIds). Deciding follows
 * the approval steps (manager -> HR -> CEO, as set in Leave Settings): an earlier step moves the
 * leave on; the last step approves it exactly as the website's LeaveController::leaveAction does
 * (status, balance, e-mails and bells through the leave observer). HR deciding ahead of the step
 * it waits at needs a note. A rejection is final. Nobody decides their own leave.
 */
class TeamLeaveController extends MobileController
{
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,withdrawn,all',
            'waiting_for_me' => 'nullable|boolean',
            'user_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|between:1,100',
        ]);

        if ($refusal = $this->refusal()) {
            return $refusal;
        }

        $tz = $this->tz();
        $from = $request->from ?: now($tz)->subDays(60)->toDateString();
        $to = $request->to ?: now($tz)->addDays(120)->toDateString();
        $status = $request->status ?: 'pending';

        if ($request->boolean('waiting_for_me')) {
            $leaves = LeaveApprovals::waitingFor()->load('type:id,type_name,color')->loadCount('files');
        } else {
            $team = $this->team();
            $leaves = Leave::with('user:id,name,image', 'type:id,type_name,color')->withCount('files')
                ->where('user_id', '!=', $this->me()->id)
                ->when($team !== null, fn ($q) => $q->whereIn('user_id', $team ?: [0]))
                ->whereNotIn('user_id', \App\Services\Access\SystemAccounts::forApprovals())
                ->whereBetween('leave_date', [$from, $to])
                ->get();
        }

        if ($request->user_id) {
            $leaves = $leaves->where('user_id', (int) $request->user_id);
        }

        $codes = DB::table('employee_details')->whereIn('user_id', $leaves->pluck('user_id')->unique()->all() ?: [0])->pluck('employee_id', 'user_id');
        $search = mb_strtolower(trim((string) $request->search));
        $applications = $leaves->groupBy(fn ($l) => $l->unique_id ?: 'id-' . $l->id)
            ->map(fn ($group) => $this->application($group, $codes))
            ->when($search !== '', fn ($c) => $c->filter(fn ($a) => str_contains(mb_strtolower($a['employee']['name'] . ' ' . $a['employee']['employee_id']), $search)));

        $counts = ['pending' => $applications->where('status', 'pending')->count(), 'approved' => $applications->where('status', 'approved')->count(),
            'rejected' => $applications->where('status', 'rejected')->count(), 'withdrawn' => $applications->where('status', 'withdrawn')->count()];

        $applications = ($status === 'all' ? $applications : $applications->where('status', $status))
            ->sortBy([['status', 'desc'], ['from_date', 'asc']])->values();

        $perPage = (int) ($request->per_page ?: 20);
        $page = (int) ($request->page ?: 1);

        return $this->ok([
            'status' => $status,
            'from' => $request->boolean('waiting_for_me') ? null : $from,
            'to' => $request->boolean('waiting_for_me') ? null : $to,
            'counts' => $counts,
            'waiting_for_me' => LeaveApprovals::waitingFor()->groupBy(fn ($l) => $l->unique_id ?: 'id-' . $l->id)->count(),
            'applications' => $applications->forPage($page, $perPage)->values(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $applications->count(),
            'last_page' => max(1, (int) ceil($applications->count() / $perPage)),
        ]);
    }

    public function show(int $leave)
    {
        $one = $this->seen($leave);
        $group = Leave::with('user:id,name,image', 'type:id,type_name,color', 'files')->withCount('files')
            ->whereIn('id', LeaveApprovals::group($one)->pluck('id'))->orderBy('leave_date')->get();
        $codes = DB::table('employee_details')->where('user_id', $one->user_id)->pluck('employee_id', 'user_id');

        return $this->ok($this->application($group, $codes, true));
    }

    public function approve(Request $request, int $leave)
    {
        $request->validate(['note' => 'nullable|string|max:500']);

        return $this->decide($leave, 'approved', trim((string) $request->note) ?: null);
    }

    public function reject(Request $request, int $leave)
    {
        $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'Give the reason for rejecting it.']);

        return $this->decide($leave, 'rejected', trim((string) $request->reason));
    }

    // ------------------------------------------------------------------ deciding

    private function decide(int $leaveId, string $action, ?string $note)
    {
        $one = $this->seen($leaveId);
        $pending = Leave::whereIn('id', LeaveApprovals::group($one)->pluck('id'))->where('status', 'pending')->orderBy('leave_date')->get();

        if ((int) $one->user_id === (int) $this->me()->id) {
            return $this->fail('Your own leave is decided by somebody else.', 403);
        }

        if ($pending->isEmpty()) {
            return $this->fail('This leave is already ' . $one->status . '.', 409);
        }

        $first = $pending->first();

        // The approval steps: an earlier step moves it on, the last one decides it
        if ($first->approval_step && $first->approval_step !== LeaveApprovals::DONE) {
            $mode = LeaveApprovals::canAct($first);

            if (!$mode) {
                return $this->fail('This leave is waiting for the ' . LeaveApprovals::who($first->approval_step) . '.', 403);
            }

            try {
                if ($action === 'rejected') {
                    LeaveApprovals::reject($first, $note);
                } elseif (LeaveApprovals::approve($first, $note, $mode === 'override') === 'advanced') {
                    $next = LeaveApprovals::who($first->fresh()->approval_step);

                    return $this->ok($this->freshApplication($one) + ['outcome' => 'advanced'], 'Approved. It now goes to the ' . $next . '.');
                }
            } catch (RuntimeException $e) {
                return $this->fail($e->getMessage(), 422, $mode === 'override' && $action === 'approved' ? ['note' => [$e->getMessage()]] : []);
            }
        } else {
            // Leave from before the approval steps: a manager of the person, or "approve leave" permission
            $manager = EmployeeDetails::where('reporting_to', $this->me()->id)->where('user_id', $one->user_id)->exists();

            if (!$manager && user()->permission('approve_or_reject_leaves') === 'none') {
                return $this->fail('You are not allowed to decide this leave.', 403);
            }

            if ($action === 'approved' && ($awaited = LeaveRules::documentAwaited($first))) {
                return $this->fail($awaited, 422);
            }
        }

        $this->finish($pending, $action, $note);

        return $this->ok($this->freshApplication($one) + ['outcome' => $action], $action === 'approved' ? 'Leave approved.' : 'Leave rejected.');
    }

    /** The final decision on every pending day of the application, as the website's leaveStore writes it. */
    private function finish(Collection $pending, string $action, ?string $note): void
    {
        $company = company();
        $multiple = $pending->count() > 1;

        // The observer's notifications read these, as when the website decides several days at once
        if ($multiple) {
            session(['leaves_notification' => 'multiple',
                'dateRange' => $pending->first()->leave_date->format($company->date_format) . ' to ' . $pending->last()->leave_date->format($company->date_format)]);
        }

        foreach ($pending->values() as $index => $leave) {
            if ($index === $pending->count() - 1) {
                session()->forget('leaves_notification');
            }

            $leave->status = $action;

            if ($action === 'approved') {
                $leave->approve_reason = $note;
            } else {
                $leave->reject_reason = $note;
            }

            $leave->approved_by = $this->me()->id;
            $leave->approved_at = now()->toDateTimeString();
            $leave->save();
        }

        session()->forget(['leaves_notification', 'dateRange']);
    }

    // ------------------------------------------------------------------ helpers

    /** Whose leave this person sees: null = everybody (HR), else the ids. @return int[]|null */
    private function team(): ?array
    {
        if (user()->permission('view_leave') === 'all' || user()->permission('approve_or_reject_leaves') === 'all') {
            return null;
        }

        return LeaveApprovals::teamUserIds();
    }

    private function refusal()
    {
        return $this->team() === null || $this->team() || LeaveApprovals::isApprover()
            ? null
            : $this->fail('Team leave is for managers and HR.', 403);
    }

    /** The leave, if this person may see it (their team's, HR's, or one waiting for them); 404 otherwise. */
    private function seen(int $id): Leave
    {
        $leave = Leave::find($id);
        $team = $this->team();

        abort_if(!$leave || (int) $leave->user_id === (int) $this->me()->id && !LeaveApprovals::canAct($leave), 404);
        abort_unless($team === null || in_array((int) $leave->user_id, $team, true) || LeaveApprovals::canAct($leave), 404);

        return $leave;
    }

    private function freshApplication(Leave $one): array
    {
        $group = Leave::with('user:id,name,image', 'type:id,type_name,color', 'files')->withCount('files')
            ->whereIn('id', LeaveApprovals::group($one->fresh())->pluck('id'))->orderBy('leave_date')->get();

        return $this->application($group, DB::table('employee_details')->where('user_id', $one->user_id)->pluck('employee_id', 'user_id'), true);
    }

    private function days(Collection $leaves): float
    {
        return (float) $leaves->sum(fn ($l) => $l->duration === 'half day' ? 0.5 : 1);
    }

    /** An application of one person, as the manager sees it. */
    private function application(Collection $group, $codes, bool $full = false): array
    {
        $group = $group->sortBy('leave_date')->values();
        $first = $group->first();
        $statuses = $group->pluck('status')->unique();
        $status = $statuses->count() === 1 ? $statuses->first() : ($statuses->contains('pending') ? 'pending' : ($statuses->contains('approved') ? 'approved' : 'rejected'));
        $waitingAt = $status === 'pending' && $first->approval_step && $first->approval_step !== LeaveApprovals::DONE ? $first->approval_step : null;
        $mode = $status === 'pending' ? LeaveApprovals::canAct($group->firstWhere('status', 'pending') ?? $first) : null;
        $legacyDecider = $status === 'pending' && !$waitingAt && user()->permission('approve_or_reject_leaves') !== 'none';
        $withdrawn = $status === 'rejected' && str_starts_with((string) $group->firstWhere('status', 'rejected')?->reject_reason, LeaveWithdrawController::REASON);

        $out = [
            'id' => $first->id,
            'unique_id' => $first->unique_id,
            'employee' => [
                'id' => (int) $first->user_id,
                'name' => $first->user?->name,
                'employee_id' => $codes[$first->user_id] ?? null,
                'photo_url' => $first->user?->image_url,
            ],
            'leave_type' => ['id' => $first->leave_type_id, 'name' => $first->type?->type_name, 'color' => $first->type?->color],
            'duration' => $first->duration,
            'half_day_type' => $first->half_day_type,
            'from_date' => Carbon::parse($first->leave_date)->toDateString(),
            'to_date' => Carbon::parse($group->last()->leave_date)->toDateString(),
            'days' => $this->days($group->whereIn('status', $status === 'rejected' ? ['rejected'] : ['pending', 'approved'])),
            'paid' => (bool) $first->paid,
            'reason' => $first->reason,
            'status' => $withdrawn ? 'withdrawn' : $status,
            'status_label' => match (true) {
                $withdrawn => 'Withdrawn',
                $waitingAt !== null => 'Pending with ' . LeaveApprovals::who($waitingAt),
                $status === 'pending' => 'Pending',
                default => ucfirst($status),
            },
            'waiting_with' => $waitingAt ? LeaveApprovals::label($waitingAt) : null,
            'can_decide' => $mode !== null || $legacyDecider,
            'note_needed_to_approve' => $mode === 'override',   // HR deciding ahead of the step it waits at
            'reject_reason' => $group->firstWhere('status', 'rejected')?->reject_reason,
            'approve_note' => $group->firstWhere('status', 'approved')?->approve_reason,
            'applied_at' => $this->time($first->created_at),
            'files_count' => (int) $group->max('files_count'),
        ];

        if ($full) {
            $out['dates'] = $group->map(fn ($l) => ['id' => $l->id, 'date' => Carbon::parse($l->leave_date)->toDateString(),
                'status' => $l->status, 'half_day_type' => $l->half_day_type])->values();
            $out['balance'] = $this->balance((int) $first->user_id, (int) $first->leave_type_id);
            $out['history'] = LeaveApprovals::trail($first)->unique(fn ($r) => $r->step . '|' . $r->action . '|' . $r->user_id . '|' . $r->created_at)
                ->map(fn ($r) => ['step' => LeaveApprovals::label($r->step) ?: $r->step, 'action' => $r->action, 'by' => $r->user_name,
                    'note' => $r->note, 'at' => $this->time($r->created_at)])->values();
            $out['files'] = $group->flatMap->files->unique(fn ($f) => $f->filename . '|' . $f->size)
                ->map(fn ($f) => ['name' => $f->filename, 'url' => $f->file_url, 'size' => (int) $f->size])->values();
        }

        return $out;
    }

    /** What the person has left of this leave type, as their balance shows it. */
    private function balance(int $userId, int $typeId): ?array
    {
        $employee = User::withoutGlobalScopes()->find($userId);
        $quota = EmployeeLeaveQuota::with('leaveType')->where('user_id', $userId)->where('leave_type_id', $typeId)->first();

        if (!$employee || !$quota || !$quota->leaveType) {
            return null;
        }

        $remaining = rescue(fn () => LeaveHelper::effectiveLeavesRemaining($quota, $quota->leaveType, company(), $employee), null, false);

        return [
            'allowed' => (float) $quota->no_of_leaves,
            'remaining' => $quota->leaveType->isUnlimited() ? null : ($remaining !== null ? (float) $remaining : (float) $quota->leaves_remaining),
            'unlimited' => $quota->leaveType->isUnlimited(),
        ];
    }
}
