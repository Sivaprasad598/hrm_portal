<?php

namespace AppModules\RecruitPlus\Services;

use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobPosition;
use App\Models\RecruitInterview;
use App\Models\RecruitLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Recruitment -> Reports: the applications received in a period and what became of them up to today.
 *
 * "Reached" a stage counts every application that was ever in it or past it, from the stage it has now and the moves
 * on the timeline: someone rejected after the interview did reach Interview. The interviewers' table goes by the
 * interview's date instead.
 */
class Reports
{
    public const FLOW = ['new', 'shortlisted', 'interview', 'selected', 'offered', 'offer_accepted', 'joined'];

    public function __construct(private Carbon $from, private Carbon $to, private ?int $positionId = null, private ?array $departmentIds = null)
    {
    }

    public function all(): array
    {
        $apps = $this->applications()->get(['id', 'candidate_id', 'job_position_id', 'stage', 'stage_reason', 'stage_changed_at', 'source', 'created_at']);
        $logs = collect();

        foreach ($apps->pluck('id')->chunk(1000) as $ids) {
            $logs = $logs->concat(RecruitLog::whereIn('job_application_id', $ids)->whereNotNull('to_stage')->orderBy('id')
                ->get(['job_application_id', 'from_stage', 'to_stage', 'created_at']));
        }

        $logs = $logs->groupBy('job_application_id');
        $order = array_flip(self::FLOW);

        foreach ($apps as $app) {
            $mine = $logs->get($app->id, collect());
            $app->reached = max(0, ...$mine->pluck('to_stage')->concat($mine->pluck('from_stage'))->push($app->stage)->map(fn ($s) => $order[$s] ?? 0)->all());
            $joined = $app->stage === 'joined' ? ($mine->where('to_stage', 'joined')->last()?->created_at ?? $app->stage_changed_at) : null;
            $app->days_to_join = $joined ? max(0, (int) $app->created_at->diffInDays($joined)) : null;
        }

        $offers = collect();

        foreach ($apps->pluck('id')->chunk(1000) as $ids) {
            $offers = $offers->concat(JobOffer::whereIn('job_application_id', $ids)->whereNotNull('sent_at')->get(['job_application_id', 'status']));
        }

        $accepted = $offers->where('status', 'accepted')->count();
        $answered = $accepted + $offers->whereIn('status', ['declined', 'expired'])->count();
        $joined = $apps->where('stage', 'joined');

        return [
            'total' => $apps->count(),
            'active' => $apps->whereIn('stage', JobApplication::ACTIVE)->count(),
            'joined' => $joined->count(),
            'days' => $joined->isNotEmpty() ? (int) round($joined->avg('days_to_join')) : null,
            'offers' => $offers->count(),
            'accepted' => $accepted,
            'answered' => $answered,
            'acceptance' => $answered ? (int) round($accepted * 100 / $answered) : null,
            'open' => JobPosition::where('status', 'open')->when($this->positionId, fn ($q) => $q->where('id', $this->positionId))
                ->when($this->departmentIds, fn ($q) => $q->whereIn('department_id', $this->departmentIds))->count(),
            'funnel' => collect(self::FLOW)->mapWithKeys(fn ($stage, $i) => [$stage => $apps->where('reached', '>=', $i)->count()]),
            'positions' => $this->byPosition($apps),
            'sources' => $this->bySource($apps),
            'reasons' => $apps->where('stage', 'rejected')->groupBy(fn ($a) => trim((string) $a->stage_reason) ?: 'No reason given')->map->count()->sortDesc(),
            'months' => $this->byMonth($apps),
            'interviewers' => $this->interviewers(),
        ];
    }

    private function applications()
    {
        return JobApplication::whereBetween('created_at', [$this->from, $this->to])
            ->when($this->positionId, fn ($q) => $q->where('job_position_id', $this->positionId))
            ->when($this->departmentIds, fn ($q) => $q->whereHas('position', fn ($p) => $p->whereIn('department_id', $this->departmentIds)));
    }

