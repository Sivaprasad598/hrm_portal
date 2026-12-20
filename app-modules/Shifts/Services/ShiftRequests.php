<?php

namespace AppModules\Shifts\Services;

use App\Models\User;
use App\Services\Attendance\DailyAttendanceReview;
use App\Services\Attendance\ShiftAssignments;
use App\Services\Attendance\ShiftHistory;
use App\Services\Attendance\ShiftResolver;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Notifications\ShiftNotice;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * An employee asks for another shift: on picked days, for a period, or from a date on (permanent).
 *
 * It goes through the steps ticked in Attendance Settings, decided by the same people as leave
 * (LeaveApprovals: who the manager, CEO, division head and HR are). Only the last approval changes the shift:
 *
 *   days, period   those days alone are rostered; after them the usual shift goes on
 *   permanent      a new assignment from the date (ShiftAssignments), so it goes on until changed again
 *
 * Days whose payroll is generated are left as they are, and the request says so.
 */
class ShiftRequests
{
    public const KINDS = ['days' => 'Selected days', 'period' => 'A period', 'permanent' => 'Permanent, from a date'];

    public const STATUSES = ['pending' => ['Pending', '#f79009'], 'approved' => ['Approved', '#039855'],
        'rejected' => ['Rejected', '#d92d20'], 'withdrawn' => ['Withdrawn', '#667085']];

    public const MAX_DAYS = 92;

    // ---------------------------------------------------------------- asking

    /** @return int the request's id */
    public static function submit(User $user, string $kind, array $dates, ?string $from, ?string $to, int $shiftId, ?string $reason): int
    {
        if (!ShiftSettings::employeesMayAsk()) {
            throw new RuntimeException('Shift change requests are switched off.');
        }

        $userId = (int) $user->id;
        $shift = DB::table('employee_shifts')->where('id', $shiftId)->where('company_id', $user->company_id)->first();

        if (!$shift || ShiftResolver::isDayOff($shift)) {
            throw new RuntimeException('Choose a shift.');
        }

        if ($kind === 'days') {
            $dates = array_values(array_unique($dates));
            sort($dates);
            $from = $dates[0] ?? null;
            $to = $dates ? end($dates) : null;
        } else {
            $dates = [];
            $to = $kind === 'period' ? $to : null;
        }

        self::checkDates($kind, $from, $to);

        $days = $kind === 'days' ? $dates : self::between($from, $to ?: $from);
        $resolver = ShiftResolver::shared((int) $user->company_id ?: null);

        // permanent: against the usual shift, not a day rostered by hand
        $differs = $kind === 'permanent' ? ShiftHistory::usualShiftId($userId, $from) !== $shiftId
            : (bool) array_filter($days, fn ($d) => (int) ($resolver->shiftOn($userId, $d)->id ?? 0) !== $shiftId);

        if (!$differs) {
            throw new RuntimeException(__('You are already on :v1 then.', ['v1' => $shift->shift_name]));
        }

        if ($locked = self::lockedDays($userId, $days)) {
            throw new RuntimeException(__('Payroll is already generated for :v1.', ['v1' => Carbon::parse($locked[0])->format('d M Y')]));
        }

        foreach (DB::table('shift_requests')->where('user_id', $userId)->where('status', 'pending')->get() as $other) {
            $clash = $kind === 'permanent' ? $other->kind === 'permanent' : ($other->kind !== 'permanent' && array_intersect($days, self::days($other)));

            if ($clash) {
                throw new RuntimeException(__('You already have a request waiting for :v1. Withdraw it first to change it.', ['v1' => self::when($other)]));
            }
        }

        $step = self::nextStep($userId, null) ?? 'hr';
        $id = DB::transaction(function () use ($user, $userId, $kind, $dates, $from, $to, $shiftId, $reason, $step) {
            $id = DB::table('shift_requests')->insertGetId(['company_id' => $user->company_id, 'user_id' => $userId, 'kind' => $kind, 'dates' => $dates ? json_encode($dates) : null,
                'date_from' => $from, 'date_to' => $to, 'employee_shift_id' => $shiftId, 'current_shift_id' => ShiftHistory::usualShiftId($userId, $from),
                'reason' => trim((string) $reason) !== '' ? mb_substr(trim($reason), 0, 500) : null, 'status' => 'pending', 'step' => $step, 'step_at' => now(),
                'created_at' => now(), 'updated_at' => now()]);
            self::trailAdd($id, $step, 'submitted', $userId);

            return $id;
        });

        self::tellStep(self::find($id));

        return $id;
    }

