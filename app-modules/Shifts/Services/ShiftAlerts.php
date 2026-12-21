<?php

namespace AppModules\Shifts\Services;

use App\Models\Holiday;
use App\Models\User;
use App\Services\Access\SystemAccounts;
use App\Services\Attendance\ShiftResolver;
use App\Services\Attendance\ShiftView;
use App\Services\Leaves\LeaveApprovals;
use AppModules\Shifts\Notifications\ShiftNotice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two alerts, in the bell only, each once a person and day (shift_alerts):
 *
 *   early   in more than N minutes before the shift starts: the HR team hears
 *   late    nothing recorded N minutes after the shift started: the employee hears. Not on a day off, a
 *           holiday or approved leave, and not those exempt from attendance
 *
 * Attendance is what the last pull of punches brought: "not logged in" waits for a pull that worked and began
 * after the time was up, so a slow or failed pull tells nobody they are late. Nor is anybody told while nobody
 * at all has attendance today.
 */
class ShiftAlerts
{
    /** Later than this after it was due, "not logged in" is old news (the scheduler was down). */
    protected const LATE_FOR_MINUTES = 180;

    protected Carbon $now;

    public function __construct(?Carbon $now = null)
    {
        $this->now = ($now ?? now())->copy()->timezone(company()->timezone ?: 'Asia/Kolkata');
    }

    /** @return array{early: int, late: int} */
    public function run(): array
    {
        $set = ShiftSettings::get();
        $count = ['early' => 0, 'late' => 0];

        if (!$set->early_on && !$set->late_on) {
            return $count;
        }

        $tz = $this->now->getTimezone()->getName();
        $today = $this->now->toDateString();
        $dates = [$this->now->copy()->subDay()->toDateString(), $today];   // yesterday: a shift that began just before midnight
        $people = $this->people($today);
        $ids = $people->pluck('id')->map(fn ($id) => (int) $id)->all();
        $resolver = ShiftResolver::shared((int) company()->id);
        $resolver->preload($ids);
        [$first, $anyToday] = $this->firstIn($ids, $resolver, $tz, $today);
        $sent = DB::table('shift_alerts')->whereIn('date', $dates)->get()->keyBy(fn ($r) => $r->user_id . '|' . substr((string) $r->date, 0, 10) . '|' . $r->kind);
        $leave = $this->onLeave($ids, $dates);
        $permissions = \AppModules\TimePermissions\Services\PermissionTime::forUsers($ids, min($dates), max($dates), $tz);
        $pulled = $this->lastPull($today);
        $hr = null;

        foreach ($people as $person) {
            $id = (int) $person->id;

            foreach ($dates as $date) {
                $shift = $resolver->shiftOn($id, $date);

                if (!$shift || ($shift->shift_type ?? '') === 'flexible' || !$shift->office_start_time || !ShiftResolver::worksOn($shift, $date)) {
                    continue;
                }

                $start = Carbon::parse($shift->day_start, $tz);

                if ($in = $first[$id][$date] ?? null) {
                    $early = (int) floor(($start->getTimestamp() - $in->getTimestamp()) / 60);

                    if ($set->early_on && $date === $today && $early > (int) $set->early_minutes && !isset($sent["$id|$date|early"]) && $this->claim($id, $date, 'early')) {
                        $hr ??= User::whereIn('id', ShiftRequests::hrTeam(LeaveApprovals::hrIds()) ?: LeaveApprovals::hrIds())->where('status', 'active')->get();
                        $this->tell($hr->where('id', '!=', $id), 'early', ':name came early', 'In at :in, :minutes minutes before the shift (:shift, :hours).', [
                            'name' => $person->name, 'in' => $in->format(company()->time_format), 'minutes' => $early,
                            'shift' => $shift->shift_name, 'hours' => ShiftView::hours($shift),
                        ], route('attendances.index'));
                        $count['early']++;
                    }

                    continue;
                }

                $due = $start->copy()->addMinutes((int) $set->late_minutes);

                // on an approved permission now: expected when it ends
                foreach ($permissions[$id][$date] ?? [] as [$from, $to]) {
                    $due = $from <= $due->getTimestamp() ? $due->max(Carbon::createFromTimestamp($to, $tz)->addMinutes((int) $set->late_minutes)) : $due;
                }

                $tell = $set->late_on && $anyToday && !isset($sent["$id|$date|late"]) && !isset($leave[$id][$date]) && !$person->employeeDetail?->attendance_exempt
                    && $this->now->gte($due) && ($pulled === null || $pulled >= $due->getTimestamp()) && $this->now->lt(Carbon::parse($shift->day_end, $tz)) && $this->now->lte($due->copy()->addMinutes(self::LATE_FOR_MINUTES))
                    && !Holiday::where('date', $date)->applicableTo($person->employeeDetail)->exists();

                if ($tell && $this->claim($id, $date, 'late')) {
                    $this->tell([$person], 'late', 'You have not logged in yet', 'Your shift (:shift) started at :start and no login is recorded. If you punched just now, ignore this.', [
                        'shift' => $shift->shift_name, 'start' => $start->format(company()->time_format),
                    ], route('attendances.by_member') . '?user_id=' . $id);
                    $count['late']++;
                }
            }
        }

        return $count;
    }

