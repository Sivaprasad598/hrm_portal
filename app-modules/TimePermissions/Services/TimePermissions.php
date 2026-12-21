<?php

namespace AppModules\TimePermissions\Services;

use App\Models\Holiday;
use App\Models\User;
use App\Services\Attendance\DailyAttendanceReview;
use App\Services\Attendance\ShiftHistory;
use App\Services\Attendance\ShiftResolver;
use App\Services\Attendance\ShiftView;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Services\ShiftRequests;
use AppModules\TimePermissions\Notifications\PermissionNotice;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Permissions: an employee asks for part of a working day off, HR approves or rejects it.
 *
 * Limits (time_permission_settings), in a calendar month: so many hours together (max_minutes), split over so many permissions
 * at most (3 hours: one of 3, or three of 1). One may use all the hours. Pending and approved ones
 * count, rejected and withdrawn ones do not. HR (those who approve leave, and admins) may add one for an employee,
 * for a past day too; it is approved at once.
 */
class TimePermissions
{
    public const STATUSES = ['pending' => ['Pending', '#f79009'], 'approved' => ['Approved', '#039855'],
        'rejected' => ['Rejected', '#d92d20'], 'withdrawn' => ['Withdrawn', '#667085']];

    private const COUNTED = ['pending', 'approved'];

    /** @var array<string, array> onDay(), for this request */
    private static array $months = [];

    // --------------------------------------------------------------- limits

    /** @return object{max_minutes: int, max_per_month: int} */
    public static function limits(): object
    {
        return DB::table('time_permission_settings')->where('company_id', company()?->id)->first() ?? (object) ['max_minutes' => 180, 'max_per_month' => 3];
    }

    /**
     * How many they had, in the month of this day and overall. used / left count pending ones too; taken are the approved ones.
     *
     * @return array{month: string, label: string, limit: int, used: int, left: int, max_minutes: int, used_minutes: int, left_minutes: int, pending: int, taken: int, minutes: int, total: int, total_minutes: int}
     */
    public static function usage(int $userId, ?string $date = null): array
    {
        return self::usages([$userId], $date ?: ShiftHistory::today()->toDateString())[$userId];
    }

    /** The same for several people. @param int[] $userIds @return array<int, array> */
    public static function usages(array $userIds, string $date): array
    {
        $month = substr($date, 0, 7);
        $limits = self::limits();
        $limit = (int) $limits->max_per_month;
        $most = (int) $limits->max_minutes;
        $label = Carbon::parse($month . '-01')->translatedFormat('F Y');
        $all = DB::table('time_permissions')->whereIn('user_id', $userIds ?: [0])->whereIn('status', self::COUNTED)->get(['user_id', 'date', 'minutes', 'status'])->groupBy('user_id');
        $out = [];

        foreach ($userIds as $id) {
            $rows = $all[$id] ?? collect();
            $in = $rows->filter(fn ($r) => substr((string) $r->date, 0, 7) === $month);
            $taken = $in->where('status', 'approved');
            $total = $rows->where('status', 'approved');
            $minutes = (int) $in->sum('minutes');
            $out[$id] = ['month' => $month, 'label' => $label, 'limit' => $limit, 'used' => $in->count(), 'left' => $minutes >= $most ? 0 : max(0, $limit - $in->count()),
                'max_minutes' => $most, 'used_minutes' => $minutes, 'left_minutes' => $in->count() >= $limit ? 0 : max(0, $most - $minutes),
                'pending' => $in->where('status', 'pending')->count(), 'taken' => $taken->count(), 'minutes' => (int) $taken->sum('minutes'),
                'total' => $total->count(), 'total_minutes' => (int) $total->sum('minutes')];
        }

        return $out;
    }

    // --------------------------------------------------------------- asking