    protected static function checkDates(string $kind, ?string $from, ?string $to): void
    {
        $error = match (true) {
            !$from && $kind === 'days' => 'Pick at least one day.',
            !$from, $kind === 'period' && !$to => 'Give the dates.',
            $from < ShiftHistory::today()->toDateString() => 'Past days cannot be changed. Start from today or later.',
            $to && $to < $from => 'The last day is before the first day.',
            $to && Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MAX_DAYS => __('A request covers :v1 days at most. For longer, ask for a permanent change.', ['v1' => self::MAX_DAYS]),
            Carbon::parse($from)->gt(now()->addYear()) => 'That date is too far ahead.',
            default => null,
        };

        if ($error) {
            throw new RuntimeException($error);
        }
    }

    public static function withdraw(object $request): void
    {
        if ((int) $request->user_id !== (int) user()->id || !self::claim($request, ['status' => 'withdrawn', 'step' => null])) {
            throw new RuntimeException('Only a request that is still waiting can be withdrawn.');
        }

        self::trailAdd($request->id, $request->step, 'withdrawn');
    }

    // -------------------------------------------------------------- deciding

    public static function nextStep(int $applicantId, ?string $after, array $approved = []): ?string
    {
        $chain = ShiftSettings::chain();
        $at = $after === null ? false : array_search($after, $chain, true);

        foreach (array_slice($chain, $at === false ? 0 : $at + 1) as $step) {
            if ($step !== $after && array_diff(LeaveApprovals::approvers($step, $applicantId), $approved)) {
                return $step;
            }
        }

        return null;
    }

    public static function isHr(?int $userId = null): bool
    {
        $userId ??= (int) user()?->id;

        return in_array($userId, LeaveApprovals::hrIds(), true)
            || DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('ru.user_id', $userId)->where('r.name', 'admin')->exists();
    }

    /** 'step' (it waits for this person), 'override' (HR, ahead of the manager) or null. */
    public static function canAct(object $request, ?int $userId = null): ?string
    {
        $userId ??= (int) user()?->id;

        if ($request->status !== 'pending' || (int) $request->user_id === $userId) {
            return null;
        }

        if (in_array($userId, LeaveApprovals::approvers((string) $request->step, (int) $request->user_id), true)) {
            return 'step';
        }

        return self::isHr($userId) ? 'override' : null;
    }

    public static function canView(object $request): bool
    {
        $userId = (int) user()->id;

        return (int) $request->user_id === $userId || self::seesAll() || self::canAct($request, $userId) !== null
            || in_array((int) $request->user_id, LeaveApprovals::teamUserIds($userId), true);
    }

    /** Everybody's requests: HR, and those who see everybody's roster. */
    public static function seesAll(): bool
    {
        return self::isHr() || user()->permission('view_shift_roster') === 'all';
    }

    /** @return string 'final' or 'advanced' */
    public static function approve(object $request, ?string $note = null): string
    {
        $mode = self::canAct($request);
        $me = (int) user()->id;

        if (!$mode) {
            throw new RuntimeException((int) $request->user_id === $me ? 'Your own request is decided by somebody else.' : 'This request is not waiting for you.');
        }

        if ($mode === 'override' && trim((string) $note) === '') {
            throw new RuntimeException(__('Give a note for approving ahead of the :v1.', ['v1' => __t(LeaveApprovals::label($request->step))]));
        }

        $approved = DB::table('shift_request_steps')->where('shift_request_id', $request->id)->where('action', 'approved')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $next = $mode === 'override' ? null : self::nextStep((int) $request->user_id, $request->step, array_merge($approved, [$me]));

        if ($next) {
            self::claimOrFail($request, ['step' => $next, 'step_at' => now()]);
            self::trailAdd($request->id, $request->step, 'approved', null, $note);
            self::tellStep(self::find($request->id));
            self::tell((int) $request->user_id, 'Shift change: first approval done', ':when: :shift. Now with :step.', $request, ['step' => LeaveApprovals::label($next)]);

            return 'advanced';
        }

        DB::transaction(function () use ($request, $mode, $note) {
            self::claimOrFail($request, ['status' => 'approved', 'step' => null]);
            self::trailAdd($request->id, $request->step, $mode === 'override' ? 'override' : 'approved', null, $note);
            DB::table('shift_requests')->where('id', $request->id)->update(['result' => json_encode(self::apply($request))]);
        });

        ShiftResolver::reset();
        self::recount($request);
        self::tell((int) $request->user_id, 'Your shift change is approved', ':when: :shift.', $request);
        self::tellEarlier($request, 'Shift change approved: :name');

        return 'final';
    }