    protected function people(string $today)
    {
        return User::with('employeeDetail')->where('company_id', company()->id)->where('status', 'active')->whereNotIn('id', SystemAccounts::hidden())
            ->whereHas('employeeDetail', fn ($q) => $q->where(fn ($w) => $w->whereNull('joining_date')->orWhereDate('joining_date', '<=', $today))
                ->where(fn ($w) => $w->whereNull('last_date')->orWhereDate('last_date', '>=', $today)))->get();
    }

    /** Each person's first time in by the day it belongs to, and whether anybody at all is in today. Excel uploads are not logins. */
    protected function firstIn(array $ids, ShiftResolver $resolver, string $tz, string $today): array
    {
        $first = [];
        $any = false;
        $rows = DB::table('attendances')->whereIn('user_id', $ids ?: [0])->where('clock_in_time', '>=', $this->now->copy()->subDays(2)->utc()->toDateTimeString())
            ->where('clock_in_time', '<=', $this->now->copy()->utc()->toDateTimeString())
            ->orderBy('clock_in_time')->get(['user_id', 'clock_in_time', 'clock_in_type']);

        foreach ($rows as $a) {
            $in = Carbon::parse($a->clock_in_time, 'UTC')->timezone($tz);
            $day = $resolver->shiftDayOf((int) $a->user_id, $in, $tz);
            $first[(int) $a->user_id][$day] ??= $in;
            $any = $any || ($a->clock_in_type !== 'import' && $in->toDateString() === $today);
        }

        return [$first, $any];
    }

    /** When the last pull of punches that worked began (0: none lately). Null when punches are not pulled here at all. */
    protected function lastPull(string $today): ?int
    {
        if (!Schema::hasTable('iapp_sync_logs')) {
            return null;
        }

        $pulls = DB::table('iapp_sync_logs')->where('sync_type', 'device_trans')->where('started_at', '>=', $this->now->copy()->subDays(7)->utc()->toDateTimeString());

        if (!(clone $pulls)->exists()) {
            return null;
        }

        // two minutes after it ended its punches are in attendance
        $at = $pulls->whereIn('status', ['success', 'partial'])->whereDate('to_date', '>=', $today)
            ->where('finished_at', '<=', $this->now->copy()->subMinutes(2)->utc()->toDateTimeString())->max('started_at');

        return $at ? Carbon::parse($at, 'UTC')->getTimestamp() : 0;
    }

    /** Days of approved leave, the morning off included: [user][day]. */
    protected function onLeave(array $ids, array $dates): array
    {
        $out = [];

        foreach (DB::table('leaves')->whereIn('user_id', $ids ?: [0])->whereIn(DB::raw('date(leave_date)'), $dates)->where('status', 'approved')
            ->where(fn ($q) => $q->where('duration', '!=', 'half day')->orWhere('half_day_type', 'first_half'))->get(['user_id', 'leave_date']) as $l) {
            $out[(int) $l->user_id][substr((string) $l->leave_date, 0, 10)] = true;
        }

        return $out;
    }

    protected function claim(int $userId, string $date, string $kind): bool
    {
        return DB::table('shift_alerts')->insertOrIgnore(['user_id' => $userId, 'date' => $date, 'kind' => $kind, 'created_at' => now()]) === 1;
    }

    protected function tell(iterable $people, string $kind, string $title, string $text, array $params, string $url): void
    {
        foreach ($people as $person) {
            rescue(fn () => $person->notifyNow(new ShiftNotice($kind, $title, $text, $params, $url)));
        }
    }
}
