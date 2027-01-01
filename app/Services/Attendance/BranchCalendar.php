<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Branch-wise attendance (2026-12-31): which branch a person is in on a date, and that branch's rules
 * from its start date - default shift, week offs, holidays and clock-in rules (Settings > Branch Attendance).
 *
 * Week offs are {ISO weekday: "all" | [which ones in the month]}: {"6":[2,4],"7":"all"} is the 2nd and 4th
 * Saturday and every Sunday. A branch with no week offs set keeps the shift's own working days, as before.
 *
 * ShiftResolver asks here, so everything that measures a day (payroll, the daily review, leave, imports,
 * the biometric sync, the app) follows the branch.
 */
class BranchCalendar
{
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    public const NTH = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th'];

    protected static ?array $profiles = null;   // [branch_id] => profile
    protected static ?array $branchOf = null;   // [user_id] => branch_id (today)
    protected static ?array $history = null;    // [user_id] => [[from_date, branch_id], ...] newest first
    protected static ?array $ownWeek = null;    // [shift_id] => true

    /** Forget what was read - after a profile, a branch or a shift changes. */
    public static function reset(): void
    {
        self::$profiles = self::$branchOf = self::$history = self::$ownWeek = null;
    }

    public static function ready(): bool
    {
        static $ready;

        return $ready ??= Schema::hasTable('branch_attendance_profiles') && Schema::hasTable('employee_branch_history');
    }

    /** Whether holidays can be limited to branches (the column is there). */
    public static function holidaysHaveBranches(): bool
    {
        static $has;

        return $has ??= Schema::hasColumn('holidays', 'branch_id_json');
    }

    /** @return array<int, object> every branch's profile, week_offs decoded */
    public static function profiles(): array
    {
        if (self::$profiles === null) {
            self::$profiles = [];

            if (self::ready()) {
                foreach (DB::table('branch_attendance_profiles')->get() as $p) {
                    $p->week_offs = self::decode($p->week_offs);
                    $p->effective_from = substr((string) $p->effective_from, 0, 10);
                    self::$profiles[(int) $p->branch_id] = $p;
                }
            }
        }

        return self::$profiles;
    }

    /** The branch a person was in on a date (their branch history, else their branch today). */
    public static function branchOn(int $userId, string $date): ?int
    {
        if (self::$history === null) {
            self::$history = [];

            if (self::ready()) {
                foreach (DB::table('employee_branch_history')->orderByDesc('from_date')->get(['user_id', 'branch_id', 'from_date']) as $h) {
                    self::$history[(int) $h->user_id][] = [substr((string) $h->from_date, 0, 10), $h->branch_id ? (int) $h->branch_id : null];
                }
            }
        }

        foreach (self::$history[$userId] ?? [] as [$from, $branch]) {
            if ($from <= $date) {
                return $branch;
            }
        }

        self::$branchOf ??= DB::table('employee_details')->whereNotNull('branch_id')->pluck('branch_id', 'user_id')->map(fn ($b) => (int) $b)->all();

        return self::$branchOf[$userId] ?? null;
    }

    /** The branch's profile in force on a date for this person, or null (no branch, or before its start date). */
    public static function profileOn(int $userId, string $date): ?object
    {
        $branch = self::branchOn($userId, $date);
        $profile = $branch ? (self::profiles()[$branch] ?? null) : null;

        return $profile && $profile->effective_from <= $date ? $profile : null;
    }

    /** The week offs for this person on a date, or null where the shift's own working days decide. */
    public static function weekRuleOn(int $userId, string $date): ?array
    {
        $rule = self::profileOn($userId, $date)?->week_offs;

        return $rule ?: null;
    }

    /** The branch's default shift for this person on a date (used where they have no shift of their own). */
    public static function defaultShiftId(int $userId, string $date): ?int
    {
        $id = self::profileOn($userId, $date)?->default_shift_id;

        return $id ? (int) $id : null;
    }

    /**
     * The clock-in rules for this person today: the branch's own where it has them, else the company's
     * Attendance Settings. photo / location = off | optional | mandatory, radius_check = yes | no,
     * radius in metres, office_id = the branch office to measure from (null = the person's own / default).
     *
     * @return array{photo: string, location: string, radius_check: string, radius: int, office_id: ?int}
     */
    public static function clockRules(?int $userId, ?object $settings = null): array
    {
        $settings ??= DB::table('attendance_settings')->first(['clock_in_photo', 'clock_in_location', 'radius_check', 'radius']);
        $rules = [
            'photo' => $settings->clock_in_photo ?? 'off',
            'location' => $settings->clock_in_location ?? 'off',
            'radius_check' => $settings->radius_check ?? 'no',
            'radius' => (int) ($settings->radius ?? 0),
            'office_id' => null,
        ];

        static $tz;
        $tz ??= DB::table('companies')->value('timezone') ?: config('app.timezone');
        $p = $userId && self::ready() ? self::profileOn($userId, now($tz)->toDateString()) : null;

        if ($p) {
            foreach (['photo' => 'clock_in_photo', 'location' => 'clock_in_location', 'radius_check' => 'radius_check'] as $key => $col) {
                if (($p->$col ?? '') !== '') {
                    $rules[$key] = $p->$col;
                }
            }

            if ($p->radius) {
                $rules['radius'] = (int) $p->radius;
            }

            $rules['office_id'] = $p->company_address_id ? (int) $p->company_address_id : null;
        }

        return $rules;
    }

