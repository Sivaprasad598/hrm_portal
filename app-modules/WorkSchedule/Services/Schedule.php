<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\Project;
use App\Models\Task;
use App\Services\Tracker\ProjectTracker;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project tracker phase 3: when a project will really finish, how it stands against its deadline and grace days, what holds
 * it up, its plan as a Gantt, and baselines (the plan saved at a moment) to see what moved since.
 *
 * Read only over the tracker's data (App\Services\Tracker\ProjectTracker, tracker_progress_logs, task_blockers).
 */
class Schedule
{
    /** Days the recent pace is measured over. */
    public const WINDOW = 28;

    public const HEALTH = [
        'done' => ['Done', 'green'],
        'on_track' => ['On track', 'blue'],
        'tight' => ['Needs the grace days', 'amber'],
        'late' => ['Will be late', 'red'],
        'overdue' => ['Overdue', 'red'],
        'stalled' => ['Stalled', 'amber'],
        'not_started' => ['Not started', 'grey'],
        'no_deadline' => ['No deadline', 'grey'],
    ];

    /** Order of attention on lists: the worst first. */
    public const ORDER = ['overdue', 'late', 'stalled', 'tight', 'not_started', 'on_track', 'no_deadline', 'done'];

    public static function ready(): bool
    {
        return Schema::hasTable('tracker_baselines') && Schema::hasTable('tracker_map_layers');
    }

    /** The projects the user may see here: all for managers and view_projects = all, else the ones they are on. */
    public static function projects(): \Illuminate\Database\Eloquent\Builder
    {
        $q = Project::query()->whereNotNull('project_type_id');
        $perm = user()->permission('view_projects');
        if (!\App\Services\Tracker\TrackerAccess::manage() && $perm !== 'all') {
            $uid = user()->id;
            $q->where(fn ($w) => $w->where('project_admin', $uid)->orWhere('added_by', $uid)
                ->orWhereHas('members', fn ($m) => $m->where('user_id', $uid)));
        }

        return $q;
    }

    public static function canSee(Project $project): bool
    {
        return self::projects()->whereKey($project->id)->exists();
    }

    // ------------------------------------------------------------------ forecast

    /**
     * The forecast: the pace of the last WINDOW days (since the first progress when there is less history), the work left,
     * the day it would finish at that pace, and how that stands against the deadline and its grace days.
     */
    public static function forecast(Project $project, array $t): array
    {
        $today = now()->startOfDay();
        $type = $t['type'];
        $units = $type && $type->countsUnits() && $t['totals']['planned_units'] > 0;
        $total = $units ? (float) $t['totals']['planned_units'] : (float) $t['totals']['items'];
        $done = $units ? (float) $t['totals']['done_units'] : (float) $t['totals']['done'];
        $left = max(0, $total - $done);
        $unit = $units ? $t['unit'] : 'work items';
        $pct = ProjectTracker::percent($t);

        $logs = DB::table('tracker_progress_logs')->where('project_id', $project->id);
        $first = (clone $logs)->min('logged_at');
        $since = $today->copy()->subDays(self::WINDOW - 1);
        $recent = (clone $logs)->where('logged_at', '>=', $since);
        $recentDone = $units ? (float) $recent->sum('units_delta') : (float) $recent->where('completed', 1)->count();
        // days measured: the window, or since the work began when that is shorter
        $days = $first ? (int) max(1, min(self::WINDOW, (int) Carbon::parse($first)->startOfDay()->diffInDays($today) + 1)) : self::WINDOW;
        $pace = max(0, $recentDone) / $days;

        // hours: estimate left and the hours a day the team has logged lately
        $hoursLeft = max(0, $t['totals']['estimate_hours'] - $t['totals']['logged_hours']);
        $workIds = $t['tasks']->where('work_type', '!=', 'epic')->pluck('id');
        $recentMinutes = $workIds->isEmpty() ? 0 : (float) DB::table('project_time_logs')->whereIn('task_id', $workIds)
            ->where('start_time', '>=', $since)->sum('total_minutes');
        $hoursPerDay = $recentMinutes / 60 / self::WINDOW;

        $grace = (int) ($project->grace_days ?? $type?->grace_days ?? 0);
        $deadline = $project->deadline ? $project->deadline->copy()->startOfDay() : null;
        $final = $deadline?->copy()->addDays($grace);

        $finish = null;
        if ($left <= 0 && $total > 0) {
            $state = 'done';
        } elseif ($total <= 0 || !$first) {
            $state = 'not_started';
        } elseif ($pace <= 0) {
            $state = 'stalled';
        } else {
            $finish = $today->copy()->addDays((int) ceil($left / $pace));
            $state = !$deadline ? 'no_deadline' : ($finish->lte($deadline) ? 'on_track' : ($finish->lte($final) ? 'tight' : 'late'));
        }
        if ($state !== 'done' && $final && $today->gt($final)) {
            $state = 'overdue';
        }
        $daysLeft = $deadline ? (int) $today->diffInDays($deadline, false) : null;
        // the pace needed to finish by the deadline (by the last grace day once the deadline has passed)
        $target = $deadline ? ($today->gt($deadline) ? $final : $deadline) : null;
        $daysTo = $target ? (int) $today->diffInDays($target, false) : 0;
        $needed = $target && $left > 0 && $daysTo > 0 ? round($left / $daysTo, 2) : null;

        return [
            'units' => $units, 'unit' => $unit, 'total' => $total, 'done' => $done, 'left' => $left, 'pct' => $pct,
            'pace' => round($pace, 2), 'recent' => round(max(0, $recentDone), 2), 'days' => $days, 'started' => $first ? Carbon::parse($first) : null,
            'needed' => $needed,
            'finish' => $finish, 'slip' => $finish && $deadline ? (int) $deadline->diffInDays($finish, false) : null,
            'deadline' => $deadline, 'grace' => $grace, 'final' => $final, 'daysLeft' => $daysLeft,
            'hoursLeft' => round($hoursLeft, 1), 'hoursPerDay' => round($hoursPerDay, 1),
            'hoursFinish' => $hoursLeft > 0 && $hoursPerDay > 0 ? $today->copy()->addDays((int) ceil($hoursLeft / $hoursPerDay)) : null,
            'state' => $state, 'label' => self::HEALTH[$state][0], 'tone' => self::HEALTH[$state][1],
        ];
    }

