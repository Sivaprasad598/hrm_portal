<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Events\RequestRegularisationEvent;
use App\Models\Attendance;
use App\Models\AttendanceRegularisation;
use App\Services\Attendance\CorrectionApprovals;
use App\Services\Payroll\AttendanceDays;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * My Team -> attendance corrections in the app (2026-12-31): the regularisation requests of the
 * people a manager approves for (HR: everybody), and deciding them - the website's rules.
 *
 * Steps as on the website (CorrectionApprovals): reporting manager, then HR; HR may decide ahead of
 * the manager. The final approval writes the day's attendance exactly as the website's
 * AttendanceController::acceptStatus does (the first punch of that day gets the asked times, or a
 * new one is made) and tells the employee (RequestRegularisationEvent); a rejection is final and
 * needs a reason, as rejectStatus. Nobody decides their own request.
 */
class TeamCorrectionController extends MobileController
{
    use TeamScope;

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,withdrawn,all',
            'waiting_for_me' => 'nullable|boolean',
            'user_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|between:1,100',
        ]);

        if ($refusal = $this->teamRefusal()) {
            return $refusal;
        }

        $mine = new AttendanceCorrectionController();
        $status = $request->status ?: 'pending';

        if ($request->boolean('waiting_for_me')) {
            $rows = CorrectionApprovals::waitingFor((int) auth()->id());
        } else {
            $team = $this->teamIds();
            $rows = AttendanceRegularisation::with('user:id,name,image')
                ->where('user_id', '!=', auth()->id())
                ->whereNotIn('user_id', \App\Services\Access\SystemAccounts::forApprovals())
                ->when($team !== null, fn ($q) => $q->whereIn('user_id', $team ?: [0]))
                ->where('date', '>=', now($this->tz())->subDays(120)->toDateString())
                ->orderByDesc('date')->orderByDesc('id')->get();
        }

        if ($request->user_id) {
            $rows = $rows->where('user_id', (int) $request->user_id);
        }

        $codes = $this->codes($rows->pluck('user_id')->all());
        $search = mb_strtolower(trim((string) $request->search));
        $items = $rows->map(fn ($r) => $this->item($mine, $r, $codes))
            ->when($search !== '', fn ($c) => $c->filter(fn ($i) => str_contains(mb_strtolower($i['employee']['name'] . ' ' . $i['employee']['employee_id']), $search)));
        $counts = collect(['pending', 'approved', 'rejected', 'withdrawn'])->mapWithKeys(fn ($s) => [$s => $items->where('status', $s)->count()]);
        $items = ($status === 'all' ? $items : $items->where('status', $status))->values();

        $perPage = (int) ($request->per_page ?: 20);
        $page = (int) ($request->page ?: 1);

        return $this->ok([
            'status' => $status,
            'counts' => $counts,
            'waiting_for_me' => CorrectionApprovals::waitingFor((int) auth()->id())->count(),
            'requests' => $items->forPage($page, $perPage)->values(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $items->count(),
            'last_page' => max(1, (int) ceil($items->count() / $perPage)),
        ]);
    }

    public function show(int $id)
    {
        $r = $this->seen($id);

        return $this->ok($this->full($r));
    }

    public function approve(Request $request, int $id)
    {
        $request->validate(['note' => 'nullable|string|max:1000']);
        $r = $this->seen($id);

        if ($fail = $this->undecidable($r)) {
            return $fail;
        }

        try {
            $result = DB::transaction(function () use ($r, $request) {
                if (CorrectionApprovals::approve($r, trim((string) $request->note) ?: null) === 'advanced') {
                    return 'advanced';
                }

                // As AttendanceController::acceptStatus
                $r->status = 'accept';
                $r->update();

                $attendance = Attendance::where('user_id', $r->user_id)->whereDate('clock_in_time', $r->date)->first();

                if (is_null($attendance)) {
                    $attendance = new Attendance();
                    $attendance->user_id = $r->user_id;
                }

                $attendance->clock_in_time = $r->clock_in_time;
                $attendance->clock_out_time = $r->clock_out_time;
                $attendance->working_from = $r->working_from;
                $attendance->work_from_type = $r->working_from;
                $attendance->employee_shift_id = $r->employee_shift_id;
                $attendance->save();

                return 'approved';
            });
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 403);
        }

        if ($result === 'approved') {
            event(new RequestRegularisationEvent($r->fresh()));
        }

        return $this->ok($this->full($r->fresh()) + ['outcome' => $result],
            $result === 'advanced' ? 'Approved. It now goes to HR.' : 'Correction approved. The attendance is updated.');
    }

    public function reject(Request $request, int $id)
    {
        $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Give the reason for rejecting it.']);
        $r = $this->seen($id);

        if ($fail = $this->undecidable($r)) {
            return $fail;
        }

        try {
            DB::transaction(function () use ($r, $request) {
                CorrectionApprovals::reject($r, trim((string) $request->reason));
                // As AttendanceController::rejectStatus
                $r->status = 'reject';
                $r->reject_reason = trim((string) $request->reason);
                $r->update();
            });
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 403);
        }

        event(new RequestRegularisationEvent($r->fresh()));

        return $this->ok($this->full($r->fresh()) + ['outcome' => 'rejected'], 'Correction rejected.');
    }

    // ------------------------------------------------------------------ helpers

    /** The request, if this person may see it (their team's, HR's, or waiting for them); 404 otherwise. */
    private function seen(int $id): AttendanceRegularisation
    {
        $r = AttendanceRegularisation::with('user:id,name,image')->find($id);

        abort_if(!$r || (int) $r->user_id === (int) auth()->id(), 404);
        abort_unless($this->inTeam((int) $r->user_id) || CorrectionApprovals::canAct($r), 404);

        return $r;
    }

    private function undecidable(AttendanceRegularisation $r)
    {
        if ($r->status !== 'pending' || ($r->approval_step ?: 'hr') === CorrectionApprovals::DONE) {
            return $this->fail('This request is already decided or withdrawn. Reload the list.', 409);
        }

        if (!CorrectionApprovals::canAct($r)) {
            return $this->fail('This request is waiting for the ' . CorrectionApprovals::who($r->approval_step) . '.', 403);
        }

        return null;
    }

    private function codes(array $userIds)
    {
        return DB::table('employee_details')->whereIn('user_id', $userIds ?: [0])->pluck('employee_id', 'user_id');
    }

    private function item(AttendanceCorrectionController $mine, AttendanceRegularisation $r, $codes): array
    {
        return [
            'employee' => [
                'id' => (int) $r->user_id,
                'name' => $r->user?->name,
                'employee_id' => $codes[$r->user_id] ?? null,
                'photo_url' => $r->user?->image_url,
            ],
        ] + $mine->row($r) + [
            'can_decide' => CorrectionApprovals::canAct($r) !== null,
            'deciding_ahead' => CorrectionApprovals::canAct($r) === 'override',
        ];
    }

    /** With the history and what the day shows now (before the correction). */
    private function full(AttendanceRegularisation $r): array
    {
        $tz = $this->tz();
        $day = Carbon::parse($r->date, $tz)->startOfDay();
        $now = (new AttendanceDays($tz))->forRange((int) $r->user_id, $day, $day)['days'][0] ?? null;
        $time = fn ($v) => $v ? substr((string) $v, 11, 5) : null;

        return $this->item(new AttendanceCorrectionController(), $r, $this->codes([(int) $r->user_id]))
            + ['history' => (new AttendanceCorrectionController())->row($r, true)['history']]
            + ['day_now' => $now ? [
                'status' => $now['status'],
                'shift' => $now['shift'] ?? null,
                'shift_hours' => $now['shift_hours'] ?? null,
                'first_in' => $time($now['first_in'] ?? null),
                'last_out' => $time($now['last_out'] ?? null),
                'worked_minutes' => (int) round(($now['seconds'] ?? 0) / 60),
            ] : null];
    }
}
