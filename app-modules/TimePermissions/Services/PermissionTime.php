<?php

namespace AppModules\TimePermissions\Services;

use App\Services\Attendance\ShiftResolver;
use App\Services\Attendance\WorkRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approved permission time as attendance and payroll count it.
 *
 * A day is counted from the first time in to the last time out, so a permission in between already costs nothing. One at
 * the start or the end of the day moves the first in back, or the last out forward, by the part of it they were away.
 * Time away beyond the permission still counts as away. Overtime is worked out on the real times, never on these.
 */
class PermissionTime
{
    private static bool $ready = false;

    /** The table is there (new code can run a moment before its migration). */
    private static function ready(): bool
    {
        return self::$ready = self::$ready ?: Schema::hasTable('time_permissions');
    }

    /** Approved permissions: [user][day] => [[from, to], ...] in unix seconds. @param int[] $userIds */
    public static function forUsers(array $userIds, string $from, string $to, string $tz): array
    {
        if (!$userIds || !self::ready()) {
            return [];
        }

        $out = [];
        $rows = DB::table('time_permissions')->whereIn('user_id', $userIds)->where('status', 'approved')->whereBetween('date', [$from, $to])
            ->orderBy('start_at')->get(['user_id', 'date', 'start_at', 'end_at']);

        foreach ($rows as $p) {
            $out[(int) $p->user_id][substr((string) $p->date, 0, 10)][] = [Carbon::parse($p->start_at, $tz)->getTimestamp(), Carbon::parse($p->end_at, $tz)->getTimestamp()];
        }

        return $out;
    }

    /** The first in and last out with the permission time they were away for counted in. @return array{0: int, 1: int} */
    public static function cover(array $spans, int $first, int $last): array
    {
        $before = $after = 0;

        foreach ($spans as [$from, $to]) {
            $before += max(0, min($to, $first) - $from);
            $after += max(0, $to - max($from, $last));
        }

        return [$first - $before, $last + $after];
    }

    /** The same for one day's times. @return array{0: ?Carbon, 1: ?Carbon} */
    public static function coverTimes(int $userId, string $date, ?Carbon $first, ?Carbon $last, string $tz): array
    {
        $spans = $first && $last ? (self::forUsers([$userId], $date, $date, $tz)[$userId][$date] ?? []) : [];

        if (!$spans) {
            return [$first, $last];
        }

        [$in, $out] = self::cover($spans, $first->getTimestamp(), $last->getTimestamp());

        return [Carbon::createFromTimestamp($in, $first->getTimezone()), Carbon::createFromTimestamp($out, $last->getTimezone())];
    }

    /** Take the late mark off a day's attendance when the permission covers it (registers and exports read that mark). */
    public static function clearLate(int $userId, string $date): void
    {
        $companyId = (int) DB::table('users')->where('id', $userId)->value('company_id') ?: null;
        $tz = DB::table('companies')->where('id', $companyId)->value('timezone') ?: 'Asia/Kolkata';
        $spans = self::forUsers([$userId], $date, $date, $tz)[$userId][$date] ?? [];

        if (!$spans) {
            return;
        }

        $resolver = ShiftResolver::shared($companyId);
        $shift = $resolver->shiftOn($userId, $date);
        $rules = WorkRules::forCompany($companyId, $tz);
        $rows = DB::table('attendances')->where('user_id', $userId)->whereBetween('clock_in_time', $resolver->dayWindowUtc($userId, $date, $tz))
            ->orderBy('clock_in_time')->get(['id', 'clock_in_time', 'late']);

        if ($rows->where('late', 'yes')->isEmpty() || !$rules || !$shift) {
            return;
        }

        $first = Carbon::parse($rows[0]->clock_in_time, 'UTC')->getTimestamp();

        if (!$rules->isLate(self::cover($spans, $first, PHP_INT_MAX)[0], $shift, $date)) {
            DB::table('attendances')->whereIn('id', $rows->pluck('id'))->where('late', 'yes')->update(['late' => 'no']);
        }
    }
}