    /** A copy of the Attendance Settings row with this person's branch clock-in rules laid over it. */
    public static function withClockRules(object $settings, ?int $userId): object
    {
        $rules = self::clockRules($userId, $settings);
        $copy = clone $settings;
        $copy->clock_in_photo = $rules['photo'];
        $copy->clock_in_location = $rules['location'];
        $copy->radius_check = $rules['radius_check'];
        $copy->radius = $rules['radius'];
        $copy->branch_office_id = $rules['office_id'];

        return $copy;
    }

    /** The office a person's location is measured from: their branch office, else their own, else the default. */
    public static function officeIdFor(int $userId, ?int $companyId = null): ?int
    {
        if ($branchOffice = self::clockRules($userId)['office_id']) {
            return $branchOffice;
        }

        $own = (int) DB::table('employee_details')->where('user_id', $userId)->value('company_address_id');

        if ($own) {
            return $own;
        }

        $id = DB::table('company_addresses')->when($companyId, fn ($q) => $q->where('company_id', $companyId))->where('is_default', 1)->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Sick leave someone in probation may take in a pay month under their branch's rules (0.5 = a half day),
     * or null for no branch limit (Settings > Branch Attendance).
     */
    public static function probationSickLimit(int $userId, string $date): ?float
    {
        $p = self::profileOn($userId, $date);

        return $p && isset($p->probation_sick_days) && $p->probation_sick_days !== null ? (float) $p->probation_sick_days : null;
    }

    /** Whether the person is in probation on a date - the same test as the leave types' "allowed in probation". */
    public static function onProbation(int $userId, string $date): bool
    {
        $d = DB::table('employee_details')->where('user_id', $userId)->first(['employment_status', 'probation_end_date']);
        $status = $d->employment_status ?? null;

        return $status === 'probation'
            || (!in_array($status, ['confirmed', 'notice_period', 'off_boarded'], true)
                && !empty($d->probation_end_date) && substr((string) $d->probation_end_date, 0, 10) > $date);
    }

    /** Whether a leave type is Sick leave (code SL, or "sick" in its name). */
    public static function isSickLeave(object $type): bool
    {
        return strtoupper(trim((string) ($type->code ?? ''))) === 'SL' || stripos((string) ($type->type_name ?? ''), 'sick') !== false;
    }

    /**
     * How much Sick leave is still allowed in that pay month for someone in probation, or null when no branch limit
     * applies (not in probation, not Sick leave, or the branch sets none). $extra = days already planned but not saved.
     */
    public static function probationSickLeft(int $userId, object $type, string $date, float $extra = 0, array $ignoreIds = []): ?float
    {
        if (!self::ready() || !self::isSickLeave($type) || !self::onProbation($userId, $date)) {
            return null;
        }

        $limit = self::probationSickLimit($userId, $date);

        if ($limit === null) {
            return null;
        }

        $period = \App\Services\Payroll\PayPeriod::containing(\Carbon\Carbon::parse($date));
        $used = (float) DB::table('leaves')->where('user_id', $userId)->where('leave_type_id', $type->id)
            ->whereIn('status', ['approved', 'pending'])->whereNotIn('id', $ignoreIds ?: [0])
            ->whereBetween('leave_date', [$period->start->toDateString() . ' 00:00:00', $period->end->toDateString() . ' 23:59:59'])
            ->selectRaw("coalesce(sum(case when duration = 'half day' then 0.5 else 1 end), 0) as n")->value('n');

        return max(0, $limit - $used - $extra);
    }

    /**
     * Why a Sick leave request breaks the probation limit of the person's branch, or null when it is fine.
     * $dates: the leave days (Carbon or Y-m-d); $half: a half-day request. English text: the caller translates.
     */
    public static function probationSickRefusal(int $userId, object $type, iterable $dates, bool $half): ?string
    {
        $planned = [];

        foreach ($dates as $d) {
            $date = $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
            $key = \App\Services\Payroll\PayPeriod::containing(\Carbon\Carbon::parse($date))->start->toDateString();
            $left = self::probationSickLeft($userId, $type, $date, $planned[$key] ?? 0);

            if ($left === null) {
                continue;
            }

            $want = $half ? 0.5 : 1.0;

            if ($want > $left) {
                $limit = rtrim(rtrim(number_format((float) self::probationSickLimit($userId, $date), 1), '0'), '.');

                return $limit === '0.5'
                    ? __('In probation, Sick leave is allowed only as one half day a month (21st to 20th).')
                    : __('In probation, Sick leave is allowed only up to :days day(s) a month (21st to 20th).', ['days' => $limit]);
            }

            $planned[$key] = ($planned[$key] ?? 0) + $want;
        }

        return null;
    }

    /** Shifts that keep their own working days whatever the branch says. */
    public static function keepsOwnWeek(?object $shift): bool
    {
        if (!$shift || !isset($shift->id)) {
            return false;
        }

        if (property_exists($shift, 'own_week_offs')) {
            return (bool) $shift->own_week_offs;
        }

        self::$ownWeek ??= Schema::hasColumn('employee_shifts', 'own_week_offs')
            ? DB::table('employee_shifts')->where('own_week_offs', 1)->pluck('id')->flip()->map(fn () => true)->all() : [];

        return isset(self::$ownWeek[(int) $shift->id]);
    }

    /** Whether a date is off by these week offs. */
    public static function isOff(array $rule, string $date): bool
    {
        $ts = strtotime($date);
        $which = $rule[(int) date('N', $ts)] ?? $rule[(string) date('N', $ts)] ?? null;

        if (!$which) {
            return false;
        }

        if ($which === 'all') {
            return true;
        }

        // the 1st Saturday is days 1-7, the 2nd days 8-14 ...
        return in_array(intdiv((int) date('j', $ts) - 1, 7) + 1, array_map('intval', (array) $which), true);
    }

    /** Clean week offs from the form: {weekday: "all" | [nth, ...]}, nothing empty. */
    public static function clean($input): array
    {
        $rule = [];

        foreach ((array) $input as $day => $value) {
            $day = (int) $day;

            if (!isset(self::WEEKDAYS[$day])) {
                continue;
            }

            if ($value === 'all') {
                $rule[$day] = 'all';
            } elseif (is_array($value)) {
                $nth = array_values(array_unique(array_filter(array_map('intval', $value), fn ($n) => isset(self::NTH[$n]))));
                sort($nth);

                if (count($nth) === 5) {
                    $rule[$day] = 'all';
                } elseif ($nth) {
                    $rule[$day] = $nth;
                }
            }
        }

        ksort($rule);

        return $rule;
    }

    /** A shift's days off as week offs: a Mon-Sat shift gives {7: "all"}. */
    public static function fromShift(object $shift): array
    {
        $open = array_map('intval', json_decode((string) ($shift->office_open_days ?? ''), true) ?: []);
        $rule = [];

        foreach (array_keys(self::WEEKDAYS) as $day) {
            if (!in_array($day, $open, true)) {
                $rule[$day] = 'all';
            }
        }

        return count($rule) === 7 ? [] : $rule;
    }

    /** The week offs in words: "Saturday (2nd, 4th), Sunday". */
    public static function describe(?array $rule): string
    {
        if (!$rule) {
            return __('As the shift');
        }

        $parts = [];

        foreach ($rule as $day => $which) {
            $name = __(self::WEEKDAYS[(int) $day] ?? (string) $day);
            $parts[] = $which === 'all' ? $name : $name . ' (' . implode(', ', array_map(fn ($n) => __(self::NTH[(int) $n] ?? (string) $n), (array) $which)) . ')';
        }

        return implode(', ', $parts);
    }

    /** Whether a holiday (its branch_id_json) covers this person on its date. Blank = every branch. */
    public static function holidayCovers($branchJson, int $userId, string $date): bool
    {
        $list = self::decode($branchJson);

        if (!$list) {
            return true;
        }

        $branch = self::branchOn($userId, $date);

        return $branch !== null && in_array((string) $branch, array_map('strval', $list), true);
    }

    /** Whether a holiday (its branch_id_json) is for a branch. Blank = every branch. */
    public static function holidayCoversBranch($branchJson, int $branchId): bool
    {
        $list = self::decode($branchJson);

        return !$list || in_array((string) $branchId, array_map('strval', $list), true);
    }

    protected static function decode($json): ?array
    {
        if ($json === null || $json === '' || $json === 'null' || $json === '[]' || $json === '{}') {
            return null;
        }

        $value = is_array($json) ? $json : json_decode((string) $json, true);

        return is_array($value) && $value !== [] ? $value : null;
    }
}
