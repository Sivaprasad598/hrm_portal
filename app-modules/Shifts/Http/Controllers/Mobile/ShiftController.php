<?php

namespace AppModules\Shifts\Http\Controllers\Mobile;

use App\Http\Controllers\Api\Mobile\AttendanceController;
use App\Http\Controllers\Api\Mobile\MobileController;
use App\Services\Attendance\ShiftHistory;
use App\Services\Attendance\ShiftResolver;
use App\Services\Attendance\ShiftView;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Services\ShiftMonth;
use AppModules\Shifts\Services\ShiftRequests;
use AppModules\Shifts\Services\ShiftSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Shifts in the employee app: the shifts there are, the month with the shift and the attendance of every day, and the
 * employee's own shift change requests. The rules are the website's (ShiftRequests, My Attendance).
 */
class ShiftController extends MobileController
{
    /** The shifts an employee can ask for, and what a request may be. */
    public function index()
    {
        $today = ShiftHistory::today()->toDateString();
        $usual = ShiftHistory::usualShiftId((int) $this->me()->id, $today);

        $waiting = ShiftRequests::waitingFor();

        return $this->ok([
            'can_request' => ShiftSettings::employeesMayAsk(),
            // the Approvals screen: for those with a team and for HR, with the number waiting for their decision
            'can_approve' => ShiftRequests::isDecider(ShiftRequests::team(), $waiting),
            'waiting_for_me' => $waiting->count(),
            'usual_shift_id' => $usual,
            'request_kinds' => collect(ShiftRequests::KINDS)->map(fn ($label, $key) => ['kind' => $key, 'label' => $label])->values(),
            'max_days' => ShiftRequests::MAX_DAYS,
            'earliest_date' => $today,
            'shifts' => ShiftMonth::shifts()->map(fn ($s) => $this->shift($s) + ['is_usual' => (int) $s->id === $usual])->values(),
        ]);
    }

    /** A month, day by day: the shift, holiday, leave, a shift asked for, and the attendance (as payroll counts it). */
    public function month(Request $request)
    {
        // the attendance first: it checks month and year, and answers for days up to today
        $attendance = app(AttendanceController::class)->calendar($request)->getData(true)['data'];
        $month = ShiftMonth::build((int) $this->me()->id, sprintf('%04d-%02d', $attendance['year'], $attendance['month']));
        $counted = collect($attendance['days'])->keyBy('date');
        $resolver = ShiftResolver::shared((int) $this->me()->company_id ?: null);
        $days = [];

        foreach ($month['days'] as $date => $d) {
            $row = $d['employed'] ? $resolver->shiftOn((int) $this->me()->id, $date) : null;
            $worked = $date <= $month['today'] ? $counted->get($date) : null;

            $days[] = [
                'date' => $date,
                'weekday' => Carbon::parse($date)->format('l'),
                'when' => $date === $month['today'] ? 'today' : ($date < $month['today'] ? 'past' : 'coming'),
                'shift' => $row ? $this->shift($row) + ['working_day' => ShiftResolver::worksOn($row, $date)] : null,
                'holiday' => $d['holiday'],
                'leaves' => collect($d['leaves'])->map(fn ($l) => ['type' => $l->type_name, 'duration' => $l->duration, 'half' => $l->half_day_type,
                    'status' => $l->status, 'reason' => $l->reason])->values(),
                'requested_shift' => $d['asked'],          // a request still waiting for this day
                'attendance' => $worked ? array_diff_key($worked, array_flip(['date', 'weekday', 'shift', 'shift_hours', 'holiday', 'leaves'])) : null,
            ];
        }

        $end = array_key_last($month['days']);

        return $this->ok([
            'month' => $attendance['month'],
            'year' => $attendance['year'],
            'can_request' => ShiftSettings::employeesMayAsk(),
            'summary' => $attendance['summary'],
            'legend' => $attendance['legend'],
            'days' => $days,
            'shift_changes' => ShiftMonth::changes()->where('c.user_id', $this->me()->id)->where('c.date_from', '<=', $end)
                ->where(fn ($q) => $q->whereNull('c.date_to')->orWhere('c.date_to', '>=', $month['start']->toDateString()))->limit(50)->get()
                ->map(fn ($c) => ['from_date' => substr((string) $c->date_from, 0, 10), 'to_date' => $c->date_to ? substr((string) $c->date_to, 0, 10) : null,
                    'old_shift' => $c->old_shift, 'new_shift' => $c->new_shift, 'how' => ShiftMonth::KINDS[$c->kind] ?? $c->kind,
                    'changed_at' => $this->time($c->created_at)])->values(),
        ]);
    }

