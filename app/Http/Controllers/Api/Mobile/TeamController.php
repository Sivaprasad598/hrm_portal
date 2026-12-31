<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\User;
use App\Services\Payroll\AttendanceDays;
use App\Services\Payroll\PayPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * My Team in the app (2026-12-31): the people a manager looks after (HR: everybody), where each
 * of them stands today, and one member's summary. Read only; the figures come from the same
 * counting as payroll (AttendanceDays), so the app, the website and the payslip agree.
 */
class TeamController extends MobileController
{
    use TeamScope;

    /** Today's states, in the order the app lists them. */
    const STATES = [
        'clocked_in' => 'In',
        'clocked_out' => 'Clocked out',
        'on_leave' => 'On leave',
        'half_day_leave' => 'Half-day leave',
        'not_in' => 'Not in yet',
        'week_off' => 'Week off',
        'holiday' => 'Holiday',
    ];

    /** GET team/members: the team with where each stands today. */
    public function members(Request $request)
    {
        return $this->list($request, false);
    }

    /** GET team/attendance/today: the same list, by today's state, with counts. */
    public function today(Request $request)
    {
        return $this->list($request, true);
    }

    /** GET team/members/{user}: one member: details, today, this pay period so far, leave balance, what is waiting. */
    public function member(int $user)
    {
        if ($refusal = $this->teamRefusal()) {
            return $refusal;
        }

        abort_unless($this->inTeam($user), 404);
        $member = User::withoutGlobalScopes()->with('employeeDetail.designation', 'employeeDetail.department')->find($user);
        abort_if(!$member || $member->status !== 'active', 404);

        $tz = $this->tz();
        $today = now($tz)->startOfDay();
        $state = $this->states([$user], $today)[$user] ?? null;
        $cycle = PayPeriod::containing($today);
        $yesterday = $today->copy()->subDay();
        $month = null;

        if ($yesterday->gte($cycle->start)) {
            $count = (new AttendanceDays($tz))->forRange($user, $cycle->start->copy(), $yesterday);
            $b = $count['breakdown'];
            $month = [
                'counted_until' => $yesterday->toDateString(),
                'days_counted' => $count['working_days'],
                'days_paid' => (float) $count['days_present'],
                'lop_days' => round(max(0, $count['working_days'] - $count['days_present']), 2),
                'paid_leave_days' => (float) ($b['paid_leave'] ?? 0),
                'absent_days' => (float) ($b['absent'] ?? 0),
                'late_marks' => (int) ($b['late_marks'] ?? 0),
            ];
        }

        $ed = $member->employeeDetail;
        $balance = (new LeaveController())->balanceFor($member);

        return $this->ok([
            'employee' => $this->person($member, $ed),
            'today' => $state,
            'this_month' => ($month ?? ['counted_until' => null]) + ['period_start' => $cycle->start->toDateString(), 'period_end' => $cycle->end->toDateString(),
                'note' => 'Today is not counted until it is over.'],
            'leave_balance' => $balance,
            'upcoming_leave' => DB::table('leaves as l')->leftJoin('leave_types as t', 't.id', '=', 'l.leave_type_id')
                ->where('l.user_id', $user)->whereIn('l.status', ['approved', 'pending'])
                ->whereBetween('l.leave_date', [$today->toDateString(), $today->copy()->addDays(60)->toDateString()])
                ->orderBy('l.leave_date')->limit(20)
                ->get(['l.id', 'l.leave_date', 'l.duration', 'l.half_day_type', 'l.status', 't.type_name'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'date' => substr((string) $l->leave_date, 0, 10), 'type' => $l->type_name,
                    'half_day' => $l->duration === 'half day' ? $l->half_day_type : null, 'status' => $l->status])->values(),
            'waiting' => [
                'leaves' => DB::table('leaves')->where('user_id', $user)->where('status', 'pending')->distinct()->count(DB::raw('COALESCE(unique_id, id)')),
                'attendance_corrections' => DB::table('attendance_regularisations')->where('user_id', $user)->where('status', 'pending')->count(),
            ],
            'links' => [
                'attendance' => 'GET /team/members/' . $user . '/attendance',
                'leaves' => 'GET /team/leaves?status=all&user_id=' . $user,
                'attendance_corrections' => 'GET /team/attendance-corrections?status=all&user_id=' . $user,
            ],
        ]);
    }

    // ------------------------------------------------------------------ helpers

