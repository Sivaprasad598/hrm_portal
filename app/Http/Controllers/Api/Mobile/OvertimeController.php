<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\Payroll\OtBank;
use App\Services\Payroll\PayPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * My Overtime in the app (2026-12-31): the OT bank balance, the overtime of a salary period day by
 * day, and what was used (to cover loss of pay, encashed, corrected) - the same figures as
 * Payroll -> OT Hours (ot_daily, ot_ledger, past records), for the signed-in employee only.
 *
 * Bank hours are overtime x its rate (a week-off hour at 1.5x is 1.5 bank hours).
 */
class OvertimeController extends MobileController
{
    public function index(Request $request)
    {
        $request->validate([
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);

        $me = $this->me();
        $bank = new OtBank();

        if (!$bank->enabled((int) $me->company_id)) {
            return $this->ok(['enabled' => false], 'Overtime is not tracked for your company.');
        }

        $current = PayPeriod::containing(now($this->tz()));
        $period = $request->month
            ? PayPeriod::forMonth((int) $request->month, (int) ($request->year ?: $current->end->year))
            : $current;
        $from = $period->start->toDateString();
        $to = $period->end->toDateString();
        $dayHours = $bank->dayHours((int) $me->company_id);
        $balance = round($bank->balance((int) $me->id), 2);
        $time = fn ($v) => $v ? substr((string) $v, 11, 5) : null;

        $days = DB::table('ot_daily')->where('user_id', $me->id)->whereBetween('date', [$from, $to])->orderBy('date')->get()
            ->map(fn ($d) => [
                'date' => substr((string) $d->date, 0, 10),
                'day_type' => $d->day_type,                  // weekday | weekend | holiday
                'first_in' => $time($d->first_in),
                'last_out' => $time($d->last_out),
                'worked_minutes' => (int) $d->worked_minutes,
                'ot_minutes' => (int) $d->ot_minutes,
                'rate' => (float) $d->rate,
                'bank_hours' => round($d->bank_minutes / 60, 2),
                'note' => $d->note,
            ])->values();

        $movements = $bank->history((int) $me->id)->take(24)->map(fn ($l) => [
            'period' => PayPeriod::containing(\Carbon\Carbon::parse($l->period_start)->addDays(5))->label,
            'type' => $l->type,                              // earned | compensated | encashed | adjusted
            'label' => match ($l->type) {
                OtBank::COMPENSATED => 'Used to cover loss of pay',
                OtBank::ENCASHED => OtBank::ENCASH_LABEL,
                OtBank::ADJUSTED => 'Corrected by HR',
                default => ucfirst((string) $l->type),
            },
            'hours' => round((float) $l->hours, 2),
            'days' => $l->days !== null ? round((float) $l->days, 2) : null,
            'amount' => $l->amount !== null ? round((float) $l->amount, 2) : null,
            'payslip_number' => $l->payslip_number,
            // in the balance once the payslip is issued (or a leave is linked); HR corrections count at once
            'counted' => $l->type === OtBank::ADJUSTED || $l->payslip_id !== null || $l->leave_id !== null,
            'note' => $l->note,
            'at' => $this->time($l->created_at),
        ])->values();

        return $this->ok([
            'enabled' => true,
            'balance_hours' => $balance,
            'balance_days' => $dayHours > 0 ? round($balance / $dayHours, 2) : null,
            'day_hours' => $dayHours,
            'period' => ['label' => $period->label, 'start' => $from, 'end' => $to],
            'period_totals' => [
                'ot_hours' => round($days->sum('ot_minutes') / 60, 2),
                'bank_hours' => round($days->sum('bank_hours'), 2),
                'days_with_ot' => $days->where('ot_minutes', '>', 0)->count(),
            ],
            'days' => $days,
            'movements' => $movements,
        ]);
    }
}