    /** The employee's own requests, newest first. */
    public function requests(Request $request)
    {
        $request->validate(['status' => ['nullable', Rule::in(array_keys(ShiftRequests::STATUSES))], 'per_page' => 'nullable|integer|between:1,100', 'page' => 'nullable|integer|min:1']);

        $page = ShiftRequests::query()->where('r.user_id', $this->me()->id)->when($request->status, fn ($q, $s) => $q->where('r.status', $s))
            ->orderByDesc('r.id')->paginate((int) ($request->per_page ?: 20));

        return $this->ok([
            'can_request' => ShiftSettings::employeesMayAsk(),
            'requests' => collect($page->items())->map(fn ($r) => $this->request($r))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $id)
    {
        return $this->ok($this->request($this->own($id), true));
    }

    public function store(Request $request)
    {
        if (is_string($request->dates)) {   // form data: "2026-12-24,2026-12-26"
            $request->merge(['dates' => array_values(array_filter(array_map('trim', explode(',', $request->dates))))]);
        }

        $request->validate([
            'kind' => ['required', Rule::in(array_keys(ShiftRequests::KINDS))],
            'shift_id' => 'required|integer',
            'dates' => 'required_if:kind,days|array|max:' . ShiftRequests::MAX_DAYS,
            'dates.*' => 'date_format:Y-m-d',
            'from_date' => 'required_if:kind,period,permanent|nullable|date_format:Y-m-d',
            'to_date' => 'required_if:kind,period|nullable|date_format:Y-m-d',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $id = ShiftRequests::submit($this->me(), $request->kind, (array) $request->dates, $request->from_date, $request->to_date, (int) $request->shift_id, $request->reason);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($this->request($this->own($id), true), 'Request sent.', 201);
    }

    public function withdraw(int $id)
    {
        $request = $this->own($id);

        try {
            ShiftRequests::withdraw($request);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok($this->request($this->own($id), true), 'Request withdrawn.');
    }

    // ------------------------------------------------------------------ helpers

    private function own(int $id): object
    {
        $request = ShiftRequests::find($id);
        abort_if(!$request || (int) $request->user_id !== (int) $this->me()->id, 404);

        return $request;
    }

    private function shift(object $s): array
    {
        $flexible = ($s->shift_type ?? '') === 'flexible';
        $off = ShiftResolver::isDayOff($s);

        return [
            'id' => is_numeric($s->id ?? null) ? (int) $s->id : null,
            'name' => $s->shift_name,
            'code' => $s->shift_short_code ?? null,
            'color' => $s->color ?: '#98a2b3',
            'type' => $s->shift_type ?? null,                                // strict | flexible
            'start' => !$flexible && !$off && $s->office_start_time ? substr((string) $s->office_start_time, 0, 5) : null,
            'end' => !$flexible && !$off && $s->office_end_time ? substr((string) $s->office_end_time, 0, 5) : null,
            'total_hours' => $flexible ? (float) $s->flexible_total_hours : null,
            'hours_text' => ShiftView::hours($s),
            'ends_next_day' => !$flexible && !$off && ShiftResolver::isOvernight($s),
            'working_days' => $this->weekdays($s),
        ];
    }

    /** @return string[] the days of the week the shift works, Monday first */
    private function weekdays(object $s): array
    {
        $open = array_map(fn ($d) => (int) $d % 7, json_decode((string) ($s->office_open_days ?? ''), true) ?: []);

        return array_values(array_map(fn ($d) => Carbon::getDays()[$d], array_filter([1, 2, 3, 4, 5, 6, 0], fn ($d) => in_array($d, $open, true))));
    }

    protected function request(object $r, bool $full = false): array
    {
        $waiting = $r->status === 'pending' && $r->step ? LeaveApprovals::label($r->step) : null;
        $result = json_decode((string) $r->result, true) ?: [];
        $trail = $full || $r->status === 'rejected' ? ShiftRequests::trail((int) $r->id) : collect();

        $out = [
            'id' => (int) $r->id,
            'kind' => $r->kind,                                              // days | period | permanent
            'kind_label' => ShiftRequests::KINDS[$r->kind] ?? $r->kind,
            'when' => ShiftRequests::when($r),
            'from_date' => substr((string) $r->date_from, 0, 10),
            'to_date' => $r->date_to ? substr((string) $r->date_to, 0, 10) : null,
            'dates' => $r->kind === 'days' ? ShiftRequests::days($r) : null,
            'shift' => ['id' => (int) $r->employee_shift_id, 'name' => $r->shift_name, 'color' => $r->color ?: '#98a2b3', 'hours_text' => $r->shift_name ? ShiftView::hours($r) : null],
            'current_shift' => $r->current_name,
            'reason' => $r->reason,
            'status' => $r->status,                                          // pending | approved | rejected | withdrawn
            'status_label' => $waiting ? 'Pending with ' . $waiting : (ShiftRequests::STATUSES[$r->status][0] ?? ucfirst($r->status)),
            'waiting_with' => $waiting,
            'reject_reason' => $trail->firstWhere('action', 'rejected')?->note,
            'days_not_changed' => collect($result['skipped'] ?? [])->map(fn ($why, $date) => ['date' => $date, 'reason' => $why])->values(),
            'can_withdraw' => $r->status === 'pending',
            'requested_at' => $this->time($r->created_at),
        ];

        if ($full) {
            $out['history'] = $trail->map(fn ($t) => ['action' => $t->action, 'step' => $t->step ? LeaveApprovals::label($t->step) : null,
                'by' => $t->user_name, 'note' => $t->note, 'at' => $this->time($t->created_at)])->values();
        }

        return $out;
    }
}
