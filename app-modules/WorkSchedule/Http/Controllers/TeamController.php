<?php

namespace AppModules\WorkSchedule\Http\Controllers;

use App\Helper\Reply;
use App\Models\Task;
use App\Services\Tracker\TrackerAccess;
use AppModules\WorkSchedule\Services\Schedule;
use AppModules\WorkSchedule\Services\TeamPlan;
use AppModules\WorkSchedule\Services\WorkAlerts;
use Illuminate\Http\Request;

/**
 * Schedule & Map, the people side: Alerts (every running project's late forecasts, overdue work, leave clashes, overbooked
 * people and blockers; mark as seen; send to the bell), and suggested people for a piece of work (side panel) with
 * "Put on this work". The Team tab itself is ScheduleController::show (tab=team). Added 2026-12-12.
 */
class TeamController extends ScheduleController
{
    public function alerts(Request $request)
    {
        abort_if(!WorkAlerts::ready(), 404);
        $this->pageTitle = 'Alerts';
        $this->type = array_key_exists((string) $request->type, WorkAlerts::TYPES) ? $request->type : '';
        $this->show = in_array($request->show, ['new', 'seen', 'all'], true) ? $request->show : 'new';
        $this->projectId = (int) $request->project;

        $projects = Schedule::projects()->with('projectType.stages')->whereNotIn('status', ['finished', 'canceled'])->orderBy('project_name')->limit(300)->get();
        $this->projectList = $projects;
        $chosen = $this->projectId ? $projects->where('id', $this->projectId) : $projects;

        $all = WorkAlerts::build($chosen);
        $seen = array_flip(WorkAlerts::seenKeys(user()->id));
        foreach ($all as $a) {
            $a->seen = isset($seen[$a->key]);
        }

        $this->counts = $all->where('seen', false)->countBy('type');
        $this->seenCount = $all->where('seen', true)->count();
        $this->alerts = $all->when($this->type, fn ($c) => $c->where('type', $this->type))
            ->when($this->show === 'new', fn ($c) => $c->where('seen', false))
            ->when($this->show === 'seen', fn ($c) => $c->where('seen', true))->values();
        $this->canSend = TrackerAccess::manage();

        return view('work-schedule.alerts', $this->data);
    }

    /** Mark alerts as seen (or back to new). */
    public function seen(Request $request)
    {
        $keys = array_values(array_filter(array_map('strval', (array) $request->keys)));
        if (!$keys) {
            $this->fail('Nothing chosen.');
        }
        WorkAlerts::markSeen(user()->id, $keys, !$request->boolean('undo'));

        return Reply::success($request->boolean('undo') ? 'Back in the new alerts.' : 'Marked as seen.');
    }

    /** Send the alerts of every running project to their people's bell now (each person gets each alert once). */
    public function send()
    {
        abort_403(!TrackerAccess::manage());
        $sent = WorkAlerts::notify(company()->id, WorkAlerts::build(WorkAlerts::companyProjects(company()->id)));

        return Reply::success(__(':count alerts sent to the bell.', ['count' => $sent]));
    }

    /** Suggested people for a piece of work (side panel). */
    public function suggest($id, $taskId)
    {
        $this->project = $this->project($id);
        $this->task = $this->workItem($this->project->id, $taskId);
        $this->s = TeamPlan::suggest($this->project, $this->task);
        $this->canManage = TrackerAccess::manage($this->project);

        return $this->panel('work-schedule.suggest', 'Suggested people');
    }

    /** Put one of the suggested people on the work (and on the project). No e-mail. */
    public function assign(Request $request, $id, $taskId)
    {
        $project = $this->project($id, true);
        $task = $this->workItem($project->id, $taskId);
        $userId = (int) $request->user_id;
        if (!TeamPlan::staff($project->company_id)->contains('id', $userId)) {
            $this->fail('Choose an active employee.');
        }
        $added = TeamPlan::assign($task, $userId);

        return Reply::successWithData($added ? 'Added to the work.' : 'Already on this work.',
            ['redirectUrl' => route('work-schedule.show', [$project->id, 'tab' => 'team'])]);
    }

    private function workItem(int $projectId, $taskId): Task
    {
        return Task::with('users')->withSum('timeLogged as minutes_logged', 'total_minutes')
            ->where('project_id', $projectId)->where(fn ($q) => $q->whereNull('work_type')->orWhere('work_type', '!=', 'epic'))
            ->findOrFail((int) $taskId);
    }
}