    private function line(Collection $apps): array
    {
        $at = array_flip(self::FLOW);

        return [
            'total' => $apps->count(),
            'interview' => $apps->where('reached', '>=', $at['interview'])->count(),
            'offered' => $apps->where('reached', '>=', $at['offered'])->count(),
            'joined' => $apps->where('stage', 'joined')->count(),
            'rejected' => $apps->where('stage', 'rejected')->count(),
            'active' => $apps->whereIn('stage', JobApplication::ACTIVE)->count(),
        ];
    }

    private function byPosition(Collection $apps): Collection
    {
        $positions = JobPosition::whereIn('id', $apps->pluck('job_position_id')->filter()->unique())->get()->keyBy('id');

        return $apps->groupBy(fn ($a) => $a->job_position_id ?: 0)->map(fn ($group, $id) => [
            'id' => $id, 'label' => $positions[$id]->title ?? null, 'code' => $positions[$id]->code ?? null, 'openings' => $positions[$id]->openings ?? null,
        ] + $this->line($group))->sortByDesc('total')->values();
    }

    private function bySource(Collection $apps): Collection
    {
        return $apps->groupBy('source')->map(fn ($group, $source) => ['label' => Candidate::SOURCES[$source][0] ?? ucfirst((string) $source)] + $this->line($group))
            ->sortByDesc('total')->values();
    }

    /** Every month of the period, the empty ones too. @return Collection<string, array{total: int, joined: int}> */
    private function byMonth(Collection $apps): Collection
    {
        $tz = company()->timezone;
        $groups = $apps->groupBy(fn ($a) => $a->created_at->copy()->tz($tz)->format('Y-m'));
        $out = collect();

        for ($m = $this->from->copy()->tz($tz)->startOfMonth(); $m->lte($this->to); $m->addMonth()) {
            $group = $groups->get($m->format('Y-m'), collect());
            $out[$m->format('Y-m')] = ['total' => $group->count(), 'joined' => $group->where('stage', 'joined')->count()];
        }

        return $out;
    }

    private function interviewers(): Collection
    {
        $rows = [];

        $interviews = RecruitInterview::with('feedback')->whereIn('status', ['scheduled', 'completed'])->whereBetween('starts_at', [$this->from, $this->to])
            ->when($this->positionId || $this->departmentIds, fn ($q) => $q->whereHas('application', fn ($a) => $a
                ->when($this->positionId, fn ($x) => $x->where('job_position_id', $this->positionId))
                ->when($this->departmentIds, fn ($x) => $x->whereHas('position', fn ($p) => $p->whereIn('department_id', $this->departmentIds)))))
            ->get();

        foreach ($interviews as $interview) {
            $held = $interview->endsAt()->isPast();

            foreach ($interview->interviewer_ids ?: [] as $id) {
                $rows[$id] ??= ['interviews' => 0, 'given' => 0, 'pending' => 0, 'ratings' => []];
                $rows[$id]['interviews']++;
                $mine = $interview->feedback->firstWhere('user_id', $id);

                if ($mine) {
                    $rows[$id]['given']++;
                    $rows[$id]['ratings'][] = (float) $mine->overall;
                } elseif ($held && ($interview->round_type === 'test' ? $interview->marks === null : $interview->result === null)) {
                    $rows[$id]['pending']++;   // a test needs marks from one of the panel, not a scorecard from each
                }
            }
        }

        $names = User::withoutGlobalScopes()->whereIn('id', array_keys($rows))->pluck('name', 'id');

        return collect($rows)->map(fn ($r, $id) => ['name' => $names[$id] ?? '#' . $id, 'rating' => $r['ratings'] ? round(array_sum($r['ratings']) / count($r['ratings']), 1) : null] + $r)
            ->sortBy([['pending', 'desc'], ['interviews', 'desc']])->values();
    }
}
