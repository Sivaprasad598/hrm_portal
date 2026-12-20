<?php

namespace AppModules\Shifts\Services;

use App\Models\Holiday;
use App\Models\User;
use App\Services\Attendance\ShiftHistory;
use App\Services\Attendance\ShiftView;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One employee's month: the shift of every day, past and coming, with week offs, holidays, leave and open requests. */
class ShiftMonth
{
    /** @return array{start: Carbon, days: array, today: string} */
    public static function build(int $userId, ?string $month): array
    {
        $today = ShiftHistory::today();
        $start = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $month) ? Carbon::parse($month . '-01') : Carbon::parse($today->format('Y-m-01'));
        $end = $start->copy()->endOfMonth();
        $between = [$start->toDateString(), $end->toDateString()];
        $employee = User::with('employeeDetail')->find($userId)?->employeeDetail;
        $joined = $employee?->joining_date ? Carbon::parse($employee->joining_date)->toDateString() : null;
        $left = $employee?->last_date ? Carbon::parse($employee->last_date)->toDateString() : null;

        $holidays = Holiday::whereBetween('date', $between)->applicableTo($employee)->get()->mapWithKeys(fn ($h) => [Carbon::parse($h->date)->toDateString() => $h->occassion]);
        $leaves = DB::table('leaves as l')->leftJoin('leave_types as t', 't.id', '=', 'l.leave_type_id')->where('l.user_id', $userId)->whereIn('l.status', ['approved', 'pending'])
            ->whereBetween(DB::raw('date(l.leave_date)'), $between)->orderBy('l.id')
            ->get(['l.leave_date', 'l.status', 'l.duration', 'l.half_day_type', 'l.reason', 't.type_name'])->groupBy(fn ($l) => substr((string) $l->leave_date, 0, 10));
        $asked = [];

        foreach (ShiftRequests::query()->where('r.user_id', $userId)->where('r.status', 'pending')->get() as $r) {
            foreach ($r->kind === 'permanent' ? [substr((string) $r->date_from, 0, 10)] : ShiftRequests::days($r) as $d) {
                $asked[$d] = $r->shift_name;
            }
        }

        $days = [];

        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            $employed = (!$joined || $date >= $joined) && (!$left || $date <= $left);
            $days[$date] = ['shift' => $employed ? ShiftView::day($userId, $date) : null, 'employed' => $employed, 'holiday' => $holidays[$date] ?? null,
                'leaves' => $leaves[$date] ?? [], 'asked' => $asked[$date] ?? null];
        }

        return ['start' => $start, 'days' => $days, 'today' => $today->toDateString()];
    }

    /** "Casual · First half · Pending" */
    public static function leaveText(object $leave): string
    {
        $part = $leave->duration !== 'half day' ? 'Full day' : ($leave->half_day_type === 'second_half' ? 'Second half' : 'First half');

        return implode(' · ', [$leave->type_name ?: __('Leave'), __($part), $leave->status === 'pending' ? __('Pending') : __('Approved')]);
    }

    /** The log of shift changes, newest first. */
    public static function changes()
    {
        return DB::table('shift_change_logs as c')->join('users as u', 'u.id', '=', 'c.user_id')->leftJoin('employee_details as d', 'd.user_id', '=', 'c.user_id')
            ->leftJoin('users as b', 'b.id', '=', 'c.changed_by')->where('c.company_id', company()->id)->orderByDesc('c.id')
            ->select('c.*', 'u.name', 'd.employee_card_id as code', 'b.name as by_name');
    }

    public const KINDS = ['assigned' => 'Assigned by HR', 'roster' => 'Changed in the roster', 'rotation' => 'Shift rotation', 'request' => 'Shift request'];

    /** The shifts an employee can be on. */
    public static function shifts(): Collection
    {
        return DB::table('employee_shifts')->where('company_id', company()->id)->where('shift_name', '<>', 'Day Off')->orderBy('shift_name')->get();
    }
}
