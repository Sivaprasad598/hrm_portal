<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Services\Employee\PersonalDashboard;
use App\Services\Payroll\AttendanceDays;
use App\Services\Payroll\PayPeriod;
use Carbon\Carbon;

/**
 * The app's home screen in one call (2026-12-31): the same parts as the website's employee
 * dashboard (PersonalDashboard) - this salary period, leave balance, last payslip, holidays,
 * celebrations, OT balance - plus today's clock status and what waits for the person to decide.
 *
 * This month is counted up to yesterday; today is shown on its own and never counted as LOP
 * while it is still going (a day in progress looked like a half day or an absence).
 */
class DashboardController extends MobileController
{
    public function index()
    {
        $user = $this->me();
        $tz = $this->tz();
        $today = now($tz)->startOfDay();
        $parts = (new PersonalDashboard())->build($user);
        // a leave the employee withdrew is stored as rejected with this reason: show it as withdrawn, like GET /leaves
        $withdrawn = \Illuminate\Support\Facades\DB::table('leaves')->whereIn('id', collect($parts['requests'] ?? [])->pluck('id')->filter()->all() ?: [0])
            ->where('reject_reason', 'like', LeaveWithdrawController::REASON . '%')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $this->ok([
            'date' => $today->toDateString(),
            'employee' => ['id' => $user->id, 'name' => $user->name, 'photo_url' => $user->image_url],
            'today' => $this->today(),
            'this_month' => $this->month($user->id, $today, $tz),
            'leave_balance' => collect($parts['leave'] ?? [])->map(fn ($l) => [
                'name' => $l['name'], 'code' => $l['code'], 'remaining' => $l['remaining'], 'allowed' => $l['given'], 'color' => $l['color'],
            ])->values(),
            'leave_requests' => collect($parts['requests'] ?? [])->map(fn ($r) => [
                'id' => $r['id'] ?? null, 'type' => $r['type'] ?? null, 'date' => isset($r['date']) ? Carbon::parse($r['date'])->toDateString() : null,
                'half_day' => (bool) ($r['half'] ?? false), 'status' => in_array((int) ($r['id'] ?? 0), $withdrawn, true) ? 'withdrawn' : ($r['status'] ?? null), 'waiting_with' => $r['waiting_on'] ?? null,
            ])->values(),
            'last_payslip' => $parts['payslip'] ? [
                'id' => $parts['payslip']['id'], 'month' => $parts['payslip']['month'], 'net_pay' => round((float) $parts['payslip']['net'], 2),
            ] : null,
            'overtime_balance_hours' => $parts['otBank'] !== null ? round((float) $parts['otBank'], 2) : null,
            'upcoming_holidays' => collect($parts['holidays'] ?? [])->map(fn ($h) => [
                'name' => $h['name'], 'date' => Carbon::parse($h['date'])->toDateString(),
            ])->values(),
            'celebrations' => collect($parts['celebrations'] ?? [])->map(fn ($c) => [
                'name' => $c['me'] ? 'You' : $c['name'], 'what' => $c['what'], 'type' => $c['what'] === 'Birthday' ? 'birthday' : 'work_anniversary',
                'date' => $today->copy()->addDays($c['in'])->toDateString(), 'in_days' => $c['in'], 'is_me' => $c['me'],
            ])->values(),
            'assets_held' => count($parts['assets'] ?? []),
            'approvals_waiting' => ApprovalsController::counts(),
        ]);
    }

    /** Today's clock status, from the attendance screen's own answer. */
    private function today(): ?array
    {
        $data = app(AttendanceController::class)->today()->getData(true)['data'] ?? null;

        return $data ? [
            'shift' => $data['shift'],
            'clocked_in' => $data['clocked_in'],
            'on_break' => $data['on_break'],
            'worked_minutes' => $data['worked_minutes'],
            'clock_status' => $data['clock_status'],
            'requirements' => $data['requirements'],
            'can_clock_in' => $data['can_clock_in'],
        ] : null;
    }

    /** The salary period up to yesterday, as payroll counts it. */
    private function month(int $userId, Carbon $today, string $tz): array
    {
        $cycle = PayPeriod::containing($today);
        $until = $today->copy()->subDay();
        $base = ['period_start' => $cycle->start->toDateString(), 'period_end' => $cycle->end->toDateString(),
            'counted_until' => null, 'days_counted' => 0, 'days_paid' => 0.0, 'lop_days' => 0.0, 'late_marks' => 0,
            'note' => 'Today is not counted until it is over.'];

        if ($until->lt($cycle->start)) {
            return $base;
        }

        $count = (new AttendanceDays($tz))->forRange($userId, $cycle->start, $until);
        $b = $count['breakdown'];

        return [
            'counted_until' => $until->toDateString(),
            'days_counted' => (int) $count['working_days'],
            'days_paid' => (float) $count['days_present'],
            'lop_days' => round(max(0, $count['working_days'] - $count['days_present']), 2),
            'late_marks' => (int) ($b['late_marks'] ?? 0) + (int) ($b['late_half_days'] ?? 0),
        ] + $base;
    }
}
