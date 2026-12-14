<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\ProjectTrackerSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a person cost in a month, for project profit (App\Services\Tracker\ProjectFinance::hourlyCost asks here when
 * this module is present). Added 2026-12-14 (money additions).
 *
 *   contract rate  a rate in tracker_cost_rates covering the month: every hour costs that rate (replaces the salary)
 *   payslip        gross + employer PF + ESI, plus the overtime paid on it (its "OT ..." earnings) - actual
 *   no payslip     the monthly salary, plus the overtime banked that month (ot_daily) at the salary's hourly value - estimated
 *
 * The month's cost is spread over the hours the person had (capacity) or, when they logged more on projects than that,
 * over the hours logged: the cost is shared out, never counted twice.
 */
class StaffCost
{
    private static ?bool $ready = null;

    private static array $logged = [];

    private static array $otOn = [];

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('tracker_cost_rates');
    }

    /** For tests and after settings change in the same request. */
    public static function forget(): void
    {
        self::$ready = null;
        self::$logged = [];
        self::$otOn = [];
    }

    /**
     * @return array{0: float, 1: bool, 2: float, 3: string} cost of the month, actual (not estimated), hours to spread it over, source (rate|payslip|salary)
     */
    public static function month(int $userId, Carbon $month, float $capacity): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $hours = max($capacity, self::loggedHours($userId, $from));

        $rate = self::rate($userId, $from, $to);
        if ($rate !== null) {
            return [$rate * $hours, true, $hours, 'rate'];
        }

        $slip = DB::table('payslips')->where('user_id', $userId)->whereNull('deleted_at')
            ->whereRaw("DATE_FORMAT(period_end, '%Y-%m') = ?", [$from->format('Y-m')])->orderByDesc('id')->first(['id', 'company_id', 'gross', 'employer_pf', 'employer_esi']);

        if ($slip) {
            $cost = (float) $slip->gross + (float) $slip->employer_pf + (float) $slip->employer_esi;
            if (self::overtimeOn((int) $slip->company_id)) {
                $cost += self::overtimePaid((int) $slip->id);
            }

            return [$cost, true, $hours, 'payslip'];
        }

        $user = DB::table('users')->where('id', $userId)->first(['monthly_salary', 'company_id']);
        $salary = (float) ($user->monthly_salary ?? 0);
        if ($salary > 0 && $capacity > 0 && self::overtimeOn((int) ($user->company_id ?? 0))) {
            $salary += self::overtimeBanked($userId, $from, $to) * $salary / $capacity;
        }

        return [$salary, false, $hours, 'salary'];
    }

    /** The contract rate covering any of the month (the latest one starting), or null. */
    public static function rate(int $userId, Carbon $from, Carbon $to): ?float
    {
        $rate = DB::table('tracker_cost_rates')->where('user_id', $userId)->where('from_date', '<=', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('to_date')->orWhere('to_date', '>=', $from->toDateString()))
            ->orderByDesc('from_date')->orderByDesc('id')->value('hourly_rate');

        return $rate !== null ? (float) $rate : null;
    }

    /** Overtime paid on a payslip: its earnings named OT / overtime ("OT encashed (20h)", "Add On's / OT"). */
    public static function overtimePaid(int $payslipId): float
    {
        if (!Schema::hasTable('payslip_components')) {
            return 0;
        }

        return (float) DB::table('payslip_components')->where('payslip_id', $payslipId)->where('kind', 'earning')->get(['label', 'amount'])
            ->filter(fn ($c) => self::isOvertime((string) $c->label))->sum('amount');
    }

    public static function isOvertime(string $label): bool
    {
        return (bool) preg_match('/\bOT\b|overtime/i', $label);
    }

    /** Overtime hours banked in the month (already weighted by their rate: 4 h at 1.5x = 6). */
    public static function overtimeBanked(int $userId, Carbon $from, Carbon $to): float
    {
        if (!Schema::hasTable('ot_daily')) {
            return 0;
        }

        return (float) DB::table('ot_daily')->where('user_id', $userId)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->sum('bank_minutes') / 60;
    }

    /** Hours the person logged on all projects in the month. */
    public static function loggedHours(int $userId, Carbon $from): float
    {
        $key = $userId . '|' . $from->format('Y-m');

        return self::$logged[$key] ??= (float) DB::table('project_time_logs')->where('user_id', $userId)
            ->whereBetween('start_time', [$from->copy()->startOfMonth(), $from->copy()->endOfMonth()])->sum('total_minutes') / 60;
    }

    public static function overtimeOn(int $companyId): bool
    {
        if (!$companyId) {
            return true;
        }

        return self::$otOn[$companyId] ??= (bool) (ProjectTrackerSetting::forCompany($companyId)->ot_cost ?? true);
    }
}
