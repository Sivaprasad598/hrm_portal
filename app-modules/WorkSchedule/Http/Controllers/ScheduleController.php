<?php

namespace AppModules\WorkSchedule\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Tracker\TrackerBaseController;
use App\Models\Project;
use App\Services\Tracker\ProgressLog;
use App\Services\Tracker\ProjectTracker;
use App\Services\Tracker\TrackerAccess;
use AppModules\WorkSchedule\Services\MapLayers;
use AppModules\WorkSchedule\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Work -> Schedule & Map: every tracked project's forecast and health (index), and one project's schedule: forecast and
 * blockers, Gantt with a baseline, the map, and baselines (show). Project tracker phases 3 and 4.
 */
class ScheduleController extends TrackerBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_if(!Schedule::ready(), 404);
            abort_403(!(TrackerAccess::manage() || in_array(user()->permission('view_projects'), ['all', 'added', 'owned', 'both'], true)));

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->pageTitle = 'Schedule & Map';
        $this->show = in_array($request->show, ['active', 'finished', 'all'], true) ? $request->show : 'active';
        $this->health = array_key_exists((string) $request->health, Schedule::HEALTH) ? $request->health : '';
        $tracker = app(ProjectTracker::class);

        $projects = Schedule::projects()->with('projectType.stages', 'projectType.division')
            ->when($this->show === 'active', fn ($q) => $q->whereNotIn('status', ['finished', 'canceled']))
            ->when($this->show === 'finished', fn ($q) => $q->whereIn('status', ['finished', 'canceled']))
            ->when($request->filled('search'), fn ($q) => $q->where('project_name', 'like', '%' . $request->search . '%'))
            ->orderBy('deadline')->limit(300)->get();

        $latest = DB::table('tracker_baselines')->whereIn('project_id', $projects->pluck('id'))->orderByDesc('id')->get(['project_id', 'snapshot', 'created_at'])
            ->unique('project_id')->keyBy('project_id');
        $layers = DB::table('tracker_map_layers')->whereIn('project_id', $projects->pluck('id'))->selectRaw('project_id, count(*) as n, sum(feature_count) as f')
            ->groupBy('project_id')->get()->keyBy('project_id');

        $rows = $projects->map(function (Project $p) use ($tracker, $latest, $layers) {
            $t = $tracker->forProject($p);
            $f = Schedule::forecast($p, $t);
            $b = $latest->get($p->id);
            $slip = null;
            if ($b) {
                $snap = json_decode((string) $b->snapshot, true) ?: [];
                $was = $snap['project']['deadline'] ?? null;
                $endWas = $snap['project']['end'] ?? null;
                $endNow = $t['tasks']->pluck('due_date')->filter()->max()?->toDateString();
                $slip = $endWas && $endNow ? (int) \Carbon\Carbon::parse($endWas)->diffInDays(\Carbon\Carbon::parse($endNow), false) : null;
                if ($slip === null && $was && $p->deadline) {
                    $slip = (int) \Carbon\Carbon::parse($was)->diffInDays($p->deadline, false);
                }
            }

            return (object) ['project' => $p, 'f' => $f, 'blocked' => $t['totals']['blocked'], 'overdueWork' => $t['totals']['overdue'],
                'baselineSlip' => $slip, 'baselineAt' => $b?->created_at, 'layers' => (int) ($layers->get($p->id)->n ?? 0)];
        });

        $this->counts = $rows->countBy(fn ($r) => $r->f['state']);
        $this->rows = $rows->when($this->health, fn ($c) => $c->filter(fn ($r) => $r->f['state'] === $this->health))
            ->sortBy(fn ($r) => array_search($r->f['state'], Schedule::ORDER) * 100000 + ($r->f['daysLeft'] ?? 99999))->values();

        return view('work-schedule.index', $this->data);
    }

    public function show(Request $request, $id)
    {
        $project = $this->project($id);
        $this->project = $project;
        $this->pageTitle = $project->project_name;
        $this->tab = in_array($request->tab, ['overview', 'team', 'gantt', 'map', 'baselines'], true) ? $request->tab : 'overview';
        $this->canManage = TrackerAccess::manage($project);

        $t = app(ProjectTracker::class)->forProject($project);
        $this->t = $t;
        $this->f = Schedule::forecast($project, $t);
        $this->baselines = Schedule::baselines($project);
        $chosen = $request->filled('baseline') ? $this->baselines->firstWhere('id', (int) $request->baseline) : null;
        $this->baseline = $chosen ?? $this->baselines->first();
        $this->compare = $this->baseline ? Schedule::compare($this->baseline->data, $project, $t) : null;
        $this->layerCount = DB::table('tracker_map_layers')->where('project_id', $project->id)->count();

        if ($this->tab === 'overview') {
            $this->blockers = Schedule::blockers($project);
            $this->burnUp = $t['type'] ? ProgressLog::burnUp($project, $t) : null;
        }
        if ($this->tab === 'team') {
            // the people side (added 2026-12-12): load, leave impact, work with no one on it
            $this->team = \AppModules\WorkSchedule\Services\TeamPlan::team($project, $t);
            $this->impact = \AppModules\WorkSchedule\Services\TeamPlan::leaveImpact($project, $t);
            $this->unassigned = \AppModules\WorkSchedule\Services\TeamPlan::openWork($t)->filter(fn ($x) => $x->users->isEmpty())
                ->sortBy(fn ($x) => $x->due_date?->timestamp ?? PHP_INT_MAX)->values();
        }
        if ($this->tab === 'gantt' || $this->tab === 'map') {
            $this->gantt = Schedule::gantt($t, $this->baseline?->data);
        }
        if ($this->tab === 'map') {
            $this->map = MapLayers::mapData($project, $t, $this->gantt);
            $this->mapProgress = MapLayers::progress($this->map);
            $this->layers = MapLayers::layers($project);
        }

        return view('work-schedule.show', $this->data);
    }

    // ------------------------------------------------------------------ baselines

    public function baselineCreate($id)
    {
        $this->project = $this->project($id, true);
        $this->t = app(ProjectTracker::class)->forProject($this->project);
        $this->count = DB::table('tracker_baselines')->where('project_id', $this->project->id)->count();

        return $this->panel('work-schedule.baseline-form', 'Save a baseline');
    }

    public function baselineStore(Request $request, $id)
    {
        $project = $this->project($id, true);
        $name = trim((string) $request->name);
        if ($name === '') {
            $this->fail('Give the baseline a name, e.g. "As agreed with the client" or "Re-plan after scope change".');
        }
        $t = app(ProjectTracker::class)->forProject($project);
        if ($t['tasks']->isEmpty()) {
            $this->fail('The project has no work yet: add its Epics and Work items first.');
        }
        DB::table('tracker_baselines')->insert([
            'company_id' => company()->id, 'project_id' => $project->id, 'name' => mb_substr($name, 0, 120),
            'snapshot' => json_encode(Schedule::snapshot($project, $t), JSON_UNESCAPED_UNICODE), 'created_by' => user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Reply::successWithData('Baseline saved. Changes to dates and quantities are now measured against it.',
            ['redirectUrl' => route('work-schedule.show', [$project->id, 'tab' => 'baselines'])]);
    }

    public function baselineDestroy($id, $baseline)
    {
        $project = $this->project($id, true);
        $deleted = DB::table('tracker_baselines')->where('project_id', $project->id)->where('id', (int) $baseline)->delete();
        abort_if(!$deleted, 404);

        return Reply::success('Baseline deleted.');
    }

    // ------------------------------------------------------------------

    /** The project, if the user may see it (and manage it, for changes) and it is set up in the tracker. */
    protected function project($id, bool $manage = false): Project
    {
        $project = Project::with('projectType.stages')->findOrFail((int) $id);
        abort_if(!$project->project_type_id, 404);
        abort_403(!Schedule::canSee($project) || ($manage && !TrackerAccess::manage($project)));

        return $project;
    }
}