    public static function reject(object $request, ?string $note): void
    {
        if (!self::canAct($request)) {
            throw new RuntimeException('This request is not waiting for you.');
        }

        if (trim((string) $note) === '') {
            throw new RuntimeException('Give the reason for rejecting it.');
        }

        self::claimOrFail($request, ['status' => 'rejected', 'step' => null]);
        self::trailAdd($request->id, $request->step, 'rejected', null, $note);
        self::tell((int) $request->user_id, 'Your shift change is rejected', ':when: :shift. Reason: :note', $request, ['note' => trim((string) $note)]);
        self::tellEarlier($request, 'Shift change rejected: :name');
    }

    /** Steps left undecided too long move on. @return int requests moved */
    public static function escalateDue(): int
    {
        $days = (int) ShiftSettings::get()->escalate_after_days;
        $moved = 0;

        if ($days <= 0) {
            return 0;
        }

        $due = DB::table('shift_requests')->where('company_id', company()?->id)->where('status', 'pending')->where('step', '!=', 'hr')
            ->where('step_at', '<=', now()->subDays($days))->get();

        foreach ($due as $request) {
            $next = self::nextStep((int) $request->user_id, $request->step);

            if ($next && self::claim($request, ['step' => $next, 'step_at' => now()])) {
                self::trailAdd($request->id, $request->step, 'escalated', 0, 'No decision in ' . $days . ' day(s): moved on to ' . LeaveApprovals::label($next) . '.');
                self::tellStep(self::find($request->id));
                $moved++;
            }
        }

        return $moved;
    }

    /** Waiting for this person's decision (not HR's deciding ahead), earliest date first. */
    public static function waitingFor(?int $userId = null): Collection
    {
        $userId ??= (int) user()?->id;

        return self::query()->where('r.status', 'pending')->where('r.user_id', '!=', $userId)->orderBy('r.date_from')->get()
            ->filter(fn ($r) => in_array($userId, LeaveApprovals::approvers((string) $r->step, (int) $r->user_id), true))->values();
    }

    /** Whose requests this person sees: null = everybody, else their team. @return int[]|null */
    public static function team(): ?array
    {
        return self::seesAll() ? null : LeaveApprovals::teamUserIds((int) user()->id);
    }

    /** Opens the list at all: HR, those with a team, and an approver without one (a CEO, a division head). */
    public static function isDecider(?array $team, Collection $waiting): bool
    {
        return $team !== [] || LeaveApprovals::isApprover() || $waiting->isNotEmpty();
    }

