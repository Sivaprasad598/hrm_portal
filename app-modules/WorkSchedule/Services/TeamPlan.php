<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskboardColumn;
use App\Models\User;
use App\Services\Tracker\Capacity;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The people side of a project's schedule (Schedule & Map -> Team):
 *  - team():        who is on the open work, their hours left here, how loaded they are over the next two weeks;
 *  - leaveImpact(): approved and pending leave in the next LEAVE_DAYS days that falls inside their open work, the hours it
 *                   takes, and the work that no longer fits before its due date (at risk);
 *  - suggest():     for one piece of work, the people best placed to take it: free hours between its start and due date
 *                   (shift roster, holidays, leave and their other work counted - App\Services\Tracker\Capacity), already
 *                   on the project, done this type of work before, in the type's Division.
 *
 * Read only over the tracker's data and HR leave (HR is not changed).
 */
class TeamPlan
{
    /** Days ahead that leave is looked at. */
    public const LEAVE_DAYS = 30;

    /** Days ahead for the team's load. */
    public const LOAD_DAYS = 14;

    // ------------------------------------------------------------------ the team

    /** Open work items and tasks (not epics, not done). */
    public static function openWork(array $t): Collection
    {
        return $t['tasks']->filter(fn (Task $x) => $x->work_type !== 'epic' && !($t['isDone'])($x))->values();
    }

    /** Hours still left on a piece of work for each person on it (estimate - logged, shared). */
    public static function hoursLeft(Task $task): float
    {
        $estimate = ((int) $task->estimate_hours * 60 + (int) $task->estimate_minutes) / 60;
        $logged = (float) ($task->minutes_logged ?? DB::table('project_time_logs')->where('task_id', $task->id)->sum('total_minutes')) / 60;

        return max(0, $estimate - $logged);
    }

    /**
     * The people on the open work: hours left here, capacity / booked / free over the next LOAD_DAYS days, load %, and
     * their leave days in that time.
     *
     * @return Collection<int, object{user: User, items: int, hoursHere: float, capacity: float, booked: float, free: float, load: int, leave: int}>
     */
    public static function team(Project $project, array $t): Collection
    {
        $open = self::openWork($t);
        $people = $open->flatMap(fn (Task $x) => $x->users)->unique('id')->keyBy('id');

        if ($people->isEmpty()) {
            return collect();
        }

        $today = now()->startOfDay();
        $window = app(Capacity::class)->window($people->keys()->all(), $today, $today->copy()->addDays(self::LOAD_DAYS - 1));
        $leave = DB::table('leaves')->whereIn('user_id', $people->keys())->where('status', 'approved')
            ->whereBetween('leave_date', [$today->toDateString(), $today->copy()->addDays(self::LOAD_DAYS - 1)->toDateString()])
            ->selectRaw("user_id, sum(case when duration = 'half day' then 0.5 else 1 end) as d")->groupBy('user_id')->pluck('d', 'user_id');

        return $people->map(function (User $u) use ($open, $window, $leave) {
            $mine = $open->filter(fn (Task $x) => $x->users->contains('id', $u->id));
            $w = $window[$u->id] ?? ['capacity' => 0, 'booked' => 0, 'free' => 0];

            return (object) [
                'user' => $u,
                'items' => $mine->count(),
                'hoursHere' => round($mine->sum(fn (Task $x) => self::hoursLeft($x) / max(1, $x->users->count())), 1),
                'capacity' => $w['capacity'], 'booked' => $w['booked'], 'free' => $w['free'],
                'load' => $w['capacity'] > 0 ? (int) round($w['booked'] / $w['capacity'] * 100) : ($w['booked'] > 0 ? 999 : 0),
                'leave' => (float) ($leave[$u->id] ?? 0),
            ];
        })->sortByDesc('load')->values();
    }

    // ------------------------------------------------------------------ leave impact