    private function list(Request $request, bool $byState)
    {
        $request->validate([
            'state' => 'nullable|in:' . implode(',', array_keys(self::STATES)) . ',late',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|between:1,200',
        ]);

        if ($refusal = $this->teamRefusal()) {
            return $refusal;
        }

        $ids = $this->teamMemberIds();
        $search = trim((string) $request->search);
        $people = User::withoutGlobalScopes()->with('employeeDetail.designation', 'employeeDetail.department')
            ->whereIn('id', $ids ?: [0])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$search%")
                ->orWhereHas('employeeDetail', fn ($e) => $e->where('employee_id', 'like', "%$search%"))))
            ->orderBy('name')->get();

        $tz = $this->tz();
        $states = $this->states($people->pluck('id')->map(fn ($id) => (int) $id)->all(), now($tz)->startOfDay());
        $rows = $people->map(fn ($p) => $this->person($p, $p->employeeDetail) + ['today' => $states[(int) $p->id] ?? null]);

        $counts = collect(array_keys(self::STATES))->mapWithKeys(fn ($s) => [$s => $rows->where('today.state', $s)->count()])
            ->put('late', $rows->where('today.late', true)->count());

        if ($request->state) {
            $rows = $request->state === 'late' ? $rows->where('today.late', true) : $rows->where('today.state', $request->state);
        }

        if ($byState) {
            $order = array_flip(array_keys(self::STATES));
            $rows = $rows->sortBy(fn ($r) => [$order[$r['today']['state'] ?? 'not_in'] ?? 9, $r['name']]);
        }

        $rows = $rows->values();
        $perPage = (int) ($request->per_page ?: 50);
        $page = (int) ($request->page ?: 1);

        return $this->ok([
            'date' => now($tz)->toDateString(),
            'counts' => $counts,
            'states' => collect(self::STATES)->map(fn ($label, $key) => ['state' => $key, 'label' => $label])->values(),
            'members' => $rows->forPage($page, $perPage)->values(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $rows->count(),
            'last_page' => max(1, (int) ceil($rows->count() / $perPage)),
        ]);
    }

    private function person(User $p, $ed): array
    {
        return [
            'id' => (int) $p->id,
            'name' => $p->name,
            'employee_id' => $ed?->employee_id,
            'photo_url' => $p->image_url,
            'designation' => $ed?->designation?->name,
            'division' => $ed?->department?->team_name,
            'mobile' => $p->mobile,
            'email' => $p->email,
            'reports_to_me' => (int) ($ed?->reporting_to) === (int) auth()->id(),
        ];
    }

    /**
     * Where each person stands today: user id => {state, label, first_in, last_out, worked_minutes, late, shift, leave}.
     *
     * @param  int[]  $ids
     */
    private function states(array $ids, Carbon $today): array
    {
        if (!$ids) {
            return [];
        }

        $tz = $this->tz();
        $days = new AttendanceDays($tz);
        $days->preload($ids, $today, $today);
        $date = $today->toDateString();
        [$fromUtc, $toUtc] = [$today->copy()->timezone(config('app.timezone')), $today->copy()->endOfDay()->timezone(config('app.timezone'))];

        $sessions = DB::table('attendances')->whereIn('user_id', $ids)->whereBetween('clock_in_time', [$fromUtc, $toUtc])
            ->orderBy('clock_in_time')->get(['user_id', 'clock_in_time', 'clock_out_time', 'late'])->groupBy('user_id');
        $leaves = DB::table('leaves as l')->leftJoin('leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->whereIn('l.user_id', $ids)->where('l.leave_date', $date)->where('l.status', 'approved')
            ->get(['l.user_id', 'l.duration', 'l.half_day_type', 't.type_name'])->keyBy('user_id');
        $local = fn ($v) => $v ? Carbon::parse($v, config('app.timezone'))->timezone($tz)->format('H:i') : null;

        $out = [];

        foreach ($ids as $id) {
            $day = $days->forRange($id, $today, $today)['days'][0] ?? [];
            $mine = $sessions[$id] ?? collect();
            $leave = $leaves[$id] ?? null;
            $open = $mine->contains(fn ($s) => $s->clock_out_time === null);
            $worked = (int) round($mine->sum(fn ($s) => Carbon::parse($s->clock_in_time)->diffInSeconds($s->clock_out_time ? Carbon::parse($s->clock_out_time) : now())) / 60);

            $state = match (true) {
                $open => 'clocked_in',
                $mine->isNotEmpty() => 'clocked_out',
                $leave && $leave->duration === 'half day' => 'half_day_leave',
                (bool) $leave => 'on_leave',
                ($day['status'] ?? null) === 'holiday' => 'holiday',
                ($day['status'] ?? null) === 'week_off' => 'week_off',
                default => 'not_in',
            };

            $out[$id] = [
                'state' => $state,
                'label' => self::STATES[$state],
                'first_in' => $local($mine->first()?->clock_in_time),
                'last_out' => $open ? null : $local($mine->last()?->clock_out_time),
                'worked_minutes' => $worked,
                'late' => $mine->isNotEmpty() && ($mine->first()->late ?? 'no') === 'yes',
                'shift' => $day['shift'] ?? null,
                'shift_hours' => $day['shift_hours'] ?? null,
                'leave' => $leave ? ['type' => $leave->type_name, 'half' => $leave->duration === 'half day' ? $leave->half_day_type : null] : null,
            ];
        }

        return $out;
    }
}