    /** Open blockers on the project's work, oldest first. */
    public static function blockers(Project $project): Collection
    {
        if (!Schema::hasTable('task_blockers')) {
            return collect();
        }

        return DB::table('task_blockers as b')->join('tasks as t', 't.id', '=', 'b.task_id')
            ->leftJoin('users as r', 'r.id', '=', 'b.raised_by')->leftJoin('users as w', 'w.id', '=', 'b.blocking_user_id')
            ->where('t.project_id', $project->id)->where('b.status', 'open')->whereNull('t.deleted_at')
            ->orderBy('b.created_at')
            ->get(['b.id', 'b.task_id', 'b.need', 'b.needed_by', 'b.urgency', 'b.created_at', 't.heading', 't.work_type', 'r.name as raised_name', 'w.name as waiting_on']);
    }

    // ------------------------------------------------------------------ Gantt

    /**
     * The rows of the Gantt, in tree order: Epic -> Work item -> Task. Dates from the work's start / due dates (an Epic
     * without its own takes its work's), progress from units or the step, the baseline's dates beside them.
     */
    public static function gantt(array $t, ?array $baseline = null): array
    {
        $stageIndex = $t['stages']->pluck('id')->flip();
        $stageOf = $t['stages']->keyBy('id');
        $steps = max(1, $t['stages']->count() - 1);
        $base = $baseline['items'] ?? [];
        $rows = [];

        $walk = function (Task $task, int $depth) use (&$walk, &$rows, $t, $stageIndex, $stageOf, $steps, $base, $baseline) {
            $kids = $t['children']->get($task->id, collect());
            $done = ($t['isDone'])($task);
            $stage = $task->project_stage_id ? $stageOf->get($task->project_stage_id) : null;
            $pos = $stage ? ($stageIndex[$stage->id] ?? 0) : null;
            $pct = $done ? 100 : ((float) $task->planned_units > 0 ? min(100, (float) $task->done_units / (float) $task->planned_units * 100)
                : ($pos !== null ? $pos / $steps * 100 : 0));
            $b = $base[$task->id] ?? null;

            $i = count($rows);
            $rows[] = [
                'id' => $task->id, 'name' => $task->heading, 'level' => $task->work_type ?: 'task', 'depth' => $depth,
                'start' => $task->start_date?->toDateString(), 'end' => $task->due_date?->toDateString(),
                'pct' => (int) round($pct), 'done' => $done,
                'color' => $done ? '#12b76a' : ($stage ? $stage->colour($pos) : '#98a2b3'),
                'step' => $stage?->name, 'late' => !$done && $task->due_date && $task->due_date->copy()->endOfDay()->isPast(),
                'people' => $task->users->pluck('name')->take(3)->implode(', '),
                'bstart' => $b['s'] ?? null, 'bend' => $b['e'] ?? null, 'new' => $baseline && !$b,
                'kids' => $kids->count(),
            ];
            foreach ($kids as $kid) {
                $walk($kid, $depth + 1);
            }

            // a group without dates of its own spans its work
            if ($kids->isNotEmpty() && (!$rows[$i]['start'] || !$rows[$i]['end'])) {
                $under = array_slice($rows, $i + 1, null, true);
                $starts = array_filter(array_column($under, 'start'));
                $ends = array_filter(array_column($under, 'end'));
                $rows[$i]['start'] = $rows[$i]['start'] ?: ($starts ? min($starts) : null);
                $rows[$i]['end'] = $rows[$i]['end'] ?: ($ends ? max($ends) : null);
                $rows[$i]['derived'] = true;
            }
        };

        foreach ($t['epics'] as $epic) {
            $walk($epic, 0);
        }
        foreach ($t['loose'] as $task) {
            $walk($task, 0);
        }

        // a bar needs both ends: one date alone is a one-day bar
        foreach ($rows as &$r) {
            if ($r['start'] && !$r['end']) {
                $r['end'] = $r['start'];
            } elseif ($r['end'] && !$r['start']) {
                $r['start'] = $r['end'];
            }
            if ($r['start'] && $r['end'] && $r['end'] < $r['start']) {
                $r['end'] = $r['start'];
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------ baselines

    /** The plan as it stands: what a baseline keeps. */
    public static function snapshot(Project $project, array $t): array
    {
        $items = [];
        foreach ($t['tasks'] as $task) {
            $items[$task->id] = [
                'n' => mb_substr((string) $task->heading, 0, 120), 'l' => $task->work_type ?: 'task',
                's' => $task->start_date?->toDateString(), 'e' => $task->due_date?->toDateString(),
                'u' => $task->planned_units !== null ? (float) $task->planned_units : null,
                'h' => round(((int) $task->estimate_hours * 60 + (int) $task->estimate_minutes) / 60, 2),
            ];
        }

        return [
            'taken' => now()->toDateTimeString(),
            'project' => [
                'start' => $project->start_date?->toDateString(), 'deadline' => $project->deadline?->toDateString(),
                'grace' => (int) ($project->grace_days ?? $t['type']?->grace_days ?? 0),
                'planned_units' => (float) $t['totals']['planned_units'], 'estimate_hours' => (float) $t['totals']['estimate_hours'],
                'items' => (int) $t['totals']['items'], 'pct' => ProjectTracker::percent($t),
                'end' => collect($items)->pluck('e')->filter()->max(),
            ],
            'items' => $items,
        ];
    }

    public static function baselines(Project $project): Collection
    {
        return DB::table('tracker_baselines as b')->leftJoin('users as u', 'u.id', '=', 'b.created_by')
            ->where('b.project_id', $project->id)->orderByDesc('b.created_at')->orderByDesc('b.id')
            ->get(['b.id', 'b.name', 'b.created_at', 'b.snapshot', 'u.name as by_name'])
            ->map(function ($b) {
                $b->data = json_decode((string) $b->snapshot, true) ?: ['project' => [], 'items' => []];
                unset($b->snapshot);

                return $b;
            });
    }

    /**
     * What moved since a baseline: the deadline, the last due date, the scope (units, hours, work items), and each piece of
     * work that is now due later or earlier, added or removed.
     */
    public static function compare(array $baseline, Project $project, array $t): array
    {
        $now = self::snapshot($project, $t);
        $bp = $baseline['project'] ?? [];
        $np = $now['project'];
        $days = fn ($a, $b) => $a && $b ? (int) Carbon::parse($a)->diffInDays(Carbon::parse($b), false) : null;

        $moved = [];
        foreach ($now['items'] as $id => $item) {
            $was = $baseline['items'][$id] ?? null;
            if (!$was) {
                continue;
            }
            $slip = $days($was['e'] ?? null, $item['e']);
            $unitsChange = ($item['u'] ?? 0) - ($was['u'] ?? 0);
            if (($slip !== null && $slip !== 0) || abs($unitsChange) > 0.0001 || (($was['e'] ?? null) xor $item['e'])) {
                $moved[] = ['id' => $id, 'name' => $item['n'], 'level' => $item['l'], 'was' => $was['e'] ?? null, 'now' => $item['e'],
                    'slip' => $slip, 'units' => round($unitsChange, 2)];
            }
        }
        usort($moved, fn ($a, $b) => abs($b['slip'] ?? 0) <=> abs($a['slip'] ?? 0));

        $added = array_values(array_map(fn ($id) => ['id' => $id] + $now['items'][$id], array_diff(array_keys($now['items']), array_keys($baseline['items'] ?? []))));
        $removed = array_values(array_map(fn ($id) => ['id' => $id] + $baseline['items'][$id], array_diff(array_keys($baseline['items'] ?? []), array_keys($now['items']))));

        return [
            'deadline' => ['was' => $bp['deadline'] ?? null, 'now' => $np['deadline'], 'days' => $days($bp['deadline'] ?? null, $np['deadline'])],
            'end' => ['was' => $bp['end'] ?? null, 'now' => $np['end'], 'days' => $days($bp['end'] ?? null, $np['end'])],
            'units' => ['was' => (float) ($bp['planned_units'] ?? 0), 'now' => $np['planned_units']],
            'hours' => ['was' => (float) ($bp['estimate_hours'] ?? 0), 'now' => $np['estimate_hours']],
            'items' => ['was' => (int) ($bp['items'] ?? 0), 'now' => $np['items']],
            'pct' => ['was' => (int) ($bp['pct'] ?? 0), 'now' => $np['pct']],
            'later' => count(array_filter($moved, fn ($m) => ($m['slip'] ?? 0) > 0)),
            'earlier' => count(array_filter($moved, fn ($m) => ($m['slip'] ?? 0) < 0)),
            'moved' => $moved, 'added' => $added, 'removed' => $removed,
        ];
    }
}
