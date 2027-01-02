<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Tracker\TrackerWorkController;
use App\Models\Task;
use App\Models\TaskBlocker;
use App\Models\TaskboardColumn;
use App\Services\Tracker\ProgressLog;
use App\Services\Tracker\TrackerAccess;
use App\Traits\ProjectProgress;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * My Work / Tasks in the app (2027-01-02): the tasks the signed-in person is on, one task with its
 * steps and history, one progress update (hours as a timesheet entry, units done, the step) and a
 * status change. The update goes through the website's My Work save (TrackerWorkController::update),
 * so timesheet rules, approvals and the progress log are the website's. The status change follows
 * the website's Tasks "change status" (same permission, On Hold needs a roadblock).
 */
class MyTaskController extends MobileController
{
    use ProjectProgress;
    use RunsWebStep;

    private const GROUPS = ['blocked' => 'Held up', 'late' => 'Late', 'today' => 'Due today', 'week' => 'This week',
        'later' => 'Later', 'none' => 'No due date', 'completed' => 'Completed'];

    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:open,completed,all',
            'project_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $me = (int) $this->me()->id;
        $status = $request->status ?: 'open';
        $completed = TaskboardColumn::completeColumn()?->id;

        $page = $this->mine()
            ->with(['project:id,project_name,project_type_id', 'project.projectType', 'trackerStage:id,name', 'boardColumn:id,column_name,slug,label_color'])
            ->when($completed && $status === 'open', fn ($q) => $q->where('board_column_id', '!=', $completed))
            ->when($completed && $status === 'completed', fn ($q) => $q->where('board_column_id', $completed))
            ->when($request->project_id, fn ($q, $p) => $q->where('project_id', $p))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('heading', 'like', "%{$s}%")->orWhere('task_short_code', 'like', "%{$s}%")))
            ->when($status === 'completed', fn ($q) => $q->orderByDesc('completed_on')->orderByDesc('id'), fn ($q) => $q->orderByRaw('due_date is null, due_date')->orderBy('id'))
            ->paginate((int) ($request->per_page ?: 50));

        $tasks = collect($page->items());
        $ids = $tasks->pluck('id');
        $extra = $this->extras($ids, $me);

        // the day and the week, as on My Work
        $tz = $this->tz();
        $today = now($tz)->startOfDay();
        $open = $this->mine()->when($completed, fn ($q) => $q->where('board_column_id', '!=', $completed));
        $openIds = (clone $open)->pluck('id');
        $blockedIds = DB::table('task_blockers')->whereIn('task_id', $openIds)->where('status', 'open')->distinct()->pluck('task_id');

        return $this->ok([
            'status' => $status,
            'summary' => [
                'open' => $openIds->count(),
                'late' => (clone $open)->whereNotNull('due_date')->where('due_date', '<', $today->copy()->setTimezone('UTC'))->count(),
                'held_up' => $blockedIds->count(),
                'hours_today' => $this->hours($me, $today, $today->copy()->endOfDay()),
                'hours_this_week' => $this->hours($me, $today->copy()->startOfWeek(Carbon::MONDAY), $today->copy()->endOfWeek(Carbon::SUNDAY)),
            ],
            'projects' => DB::table('projects')->whereIn('id', $this->mine()->whereNotNull('project_id')->select('project_id'))
                ->orderBy('project_name')->get(['id', 'project_name'])->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->project_name])->values(),
            'tasks' => $tasks->map(fn ($t) => $this->row($t, $extra))->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show($id)
    {
        $task = $this->find($id);

        if (!$task) {
            return $this->fail('Task not found.', 404);
        }

        $me = (int) $this->me()->id;
        $extra = $this->extras(collect([$task->id]), $me);
        $stages = $task->project?->projectType?->stages ?? collect();

        return $this->ok($this->row($task, $extra) + [
            'description' => $task->description ? trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $task->description)))) : null,
            'start_date' => $task->start_date ? Carbon::parse($task->start_date)->toDateString() : null,
            'estimate_minutes' => (int) $task->estimate_hours * 60 + (int) $task->estimate_minutes,
            'assignees' => $task->users->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name, 'photo_url' => $u->image_url])->values(),
            'stages' => $stages->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name])->values(),
            'statuses' => TaskboardColumn::orderBy('priority')->get(['id', 'column_name', 'slug', 'label_color'])
                ->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->column_name, 'color' => $c->label_color])->values(),
            'roadblocks' => DB::table('task_blockers as b')->leftJoin('users as u', 'u.id', '=', 'b.blocking_user_id')
                ->where('b.task_id', $task->id)->where('b.status', 'open')->orderBy('b.created_at')
                ->get(['b.need', 'b.needed_by', 'b.urgency', 'b.created_at', 'u.name'])
                ->map(fn ($b) => ['need' => $b->need, 'from' => $b->name, 'needed_by' => $b->needed_by ? Carbon::parse($b->needed_by)->toDateString() : null,
                    'urgency' => $b->urgency, 'raised_at' => $this->time($b->created_at)])->values(),
            'history' => ProgressLog::history($task, 15)->map(fn ($l) => [
                'at' => $this->time($l->logged_at),
                'by' => $l->by_name,
                'from_step' => $l->from_name,
                'to_step' => $l->to_name,
                'units_before' => $l->units_before !== null ? (float) $l->units_before : null,
                'units_after' => $l->units_after !== null ? (float) $l->units_after : null,
                'sent_back' => (bool) $l->rework,
                'note' => $l->note,
            ])->values(),
            'my_hours_today' => $this->hours($me, now($this->tz())->startOfDay(), now($this->tz())->endOfDay()),
            'can_change_status' => $this->canChangeStatus($task),
        ]);
    }

    /**
     * One update: date (Y-m-d, default today, up to 7 days back), hours + minutes (a timesheet entry),
     * memo, done_units, stage_id, reason (needed when the step goes back). At least one of them.
     */
    public function progress(Request $request, $id)
    {
        $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'hours' => 'nullable|integer|min:0|max:16',
            'minutes' => 'nullable|integer|min:0|max:59',
            'memo' => 'nullable|string|max:1000',
            'done_units' => 'nullable|numeric|min:0',
            'stage_id' => 'nullable|integer',
            'reason' => 'nullable|string|max:1000',
        ], ['date.*' => 'Give the day as YYYY-MM-DD.', 'hours.*' => 'Hours: 0 to 16.', 'minutes.*' => 'Minutes: 0 to 59.']);

        if (!$this->find($id)) {
            return $this->fail('Task not found.', 404);
        }

        // the website's form takes the day in the company's date format
        $day = $request->date ? Carbon::createFromFormat('Y-m-d', $request->date, $this->tz()) : now($this->tz());
        $web = Request::create('/', 'POST', ['date' => $day->format(company()->date_format)] + $request->only('hours', 'minutes', 'memo', 'done_units', 'stage_id', 'reason'));

        [$ok, $message, $status] = $this->runWeb(fn () => app(TrackerWorkController::class)->update($web, $id));

        if (!$ok) {
            return $this->fail($message ?: 'This could not be saved.', $status);
        }

        return $this->ok($this->show($id)->getData(true)['data'], $message ?: 'Saved.');
    }

    /** status: a slug from the task's "statuses" (to_do, doing, completed ...). On Hold needs a roadblock raised on the website. */
    public function status(Request $request, $id)
    {
        $request->validate(['status' => 'required|string|max:50'], ['status.required' => 'Choose the status.']);

        $task = $this->find($id);

        if (!$task) {
            return $this->fail('Task not found.', 404);
        }

        if (!$this->canChangeStatus($task)) {
            return $this->fail('You are not allowed to change the status of this task.', 403);
        }

        $column = TaskboardColumn::where('slug', $request->status)->first();

        if (!$column) {
            return $this->fail('Choose one of the statuses of the task.', 422);
        }

        if ((int) $task->board_column_id === (int) $column->id) {
            return $this->fail('The task is already ' . $column->column_name . '.', 409);
        }

        if ($column->slug === 'on_hold' && !TaskBlocker::where('task_id', $task->id)->open()->exists()) {
            return $this->fail(__('messages.roadblockRequired'), 422);
        }

        if ($task->status === 'completed' && $column->slug !== 'completed') {
            $task->approval_send = 0;
        }

        $task->board_column_id = $column->id;
        $task->status = $column->slug === 'completed' ? 'completed' : 'incomplete';
        $task->completed_on = $column->slug === 'completed' ? now()->format('Y-m-d') : null;
        $task->save();

        if ($task->project_id && $task->project) {
            if ($task->project->calculate_task_progress === 'task_completion') {
                $this->calculateProjectProgress($task->project_id, 'true');
            } elseif ($task->project->calculate_task_progress === 'project_total_time') {
                $this->calculateProjectProgressByTime($task->project_id);
            }
        }

        return $this->ok($this->show($id)->getData(true)['data'], 'Status changed to ' . $column->column_name . '.');
    }

    // ------------------------------------------------------------------ helpers

    /** The tasks I am on (epics are groupings, not work). */
    private function mine()
    {
        $me = (int) $this->me()->id;

        return Task::query()->whereHas('users', fn ($q) => $q->where('users.id', $me))
            ->where(fn ($q) => $q->whereNull('work_type')->orWhere('work_type', '!=', 'epic'));
    }

    /** A task of mine, or of a project I manage (as on the website's My Work). */
    private function find($id): ?Task
    {
        $task = Task::with(['project.projectType.stages', 'users:id,name,image', 'trackerStage:id,name', 'boardColumn:id,column_name,slug,label_color'])->find((int) $id);

        if (!$task || !($task->users->contains('id', $this->me()->id) || ($task->project && TrackerAccess::manage($task->project)))) {
            return null;
        }

        return $task;
    }

    private function canChangeStatus(Task $task): bool
    {
        $me = (int) $this->me()->id;
        $mine = $task->users->contains('id', $me);
        $permission = user()->permission('change_status');

        return $permission === 'all'
            || ($permission === 'added' && (int) $task->added_by === $me)
            || ($permission === 'owned' && $mine)
            || ($permission === 'both' && ($mine || (int) $task->added_by === $me))
            || ($task->project && (int) $task->project->project_admin === $me);
    }

    private function extras($ids, int $me): array
    {
        return [
            'logged' => DB::table('project_time_logs')->whereIn('task_id', $ids)->groupBy('task_id')->selectRaw('task_id, sum(total_minutes) as m')->pluck('m', 'task_id'),
            'mine' => DB::table('project_time_logs')->whereIn('task_id', $ids)->where('user_id', $me)->groupBy('task_id')->selectRaw('task_id, sum(total_minutes) as m')->pluck('m', 'task_id'),
            'blocked' => DB::table('task_blockers')->whereIn('task_id', $ids)->where('status', 'open')->pluck('task_id')->flip(),
            'sent_back' => DB::table('tracker_progress_logs')->whereIn('task_id', $ids)->where('rework', 1)->where('logged_at', '>=', now()->subDays(14))
                ->orderByDesc('logged_at')->get(['task_id', 'note'])->unique('task_id')->pluck('note', 'task_id'),
        ];
    }

    private function row(Task $t, array $extra): array
    {
        $tz = $this->tz();
        $today = now($tz)->startOfDay();
        $due = $t->due_date ? Carbon::parse($t->due_date)->timezone($tz)->startOfDay() : null;
        $done = $t->boardColumn?->slug === 'completed';
        $group = match (true) {
            $done => 'completed',
            isset($extra['blocked'][$t->id]) || $t->boardColumn?->slug === 'on_hold' => 'blocked',
            !$due => 'none',
            $due->lt($today) => 'late',
            $due->eq($today) => 'today',
            $due->lte($today->copy()->endOfWeek(Carbon::SUNDAY)) => 'week',
            default => 'later',
        };

        return [
            'id' => (int) $t->id,
            'code' => $t->task_short_code,
            'heading' => $t->heading,
            'project' => $t->project ? ['id' => (int) $t->project->id, 'name' => $t->project->project_name] : null,
            'status' => $t->boardColumn ? ['slug' => $t->boardColumn->slug, 'name' => $t->boardColumn->column_name, 'color' => $t->boardColumn->label_color] : null,
            'step' => $t->trackerStage?->name,
            'priority' => $t->priority,
            'due_date' => $due?->toDateString(),
            'completed_on' => $t->completed_on ? Carbon::parse($t->completed_on)->toDateString() : null,
            'group' => $group,
            'group_label' => self::GROUPS[$group],
            'planned_units' => $t->planned_units !== null ? (float) $t->planned_units : null,
            'done_units' => $t->done_units !== null ? (float) $t->done_units : null,
            'unit' => $t->project?->projectType?->unitText(),
            'hours_logged' => round(((int) ($extra['logged'][$t->id] ?? 0)) / 60, 1),
            'my_hours' => round(((int) ($extra['mine'][$t->id] ?? 0)) / 60, 1),
            'held_up' => isset($extra['blocked'][$t->id]),
            'sent_back' => isset($extra['sent_back'][$t->id]) ? ['note' => $extra['sent_back'][$t->id]] : null,
        ];
    }

    private function hours(int $me, Carbon $from, Carbon $to): float
    {
        return round(DB::table('project_time_logs')->where('user_id', $me)
            ->whereBetween('start_time', [$from->copy()->setTimezone('UTC'), $to->copy()->setTimezone('UTC')])->sum('total_minutes') / 60, 1);
    }
}