    /** @return int the permission's id */
    public static function submit(User $for, ?string $date, ?string $from, ?string $to, ?string $reason): int
    {
        $me = (int) user()->id;
        $userId = (int) $for->id;
        $byHr = $userId !== $me;

        if ($byHr && !self::isHr()) {
            throw new RuntimeException('Only HR can add a permission for somebody else.');
        }

        [$start, $end] = self::times($userId, $date, $from, $to);

        if (trim((string) $reason) === '') {
            throw new RuntimeException('Give the reason.');
        }

        if (!$byHr && $date < ShiftHistory::today()->toDateString()) {
            throw new RuntimeException('A permission is asked for today or a later day. For a past day, ask HR.');
        }

        $id = DB::transaction(function () use ($for, $userId, $me, $byHr, $date, $start, $end, $reason) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first(['id']);   // two sent at once are counted one after the other
            self::check($userId, $date, $start, $end);
            self::$months = [];

            return DB::table('time_permissions')->insertGetId(['company_id' => $for->company_id, 'user_id' => $userId, 'date' => $date, 'start_at' => $start, 'end_at' => $end,
                'minutes' => (int) $start->diffInMinutes($end), 'reason' => mb_substr(trim($reason), 0, 500), 'status' => $byHr ? 'approved' : 'pending', 'added_by' => $me,
                'decided_by' => $byHr ? $me : null, 'decided_at' => $byHr ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        });

        $p = self::find($id);

        if ($byHr) {
            self::recount($p);
            self::tell($userId, 'HR added a permission for you', ':v1', $p);

            return $id;
        }

        // the HR team; for HR's own request, and where nobody has the HR role, all who may decide
        $deciders = array_diff(LeaveApprovals::hrIds(), [$userId]);
        $u = self::usage($userId, $date);

        foreach (ShiftRequests::hrTeam($deciders) ?: $deciders as $one) {
            self::tell($one, 'Permission request: :v2', ':v1. :v3 of :v4 this month.', $p, ['v3' => self::length($u['used_minutes']), 'v4' => self::length($u['max_minutes'])]);
        }

        return $id;
    }

    /** The start and end on the calendar: after midnight for a night shift. @return Carbon[] */
    private static function times(int $userId, ?string $date, ?string $from, ?string $to): array
    {
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';

        if (!$date || !preg_match($time, (string) $from) || !preg_match($time, (string) $to)) {
            throw new RuntimeException('Give the date, the from time and the to time.');
        }

        $start = Carbon::parse("$date $from");
        $end = Carbon::parse("$date $to");
        $shift = self::shiftOn($userId, $date);

        if (ShiftResolver::isOvernight($shift)) {
            $begins = Carbon::parse($shift->day_start)->format('Y-m-d H:i');
            $start = $start->format('Y-m-d H:i') < $begins ? $start->addDay() : $start;
            $end = $end->format('Y-m-d H:i') < $begins ? $end->addDay() : $end;
        }

        if ($end->lte($start)) {
            throw new RuntimeException('The to time must be after the from time.');
        }

        return [$start, $end];
    }

    /** Every rule, when asked for and again when approved ($except: the permission itself). */
    private static function check(int $userId, string $date, Carbon $start, Carbon $end, ?int $except = null): void
    {
        $limits = self::limits();
        $employee = User::withoutGlobalScopes()->with('employeeDetail')->find($userId)?->employeeDetail;
        $shift = self::shiftOn($userId, $date);
        $timed = $shift && ($shift->shift_type ?? '') !== 'flexible' && $shift->office_start_time;
        $month = Carbon::parse($date);
        $day = $month->translatedFormat(company()->date_format);
        $others = DB::table('time_permissions')->where('user_id', $userId)->whereIn('status', self::COUNTED)->when($except, fn ($q) => $q->where('id', '!=', $except));
        $had = (clone $others)->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])->pluck('minutes');
        $left = max(0, (int) $limits->max_minutes - (int) $had->sum());
        $in = $month->translatedFormat('F Y');