    /**
     * Leave (approved and pending) in the next LEAVE_DAYS days of the people on the open work, and the work it touches.
     * A piece of work is at risk when its people have fewer free hours than they have booked between today and its due
     * date once their pending leave is taken too (approved leave is already out of their capacity).
     *
     * @return array{from: Carbon, to: Carbon, people: Collection, hours: float, atRisk: int}
     */
    public static function leaveImpact(Project $project, array $t): array
    {
        $today = now()->startOfDay();
        $to = $today->copy()->addDays(self::LEAVE_DAYS - 1);
        $open = self::openWork($t);
        $people = $open->flatMap(fn (Task $x) => $x->users)->unique('id')->keyBy('id');
        $empty = ['from' => $today, 'to' => $to, 'people' => collect(), 'hours' => 0.0, 'atRisk' => 0];

        if ($people->isEmpty()) {
            return $empty;
        }

        $leaves = DB::table('leaves as l')->leftJoin('leave_types as lt', 'lt.id', '=', 'l.leave_type_id')
            ->whereIn('l.user_id', $people->keys())->whereIn('l.status', ['approved', 'pending'])
            ->whereBetween('l.leave_date', [$today->toDateString(), $to->toDateString()])
            ->orderBy('l.leave_date')->get(['l.user_id', 'l.leave_date', 'l.duration', 'l.status', 'lt.type_name'])
            ->groupBy('user_id');

        if ($leaves->isEmpty()) {
            return $empty;
        }

        $capacity = app(Capacity::class);
        $hpd = $capacity->hoursPerDay();

        // capacity and bookings day by day, from today to the last due date of their dated work (at most 180 days)
        $dues = $open->filter(fn (Task $x) => $x->due_date && $x->users->pluck('id')->intersect($leaves->keys())->isNotEmpty())
            ->map(fn (Task $x) => $x->due_date->copy()->startOfDay());
        $until = $dues->isEmpty() ? $to : $dues->max()->max($today)->min($today->copy()->addDays(180));
        $days = $capacity->days($leaves->keys()->all(), $today, $until);

        $rows = collect();
        foreach ($leaves as $uid => $list) {
            $user = $people->get($uid);
            $leaveDays = $list->map(fn ($l) => (object) ['date' => Carbon::parse($l->leave_date)->startOfDay(), 'status' => $l->status,
                'half' => $l->duration === 'half day', 'type' => $l->type_name])->values();
            $hours = $leaveDays->sum(fn ($l) => $l->half ? $hpd / 2 : $hpd);
            $pending = $leaveDays->where('status', 'pending');

            $items = $open->filter(fn (Task $x) => $x->users->contains('id', $uid))->map(function (Task $x) use ($leaveDays, $pending, $days, $uid, $today, $hpd) {
                $start = ($x->start_date ? $x->start_date->copy()->startOfDay() : $today)->max($today);
                $due = $x->due_date?->copy()->startOfDay();
                // leave inside the work's span (an undated item: any leave in the window)
                $inside = $leaveDays->filter(fn ($l) => $l->date->gte($start) && (!$due || $l->date->lte($due->max($today))));
                if ($inside->isEmpty()) {
                    return null;
                }

                $free = null;
                if ($due) {
                    $end = $due->max($today)->toDateString();
                    $d = $days[$uid] ?? ['capacity' => [], 'booked' => []];
                    $cap = $book = 0.0;
                    foreach ($d['capacity'] as $date => $c) {
                        if ($date > $end) {
                            break;
                        }
                        $cap += $c;
                        $book += $d['booked'][$date] ?? 0;
                    }
                    // pending leave takes hours only on a day they would work
                    $pendingHours = $pending->filter(fn ($l) => $l->date->toDateString() <= $end)
                        ->sum(fn ($l) => min($d['capacity'][$l->date->toDateString()] ?? 0, $l->half ? $hpd / 2 : $hpd));
                    $free = round($cap - $pendingHours - $book, 1);
                }

                return (object) [
                    'task' => $x, 'due' => $due, 'leaveDays' => $inside->sum(fn ($l) => $l->half ? 0.5 : 1),
                    'left' => round(self::hoursLeft($x) / max(1, $x->users->count()), 1),
                    'free' => $free, 'risk' => $free !== null && $free < 0,
                ];
            })->filter()->sortBy(fn ($i) => [$i->risk ? 0 : 1, $i->due?->timestamp ?? PHP_INT_MAX])->values();

            $rows->push((object) [
                'user' => $user, 'days' => $leaveDays, 'hours' => round($hours, 1),
                'approved' => $leaveDays->where('status', 'approved')->sum(fn ($l) => $l->half ? 0.5 : 1),
                'pending' => $pending->sum(fn ($l) => $l->half ? 0.5 : 1),
                'items' => $items, 'risk' => $items->contains('risk', true),
            ]);
        }

        $rows = $rows->sortBy(fn ($r) => [$r->risk ? 0 : 1, $r->days->first()->date->timestamp])->values();

        return ['from' => $today, 'to' => $to, 'people' => $rows, 'hours' => round($rows->sum('hours'), 1),
            'atRisk' => $rows->sum(fn ($r) => $r->items->where('risk', true)->count())];
    }