    /** Other people's requests this person may see: their team's and those waiting for them. */
    public static function visible(?array $team, Collection $waiting)
    {
        return self::query()->where('r.user_id', '!=', user()->id)
            ->when($team !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('r.user_id', $team)->orWhereIn('r.id', $waiting->pluck('id'))));
    }

    // -------------------------------------------------------------- applying

    /** The shift is changed as approved. @return array{applied: int, skipped: array<string, string>} */
    protected static function apply(object $request): array
    {
        $shift = DB::table('employee_shifts')->find($request->employee_shift_id);

        if (!$shift) {
            throw new RuntimeException('The shift asked for no longer exists.');
        }

        return $request->kind === 'permanent' ? self::applyPermanent($request, $shift) : self::applyDays($request, $shift);
    }

    protected static function applyPermanent(object $request, object $shift): array
    {
        $userId = (int) $request->user_id;
        $from = substr((string) $request->date_from, 0, 10);
        $paidTo = DB::table('payslips')->where('user_id', $userId)->where('status', 'active')->whereNull('deleted_at')->max('period_end');
        $paidTo = $paidTo ? substr((string) $paidTo, 0, 10) : null;
        $skipped = [];

        if ($paidTo && $paidTo >= $from) {
            $skipped[$from] = 'payroll generated: the new shift starts after it';
            $from = Carbon::parse($paidTo)->addDay()->toDateString();
        }

        app(ShiftAssignments::class)->assign($userId, (int) $shift->id, $from, (int) user()->id, $request->reason ?: 'Shift request #' . $request->id, (int) $request->id);

        return ['applied' => 1, 'from' => $from, 'skipped' => $skipped];
    }

    protected static function applyDays(object $request, object $shift): array
    {
        $userId = (int) $request->user_id;
        $by = (int) user()->id;
        $days = self::days($request);
        $locked = array_flip(self::lockedDays($userId, $days));
        $rows = DB::table('employee_shift_schedules as s')->join('employee_shifts as e', 'e.id', '=', 's.employee_shift_id')->where('s.user_id', $userId)
            ->whereBetween('s.date', [$days[0], end($days)])->get(['s.date', 's.employee_shift_id', 'e.shift_name'])->keyBy(fn ($r) => substr((string) $r->date, 0, 10));
        $overnight = ShiftResolver::isOvernight($shift);
        $skipped = $done = [];

        foreach ($days as $date) {
            $row = $rows[$date] ?? null;

            if (isset($locked[$date])) {
                $skipped[$date] = 'payroll generated';
                continue;
            }

            if ($row && ShiftResolver::isDayOff($row)) {
                $skipped[$date] = 'rostered as a day off';
                continue;
            }

            $done[$date] = $row ? (int) $row->employee_shift_id : ShiftHistory::usualShiftId($userId, $date);
            // no assignment_id: rostered by hand, so a later change of the usual shift leaves these days alone
            $values = ['company_id' => $request->company_id, 'employee_shift_id' => $shift->id, 'assignment_id' => null, 'shift_start_time' => $date . ' ' . $shift->office_start_time,
                'shift_end_time' => ($overnight ? Carbon::parse($date)->addDay()->toDateString() : $date) . ' ' . $shift->office_end_time,
                'remarks' => 'Shift request #' . $request->id, 'last_updated_by' => $by, 'updated_at' => now()];

            if ($row) {
                DB::table('employee_shift_schedules')->where('user_id', $userId)->where('date', $date)->update($values);
            } else {
                DB::table('employee_shift_schedules')->insert($values + ['user_id' => $userId, 'date' => $date, 'added_by' => $by, 'created_at' => now()]);
            }
        }

        // one line in the log for each run of days that had the same shift
        $run = null;
        $close = function () use (&$run, $userId, $shift, $by, $request) {
            if ($run) {
                ShiftHistory::log($userId, $run[0], $run[1], $run[2], (int) $shift->id, 'request', $by, $request->reason, (int) $request->id);
            }
            $run = null;
        };

        foreach ($done as $date => $was) {
            if ($run && ($was !== $run[2] || Carbon::parse($run[1])->addDay()->toDateString() !== $date)) {
                $close();
            }

            $run = [$run[0] ?? $date, $date, $was];
        }

        $close();

        return ['applied' => count($done), 'skipped' => $skipped];
    }

    /** Approved after some of its days have passed: their daily review is worked out again. */
    protected static function recount(object $request): void
    {
        $today = ShiftHistory::today()->toDateString();
        $from = substr((string) $request->date_from, 0, 10);

        if ($from >= $today) {
            return;
        }

        $review = new DailyAttendanceReview();

        foreach ($request->kind === 'permanent' ? self::between($from, $today) : self::days($request) as $date) {
            if ($date < $today) {
                rescue(fn () => $review->refresh((int) $request->user_id, Carbon::parse($date, company()->timezone)->startOfDay()));
            }
        }
    }

    /** Which of these days are in a payslip that stands. @return string[] */
    protected static function lockedDays(int $userId, array $days): array
    {
        $slips = DB::table('payslips')->where('user_id', $userId)->where('status', 'active')->whereNull('deleted_at')->whereNotNull('period_start')->whereNotNull('period_end')
            ->whereDate('period_end', '>=', min($days))->whereDate('period_start', '<=', max($days))->get(['period_start', 'period_end']);

        return array_values(array_filter($days, fn ($d) => $slips->contains(
            fn ($s) => $d >= substr((string) $s->period_start, 0, 10) && $d <= substr((string) $s->period_end, 0, 10))));
    }

    // --------------------------------------------------------------- reading

    public static function query()
    {
        return DB::table('shift_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')->leftJoin('employee_details as d', 'd.user_id', '=', 'r.user_id')
            ->leftJoin('employee_shifts as s', 's.id', '=', 'r.employee_shift_id')->leftJoin('employee_shifts as c', 'c.id', '=', 'r.current_shift_id')
            ->where('r.company_id', company()?->id)
            ->select('r.*', 'u.name', 'd.employee_card_id as code', 's.shift_name', 's.color', 's.office_start_time', 's.office_end_time', 's.shift_type',
                's.flexible_total_hours', 'c.shift_name as current_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('r.id', $id)->first();
    }

    public static function trail(int $id): Collection
    {
        return DB::table('shift_request_steps as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.shift_request_id', $id)
            ->orderBy('t.id')->get(['t.*', 'u.name as user_name']);
    }

    /** @return string[] the days asked for (a permanent one: its first day) */
    public static function days(object $request): array
    {
        $from = substr((string) $request->date_from, 0, 10);

        return $request->kind === 'days' ? (json_decode((string) $request->dates, true) ?: [$from])
            : self::between($from, $request->date_to ? substr((string) $request->date_to, 0, 10) : $from);
    }

    /** "21 Dec 2026", "21 Dec – 24 Dec 2026", "21 Dec, 23 Dec", "21 Dec 2026 →" (from then on). */
    public static function when(object $request): string
    {
        $from = Carbon::parse($request->date_from);

        if ($request->kind === 'permanent') {
            return $from->format('d M Y') . ' →';
        }

        if ($request->kind === 'days' && count($days = self::days($request)) > 1) {
            return implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d M'), array_slice($days, 0, 5))) . (count($days) > 5 ? ' +' . (count($days) - 5) : '');
        }

        return $request->date_to && substr((string) $request->date_to, 0, 10) !== $from->toDateString()
            ? $from->format('d M') . ' – ' . Carbon::parse($request->date_to)->format('d M Y') : $from->format('d M Y');
    }

    // --------------------------------------------------------------- helpers

    /** @return string[] */
    protected static function between(string $from, string $to): array
    {
        $days = [];

        for ($d = Carbon::parse($from); $d->toDateString() <= $to; $d->addDay()) {
            $days[] = $d->toDateString();
        }

        return $days;
    }

    /** Change it only if it still waits where we saw it: two people deciding at once do not both count. */
    protected static function claim(object $request, array $values): bool
    {
        return DB::table('shift_requests')->where('id', $request->id)->where('status', 'pending')->where('step', $request->step)
            ->update($values + ['updated_at' => now()]) === 1;
    }

    protected static function claimOrFail(object $request, array $values): void
    {
        if (!self::claim($request, $values)) {
            throw new RuntimeException('Somebody decided this request meanwhile. Open it again.');
        }
    }

    protected static function trailAdd(int $id, ?string $step, string $action, ?int $userId = null, ?string $note = null): void
    {
        DB::table('shift_request_steps')->insert(['shift_request_id' => $id, 'step' => $step, 'action' => $action, 'user_id' => $userId === 0 ? null : ($userId ?? user()?->id),
            'note' => trim((string) $note) !== '' ? mb_substr(trim($note), 0, 500) : null, 'created_at' => now()]);
    }

    /** The bell of those it now waits for; at the HR step the HR team only, as for leave. */
    protected static function tellStep(object $request): void
    {
        $ids = LeaveApprovals::approvers((string) $request->step, (int) $request->user_id);

        if ($request->step === 'hr') {
            $ids = self::hrTeam($ids) ?: $ids;
        }

        foreach ($ids as $id) {
            self::tell($id, 'Shift change request: :name', ':when: :shift. Waiting for your decision.', $request);
        }
    }

    /** Of these people, those with the HR role. @return int[] */
    public static function hrTeam(array $ids): array
    {
        return DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('r.name', 'hr')->whereIn('ru.user_id', $ids ?: [0])
            ->pluck('ru.user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Those who approved an earlier step hear how it ended. */
    protected static function tellEarlier(object $request, string $title): void
    {
        $ids = DB::table('shift_request_steps')->where('shift_request_id', $request->id)->where('action', 'approved')->whereNotNull('user_id')->pluck('user_id')
            ->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === (int) user()?->id || $id === (int) $request->user_id);

        foreach ($ids as $id) {
            self::tell($id, $title, ':when: :shift.', $request);
        }
    }

    protected static function tell(int $userId, string $title, string $text, object $request, array $more = []): void
    {
        $url = (int) $request->user_id === $userId ? route('attendances.by_member', ['user_id' => $userId]) : route('shift-requests.index', ['open' => $request->id]);
        $params = $more + ['request_id' => (int) $request->id, 'name' => $request->name, 'when' => self::when($request), 'shift' => $request->shift_name];

        rescue(fn () => User::find($userId)?->notifyNow(new ShiftNotice('request', $title, $text, $params, $url)));
    }
}
