<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\AttendanceRegularisation;
use App\Models\AttendanceSetting;
use App\Services\Attendance\CorrectionApprovals;
use App\Services\Attendance\ShiftResolver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Attendance corrections from the app (2026-12-31): asking for a day's clock-in / clock-out
 * to be put right - a forgotten clock-out, a missed punch - and following it.
 *
 * The same request the website's My Attendance sends (AttendanceController::regularisationStore):
 * the reporting manager decides first, then HR (CorrectionApprovals); only HR's approval writes
 * the attendance. Own requests only. A pending request can be withdrawn; it is closed with the
 * reason "Withdrawn by the employee" and stays in the history.
 *
 * Status in the answers: pending | approved | rejected | withdrawn (stored as pending / accept / reject).
 */
class AttendanceCorrectionController extends MobileController
{
    const WITHDRAWN = 'Withdrawn by the employee';

    /** How far back a correction may be asked for. */
    const MAX_DAYS_BACK = 62;

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:pending,approved,rejected,withdrawn',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|between:1,100',
        ]);

        $rows = AttendanceRegularisation::where('user_id', $this->me()->id)->orderByDesc('date')->orderByDesc('id')->get();
        $items = $rows->map(fn ($r) => $this->row($r));
        $counts = collect(['pending', 'approved', 'rejected', 'withdrawn'])->mapWithKeys(fn ($s) => [$s => $items->where('status', $s)->count()]);

        if ($request->status) {
            $items = $items->where('status', $request->status)->values();
        }

        $perPage = (int) ($request->per_page ?: 20);
        $page = (int) ($request->page ?: 1);

        return $this->ok([
            'requests' => $items->forPage($page, $perPage)->values(),
            'counts' => $counts,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $items->count(),
            'last_page' => max(1, (int) ceil($items->count() / $perPage)),
        ]);
    }

    public function show(int $id)
    {
        return $this->ok($this->row($this->own($id), true));
    }

    public function store(Request $request)
    {
        $tz = $this->tz();
        $today = now($tz)->toDateString();

        $request->validate([
            'date' => 'required|date_format:Y-m-d|before_or_equal:' . $today . '|after_or_equal:' . now($tz)->subDays(self::MAX_DAYS_BACK)->toDateString(),
            'clock_in' => 'required|date_format:H:i',
            'clock_out' => 'nullable|date_format:H:i',
            'work_from_type' => 'nullable|in:office,home,other',
            'other_location' => 'nullable|required_if:work_from_type,other|string|max:150',
            'reason' => 'required|string|max:1000',
        ], [
            'date.before_or_equal' => 'A correction is for a day that has passed or today.',
            'date.after_or_equal' => 'A correction can be asked for up to ' . self::MAX_DAYS_BACK . ' days back.',
        ]);

        $user = $this->me();
        $date = $request->date;

        if (AttendanceRegularisation::where('user_id', $user->id)->where('date', $date)->where('status', 'pending')->exists()) {
            return $this->fail('You already have a pending correction for ' . Carbon::parse($date)->format('d M Y') . '. Withdraw it first to send a new one.', 409);
        }

        $clockIn = Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $request->clock_in, $tz);
        $clockOut = $request->clock_out ? Carbon::createFromFormat('Y-m-d H:i', $date . ' ' . $request->clock_out, $tz) : null;

        // Out before in: a night shift that ends the next day (as the website reads it)
        if ($clockOut && $clockOut->lte($clockIn)) {
            $clockOut->addDay();
        }

        if ($clockIn->gt(now($tz))) {
            return $this->fail('The clock-in time has not come yet.', 422, ['clock_in' => ['The clock-in time has not come yet.']]);
        }

        if ($clockOut && $clockOut->gt(now($tz))) {
            return $this->fail('The clock-out time has not come yet.', 422, ['clock_out' => ['The clock-out time has not come yet.']]);
        }

        $shift = ShiftResolver::shared($user->company_id)->shiftOn($user->id, $date);
        $shiftId = is_numeric($shift->id ?? null) ? (int) $shift->id : (int) (AttendanceSetting::first()?->shift?->id ?? 0);

        $correction = new AttendanceRegularisation();
        $correction->user_id = $user->id;
        $correction->date = $date;
        $correction->clock_in_time = $clockIn->copy()->timezone(config('app.timezone'));
        $correction->clock_out_time = $clockOut?->copy()->timezone(config('app.timezone'));
        $correction->working_from = $request->input('work_from_type', 'office');
        $correction->other_location = $request->other_location;
        $correction->reason = $request->reason;
        $correction->employee_shift_id = $shiftId ?: null;
        $correction->save();

        // The reporting manager decides first, then HR; each hears when it is their turn
        CorrectionApprovals::start($correction);

        return $this->ok($this->row($correction->fresh(), true), 'Correction request sent.', 201);
    }

    public function withdraw(Request $request, int $id)
    {
        $request->validate(['note' => 'nullable|string|max:500']);
        $correction = $this->own($id);

        if ($correction->status !== 'pending') {
            return $this->fail('Only a pending request can be withdrawn; this one is already ' . $this->status($correction) . '.', 409);
        }

        $note = trim((string) $request->note);

        DB::transaction(function () use ($correction, $note) {
            $step = $correction->approval_step ?: 'hr';
            $correction->forceFill([
                'status' => 'reject',
                'reject_reason' => self::WITHDRAWN . ($note !== '' ? ': ' . mb_substr($note, 0, 400) : ''),
                'approval_step' => 'done',
            ])->save();

            DB::table('attendance_regularisation_approvals')->insert([
                'regularisation_id' => $correction->id, 'step' => $step, 'action' => 'withdrawn',
                'user_id' => $this->me()->id, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null, 'created_at' => now(),
            ]);
        });

        return $this->ok($this->row($correction->fresh(), true), 'Correction request withdrawn.');
    }

    // ------------------------------------------------------------------ helpers

    private function own(int $id): AttendanceRegularisation
    {
        $correction = AttendanceRegularisation::where('user_id', $this->me()->id)->find($id);
        abort_if(!$correction, 404);

        return $correction;
    }

    private function status(AttendanceRegularisation $r): string
    {
        return match ($r->status) {
            'accept' => 'approved',
            'reject' => str_starts_with((string) $r->reject_reason, self::WITHDRAWN) ? 'withdrawn' : 'rejected',
            default => 'pending',
        };
    }

    /** One request as the app shows it (also used for a team member's request). */
    public function row(AttendanceRegularisation $r, bool $full = false): array
    {
        $status = $this->status($r);
        $local = fn ($v) => $v ? Carbon::parse($v)->timezone($this->tz()) : null;
        $in = $local($r->clock_in_time);
        $out = $local($r->clock_out_time);
        $waiting = $status === 'pending' ? ($r->approval_step ?: 'hr') : null;

        $row = [
            'id' => $r->id,
            'date' => Carbon::parse($r->date)->toDateString(),
            'clock_in' => $in?->format('H:i'),
            'clock_out' => $out?->format('H:i'),
            'clock_out_next_day' => $in && $out && $out->toDateString() !== $in->toDateString(),
            'work_from' => $r->working_from,
            'other_location' => $r->other_location,
            'reason' => $r->reason,
            'status' => $status,
            'status_label' => $waiting ? 'Pending with ' . CorrectionApprovals::who($waiting) : ucfirst($status),
            'waiting_with' => $waiting ? CorrectionApprovals::label($waiting) : null,
            'reject_reason' => $status === 'rejected' ? $r->reject_reason : null,
            'applied_at' => $this->time($r->created_at),
        ];

        if ($full) {
            $row['history'] = CorrectionApprovals::trail($r)->map(fn ($a) => [
                'step' => CorrectionApprovals::label($a->step) ?: $a->step,
                'action' => $a->action,
                'by' => $a->user_name,
                'note' => $a->note,
                'at' => $this->time($a->created_at),
            ])->values();
        }

        return $row;
    }
}