        $error = match (true) {
            !$employee => 'This person has no employee record.',
            ($employee->joining_date && $date < Carbon::parse($employee->joining_date)->toDateString())
                || ($employee->last_date && $date > Carbon::parse($employee->last_date)->toDateString()) => 'That day is outside the employment.',
            $date > ShiftHistory::today()->addYear()->toDateString() => 'That date is too far ahead.',
            $had->count() >= $limits->max_per_month => __('All :v1 permissions of :v2 are already used.', ['v1' => $limits->max_per_month, 'v2' => $in]),
            $left === 0 => __('All :v1 of permission time for :v2 is already used.', ['v1' => self::length((int) $limits->max_minutes), 'v2' => $in]),
            $start->diffInMinutes($end) > $left => __('This is longer than the :v1 of permission time left for :v2.', ['v1' => self::length($left), 'v2' => $in]),
            !ShiftResolver::worksOn($shift, $date) => __(':v1 is a week off.', ['v1' => $day]),
            Holiday::where('date', $date)->applicableTo($employee)->exists() => __(':v1 is a holiday.', ['v1' => $day]),
            $timed && ($start->format('Y-m-d H:i') < Carbon::parse($shift->day_start)->format('Y-m-d H:i') || $end->format('Y-m-d H:i') > Carbon::parse($shift->day_end)->format('Y-m-d H:i'))
                => __('The time must be within the shift: :v1.', ['v1' => ShiftView::hours($shift)]),
            DB::table('leaves')->where('user_id', $userId)->whereDate('leave_date', $date)->whereIn('status', self::COUNTED)->exists()
                => __('There is already a leave on :v1.', ['v1' => $day]),
            (clone $others)->where('start_at', '<', $end)->where('end_at', '>', $start)->exists() => 'There is already a permission at that time.',
            self::isPaid($userId, $date) => __('Payroll is already generated for :v1.', ['v1' => $day]),
            default => null,
        };