    // ------------------------------------------------------------------ suggested people

    /**
     * The people best placed to take a piece of work, best first. Score out of 100: free hours against the hours it needs
     * (60), already on the project (15), done work on this project type before (up to 15), in the type's Division (10).
     *
     * @return array{from: Carbon, to: Carbon, need: ?float, people: Collection}
     */
    public static function suggest(Project $project, Task $task, int $limit = 8): array
    {
        $today = now()->startOfDay();
        $from = ($task->start_date ? $task->start_date->copy()->startOfDay() : $today)->max($today);
        $to = $task->due_date && $task->due_date->copy()->startOfDay()->gte($from) ? $task->due_date->copy()->startOfDay() : $from->copy()->addDays(13);
        $to = $to->min($from->copy()->addDays(120));
        $need = self::hoursLeft($task);
        $need = $need > 0 ? round($need, 1) : null;

        $assigned = $task->users->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pool = self::staff($project->company_id)->reject(fn ($p) => in_array((int) $p->id, $assigned, true));
        if ($pool->isEmpty()) {
            return ['from' => $from, 'to' => $to, 'need' => $need, 'people' => collect()];
        }

        $ids = $pool->pluck('id')->map(fn ($id) => (int) $id)->all();
        $capacity = app(Capacity::class);
        $hpd = $capacity->hoursPerDay();
        $days = $capacity->days($ids, $from, $to);
        $window = [];
        foreach ($days as $uid => $d) {
            $window[$uid] = ['capacity' => round(array_sum($d['capacity']), 1), 'booked' => round(array_sum($d['booked']), 1)];
        }

        // pending leave: days, and the hours it would take on days they work
        $pendingLeave = [];
        $pendingHours = [];
        foreach (DB::table('leaves')->whereIn('user_id', $ids)->where('status', 'pending')
            ->whereBetween('leave_date', [$from->toDateString(), $to->toDateString()])->get(['user_id', 'leave_date', 'duration']) as $l) {
            $date = substr($l->leave_date, 0, 10);
            $part = $l->duration === 'half day' ? 0.5 : 1;
            $pendingLeave[$l->user_id] = ($pendingLeave[$l->user_id] ?? 0) + $part;
            $pendingHours[$l->user_id] = ($pendingHours[$l->user_id] ?? 0) + min($days[$l->user_id]['capacity'][$date] ?? 0, $part * $hpd);
        }
        $approvedLeave = DB::table('leaves')->whereIn('user_id', $ids)->where('status', 'approved')
            ->whereBetween('leave_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("user_id, sum(case when duration = 'half day' then 0.5 else 1 end) as d")->groupBy('user_id')->pluck('d', 'user_id');

        $onProject = DB::table('task_users as tu')->join('tasks as t', 't.id', '=', 'tu.task_id')->where('t.project_id', $project->id)
            ->whereNull('t.deleted_at')->whereIn('tu.user_id', $ids)->distinct()->pluck('tu.user_id')
            ->merge(DB::table('project_members')->where('project_id', $project->id)->whereIn('user_id', $ids)->pluck('user_id'))
            ->map(fn ($id) => (int) $id)->unique()->flip();

        $completed = TaskboardColumn::completeColumn()?->id;
        $experience = !$project->project_type_id || !$completed ? collect() : DB::table('task_users as tu')->join('tasks as t', 't.id', '=', 'tu.task_id')
            ->join('projects as p', 'p.id', '=', 't.project_id')->where('p.project_type_id', $project->project_type_id)
            ->where('t.board_column_id', $completed)->whereNull('t.deleted_at')->where(fn ($q) => $q->whereNull('t.work_type')->orWhere('t.work_type', '!=', 'epic'))
            ->whereIn('tu.user_id', $ids)->groupBy('tu.user_id')->selectRaw('tu.user_id, count(*) as n')->pluck('n', 'tu.user_id');

        $division = (int) ($project->projectType?->team_id ?? 0);
        $typeName = $project->projectType?->name;

        $rows = $pool->map(function ($p) use ($window, $pendingLeave, $pendingHours, $approvedLeave, $onProject, $experience, $division, $need) {
            $w = $window[$p->id] ?? ['capacity' => 0, 'booked' => 0];
            $pending = (float) ($pendingLeave[$p->id] ?? 0);
            $free = round($w['capacity'] - $w['booked'] - ($pendingHours[$p->id] ?? 0), 1);
            $on = $onProject->has((int) $p->id);
            $done = (int) ($experience[$p->id] ?? 0);
            $inDivision = $division && (int) $p->department_id === $division;

            $fit = $need ? max(0, min(1, $free / $need)) : ($w['capacity'] > 0 ? max(0, min(1, $free / $w['capacity'])) : 0);
            $score = (int) round($fit * 60 + ($on ? 15 : 0) + min(15, $done * 3) + ($inDivision ? 10 : 0));

            return (object) [
                'id' => (int) $p->id, 'name' => $p->name, 'image' => $p->image, 'designation' => $p->designation, 'division' => $p->division,
                'capacity' => $w['capacity'], 'booked' => $w['booked'], 'free' => $free,
                'load' => $w['capacity'] > 0 ? (int) round($w['booked'] / $w['capacity'] * 100) : ($w['booked'] > 0 ? 999 : 0),
                'covers' => $need ? $free >= $need : null,
                'onProject' => $on, 'done' => $done, 'inDivision' => $inDivision,
                'leave' => (float) ($approvedLeave[$p->id] ?? 0), 'pending' => $pending, 'score' => $score,
            ];
        })->filter(fn ($r) => $r->capacity > 0)
            ->sortBy(fn ($r) => [-$r->score, -$r->free, $r->name])->take($limit)->values();

        return ['from' => $from, 'to' => $to, 'need' => $need, 'people' => $rows, 'typeName' => $typeName];
    }

    /** Active employees of the company (not the system accounts), with designation and Division. */
    public static function staff(?int $companyId): Collection
    {
        $hidden = class_exists(\App\Services\Access\SystemAccounts::class) ? \App\Services\Access\SystemAccounts::notCounted() : [];

        return DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')
            ->leftJoin('designations as d', 'd.id', '=', 'e.designation_id')->leftJoin('teams as tm', 'tm.id', '=', 'e.department_id')
            ->when($companyId, fn ($q) => $q->where('u.company_id', $companyId))->where('u.status', 'active')
            ->when($hidden, fn ($q) => $q->whereNotIn('u.id', $hidden))
            ->orderBy('u.name')->get(['u.id', 'u.name', 'u.image', 'e.department_id', 'd.name as designation', 'tm.team_name as division']);
    }

    /** Put a person on a piece of work (and on the project's members). No e-mail is sent. */
    public static function assign(Task $task, int $userId): bool
    {
        $added = false;
        if (!DB::table('task_users')->where('task_id', $task->id)->where('user_id', $userId)->exists()) {
            DB::table('task_users')->insert(['task_id' => $task->id, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $added = true;
        }
        if ($task->project_id && !DB::table('project_members')->where('project_id', $task->project_id)->where('user_id', $userId)->exists()) {
            DB::table('project_members')->insert(['project_id' => $task->project_id, 'user_id' => $userId, 'hourly_rate' => 0,
                'added_by' => user()?->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $added;
    }
}