        if ($error) {
            throw new RuntimeException($error);
        }
    }

    private static function shiftOn(int $userId, string $date): ?object
    {
        return ShiftResolver::shared((int) company()?->id ?: null)->shiftOn($userId, $date);
    }

    private static function isPaid(int $userId, string $date): bool
    {
        return DB::table('payslips')->where('user_id', $userId)->where('status', 'active')->whereNull('deleted_at')
            ->whereDate('period_start', '<=', $date)->whereDate('period_end', '>=', $date)->exists();
    }

    public static function withdraw(object $p): void
    {
        if ((int) $p->user_id !== (int) user()->id || !self::claim($p, ['status' => 'withdrawn'])) {
            throw new RuntimeException('Only a request that is still waiting can be withdrawn.');
        }
    }

    // ------------------------------------------------------------- deciding

    /** Those who approve leave at the HR step, and admins. */
    public static function isHr(): bool
    {
        return user() !== null && ShiftRequests::isHr();
    }

    public static function canAct(object $p): bool
    {
        return $p->status === 'pending' && (int) $p->user_id !== (int) user()->id && self::isHr();
    }

    public static function approve(object $p, ?string $note = null): void
    {
        self::allowed($p);

        DB::transaction(function () use ($p, $note) {
            DB::table('users')->where('id', $p->user_id)->lockForUpdate()->first(['id']);
            self::decided($p, 'approved', $note);
            self::check((int) $p->user_id, substr((string) $p->date, 0, 10), Carbon::parse($p->start_at), Carbon::parse($p->end_at), (int) $p->id);
        });

        self::recount($p);
        self::tell((int) $p->user_id, 'Your permission is approved', ':v1', $p);
    }

    public static function reject(object $p, ?string $note): void
    {
        self::allowed($p);

        if (trim((string) $note) === '') {
            throw new RuntimeException('Give the reason for rejecting it.');
        }

        self::decided($p, 'rejected', $note);
        self::tell((int) $p->user_id, 'Your permission is rejected', ':v1. Reason: :v3', $p, ['v3' => trim($note)]);
    }

    private static function allowed(object $p): void
    {
        if ((int) $p->user_id === (int) user()->id) {
            throw new RuntimeException('Your own request is decided by somebody else.');
        }

        if (!self::isHr()) {
            throw new RuntimeException('This request is not waiting for you.');
        }
    }

    private static function decided(object $p, string $status, ?string $note): void
    {
        $note = trim((string) $note) !== '' ? mb_substr(trim($note), 0, 500) : null;

        if (!self::claim($p, ['status' => $status, 'decided_by' => (int) user()->id, 'decided_at' => now(), 'note' => $note])) {
            throw new RuntimeException('Somebody decided this request meanwhile. Open it again.');
        }
    }

    /** Only while it is still pending: two people deciding at once do not both count. */
    private static function claim(object $p, array $values): bool
    {
        self::$months = [];

        return DB::table('time_permissions')->where('id', $p->id)->where('status', 'pending')->update($values + ['updated_at' => now()]) === 1;
    }

    /** The day's late mark, and its daily review when it was reviewed already. */
    private static function recount(object $p): void
    {
        $date = substr((string) $p->date, 0, 10);
        rescue(fn () => PermissionTime::clearLate((int) $p->user_id, $date));

        if ($date < ShiftHistory::today()->toDateString()) {
            rescue(fn () => (new DailyAttendanceReview())->refresh((int) $p->user_id, Carbon::parse($date, company()->timezone)->startOfDay()));
        }
    }

    // -------------------------------------------------------------- reading

    public static function query()
    {
        return DB::table('time_permissions as p')->join('users as u', 'u.id', '=', 'p.user_id')->leftJoin('employee_details as d', 'd.user_id', '=', 'p.user_id')
            ->leftJoin('users as b', 'b.id', '=', 'p.decided_by')->where('p.company_id', company()?->id)
            ->select('p.*', 'u.name', 'd.employee_card_id as code', 'b.name as decided_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('p.id', $id)->first();
    }

    /** Waiting for this person (HR), earliest first. */
    public static function waiting(): Collection
    {
        return self::isHr() ? self::query()->where('p.status', 'pending')->where('p.user_id', '!=', user()->id)->orderBy('p.start_at')->get() : collect();
    }

    /** For attendance screens: [user][day] => permissions, pending or approved. @param int[] $userIds */
    public static function between(array $userIds, string $from, string $to): array
    {
        $out = [];

        foreach (DB::table('time_permissions')->whereIn('user_id', $userIds ?: [0])->whereIn('status', self::COUNTED)->whereBetween('date', [$from, $to])->orderBy('start_at')->get() as $p) {
            $out[(int) $p->user_id][substr((string) $p->date, 0, 10)][] = $p;
        }

        return $out;
    }

    /** One person's on a day, the month read once. */
    public static function onDay(int $userId, string $date): array
    {
        $month = Carbon::parse($date);

        return (self::$months[$userId . '|' . substr($date, 0, 7)] ??= self::between([$userId], $month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString())[$userId] ?? [])[$date] ?? [];
    }

    /** "2h of 3h used", and "2 of 3 permissions". @return string[] */
    public static function used(array $usage): array
    {
        return [__(':v1 of :v2 used', ['v1' => self::length($usage['used_minutes']), 'v2' => self::length($usage['max_minutes'])]),
            __(':v1 of :v2 permissions', ['v1' => $usage['used'], 'v2' => $usage['limit']])];
    }

    /** "2h", "1h 30m", "45m" */
    public static function length(int $minutes): string
    {
        return trim(($minutes >= 60 ? intdiv($minutes, 60) . 'h ' : '') . ($minutes % 60 || $minutes < 60 ? $minutes % 60 . 'm' : ''));
    }

    /** "10:00 am – 12:00 pm (2h)" */
    public static function hours(object $p): string
    {
        $format = company()?->time_format ?: 'h:i a';

        return Carbon::parse($p->start_at)->format($format) . ' – ' . Carbon::parse($p->end_at)->format($format) . ' (' . self::length((int) $p->minutes) . ')';
    }

    private static function tell(int $userId, string $title, string $text, object $p, array $more = []): void
    {
        $url = (int) $p->user_id === $userId ? route('my-permissions.index') : route('time-permissions.index', ['open' => $p->id]);
        $params = $more + ['v1' => Carbon::parse($p->date)->format('d M Y') . ', ' . self::hours($p), 'v2' => $p->name, 'permission_id' => (int) $p->id];

        rescue(fn () => User::find($userId)?->notifyNow(new PermissionNotice($title, $text, $params, $url)));
    }
}
