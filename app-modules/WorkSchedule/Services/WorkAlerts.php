<?php

namespace AppModules\WorkSchedule\Services;

use App\Models\Project;
use App\Models\Task;
use App\Services\Tracker\Capacity;
use App\Services\Tracker\ProjectTracker;
use AppModules\WorkSchedule\Notifications\WorkAlert;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Alerts on the running tracked projects (Schedule & Map -> Alerts, and the bell once a day):
 *   late      the forecast finishes after the last grace day, the project is past it, or it has stalled;
 *   overdue   a work item or task past its due date and not done;
 *   leave     someone's leave leaves too few hours for their work before its due date (TeamPlan::leaveImpact);
 *   overload  someone has more work booked than hours over the next two weeks;
 *   blocked   a blocker open 3+ days, or past its needed-by date.
 *
 * Every alert has a key that changes when the situation changes (a new due date, a new state...): a person who marked it
 * as seen does not see it again until then, and the bell gets it once (tracker_alert_states).
 * Titles and texts are English with :placeholders, translated where they are shown.
 */
class WorkAlerts
{
    public const TYPES = [
        'late' => ['Running late', 'fa-flag-checkered', 'red'],
        'overdue' => ['Overdue work', 'fa-clock', 'red'],
        'leave' => ['Leave clashes', 'fa-umbrella-beach', 'amber'],
        'overload' => ['Overbooked people', 'fa-weight-hanging', 'amber'],
        'blocked' => ['Blocked', 'fa-ban', 'red'],
        // money (2026-12-14): only for the people who see project profit
        'bill' => ['Ready to bill', 'fa-file-invoice', 'amber'],
        'margin' => ['Low margin', 'fa-percent', 'red'],
    ];

    /** The alert types about money. */
    public const MONEY = ['bill', 'margin'];

    /** Blockers older than this many days are an alert. */
    public const BLOCKER_DAYS = 3;

    /** Booked over capacity by this share (and 4+ hours) is overbooked. */
    public const OVERLOAD = 1.1;

    public static function ready(): bool
    {
        return Schema::hasTable('tracker_alert_states');
    }

    /** The running tracked projects of a company (no user filter: for the daily run). */
    public static function companyProjects(int $companyId): Collection
    {
        return Project::withoutGlobalScopes()->where('company_id', $companyId)->whereNotNull('project_type_id')->whereNull('deleted_at')
            ->whereNotIn('status', ['finished', 'canceled'])->with('projectType.stages')->get();
    }

    /**
     * Every alert on these projects, the worst first.
     *
     * @return Collection<int, object{key: string, type: string, tone: string, title: string, text: string, params: array, url: string, project: Project, at: ?Carbon, to: int[]}>
     */
    public static function build(Collection $projects): Collection
    {
        $tracker = app(ProjectTracker::class);
        $today = now()->startOfDay();
        $alerts = collect();
        $people = [];   // user id => [project ids] - everyone on open work, for the load check
        $names = [];

        foreach ($projects as $project) {
            $t = $tracker->forProject($project);
            $owners = self::owners($project);
            $url = route('work-schedule.show', $project->id);

            // the forecast
            $f = Schedule::forecast($project, $t);
            if (in_array($f['state'], ['late', 'overdue', 'stalled'], true)) {
                $fmt = fn (?Carbon $d) => $d ? $d->format('d M Y') : '-';
                [$title, $text] = match ($f['state']) {
                    'late' => [':project will finish late', 'Forecast finish :finish, :slip days after the last grace day :final.'],
                    'overdue' => [':project is past its deadline', 'The last grace day was :final; :left :unit still to do.'],
                    default => [':project has stalled', 'Nothing finished in the last :days days; :left :unit still to do.'],
                };
                $alerts->push(self::alert('late', 'f:' . $project->id . ':' . $f['state'], $title, $text, [
                    'project' => $project->project_name, 'finish' => $fmt($f['finish']), 'final' => $fmt($f['final']),
                    'slip' => $f['finish'] && $f['final'] ? (int) $f['final']->diffInDays($f['finish']) : 0,
                    'left' => rtrim(rtrim(number_format($f['left'], 1), '0'), '.'), 'unit' => $f['unit'], 'days' => $f['days'],
                ], $url, $project, $f['deadline'], $owners, $f['state'] === 'stalled' ? 'amber' : 'red'));
            }

            // overdue work
            $open = TeamPlan::openWork($t);
            foreach ($open as $task) {
                foreach ($task->users as $u) {
                    $people[$u->id][$project->id] = true;
                    $names[$u->id] = $u->name;
                }
                if ($task->due_date && $task->due_date->copy()->startOfDay()->lt($today)) {
                    $late = (int) $task->due_date->copy()->startOfDay()->diffInDays($today);
                    $alerts->push(self::alert('overdue', 'o:' . $task->id . ':' . $task->due_date->toDateString(), ':task is overdue',
                        ':project · due :due (:late days ago)' . ($task->users->isEmpty() ? ' · no one on it' : ' · :people'), [
                            'task' => $task->heading, 'project' => $project->project_name, 'due' => $task->due_date->format('d M Y'), 'late' => $late,
                            'people' => $task->users->pluck('name')->take(3)->implode(', '),
                        ], route('tasks.show', $task->id), $project, $task->due_date, array_merge($task->users->pluck('id')->all(), $owners)));
                }
            }

            // leave clashes
            $impact = TeamPlan::leaveImpact($project, $t);
            foreach ($impact['people'] as $row) {
                foreach ($row->items->where('risk', true) as $i) {
                    $alerts->push(self::alert('leave', 'l:' . $i->task->id . ':' . $row->user->id . ':' . $row->days->first()->date->toDateString(),
                        'Leave of :person puts :task at risk', ':project · :leave leave days before the due date :due; :short h short', [
                            'person' => $row->user->name, 'task' => $i->task->heading, 'project' => $project->project_name,
                            'leave' => rtrim(rtrim(number_format($i->leaveDays, 1), '0'), '.'), 'due' => $i->due?->format('d M Y'), 'short' => abs($i->free),
                        ], route('work-schedule.show', [$project->id, 'tab' => 'team']), $project, $i->due, $owners));
                }
            }

            // blockers
            if (Schema::hasTable('task_blockers')) {
                foreach (Schedule::blockers($project) as $b) {
                    $age = (int) Carbon::parse($b->created_at)->startOfDay()->diffInDays($today);
                    $pastNeed = $b->needed_by && Carbon::parse($b->needed_by)->lt($today);
                    if ($age < self::BLOCKER_DAYS && !$pastNeed) {
                        continue;
                    }
                    $alerts->push(self::alert('blocked', 'b:' . $b->id, ':task is blocked', ':project · open :age days · :need', [
                        'task' => $b->heading, 'project' => $project->project_name, 'age' => $age, 'need' => \Illuminate\Support\Str::limit((string) $b->need, 90),
                    ], route('tasks.show', $b->task_id) . '?view=roadblocks', $project, Carbon::parse($b->created_at), $owners, $b->urgency === 'urgent' ? 'red' : 'amber'));
                }
            }
        }

        // money: milestones ready to bill, margin at completion under the alert level (2026-12-14)
        $alerts = $alerts->concat(self::money($projects));

        // overbooked people over the next two weeks
        if ($people) {
            $from = $today->copy();
            $to = $today->copy()->addDays(TeamPlan::LOAD_DAYS - 1);
            $week = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $byId = $projects->keyBy('id');
            foreach (app(Capacity::class)->window(array_keys($people), $from, $to) as $uid => $w) {
                if ($w['booked'] <= $w['capacity'] * self::OVERLOAD || $w['booked'] - $w['capacity'] < 4) {
                    continue;
                }
                $theirs = collect(array_keys($people[$uid]))->map(fn ($pid) => $byId->get($pid))->filter();
                $first = $theirs->first();
                $owners = $theirs->flatMap(fn ($p) => self::owners($p))->all();
                $load = $w['capacity'] > 0 ? (int) round($w['booked'] / $w['capacity'] * 100) : 999;
                $alerts->push(self::alert('overload', 'c:' . $uid . ':' . $week, ':person is overbooked',
                    ':booked h booked against :capacity h free in the next :days days (:load%) · :projects', [
                        'person' => $names[$uid] ?? '?', 'booked' => $w['booked'], 'capacity' => $w['capacity'], 'days' => TeamPlan::LOAD_DAYS, 'load' => $load,
                        'projects' => $theirs->pluck('project_name')->take(3)->implode(', '),
                    ], route('project-tracker.person', $uid), $first, null, array_merge([$uid], $owners)));
            }
        }

        $order = array_flip(array_keys(self::TYPES));

        return $alerts->sortBy(fn ($a) => [$a->tone === 'red' ? 0 : 1, $order[$a->type], $a->at?->timestamp ?? PHP_INT_MAX])->values();
    }

    /**
     * Billing milestones ready to bill and projects whose margin at completion is under the company's alert level. Only
     * for the people who see project profit: none when someone else is looking; the daily run sends them to those people.
     */
    public static function money(Collection $projects): Collection
    {
        $out = collect();
        if ($projects->isEmpty() || !class_exists(Billing::class) || !Billing::ready() || (user() && !\App\Services\Tracker\ProjectFinance::canSee())) {
            return $out;
        }

        $companyId = (int) $projects->first()->company_id;
        $to = self::moneyPeople($companyId);
        $level = \App\Models\ProjectTrackerSetting::forCompany($companyId)->margin_alert;
        $withMilestones = DB::table('tracker_bill_milestones')->whereIn('project_id', $projects->pluck('id'))->distinct()->pluck('project_id')->all();

        foreach ($projects as $project) {
            $url = route('projects.show', $project->id) . '?tab=profitability';

            if (in_array($project->id, $withMilestones)) {
                foreach (Billing::forProject($project)->where('state', 'ready') as $m) {
                    $out->push(self::alert('bill', 'm:' . $m->id, ':milestone is ready to bill', ':project · :amount before GST · delivered :date', [
                        'milestone' => $m->name, 'project' => $project->project_name, 'amount' => '₹' . number_format((float) $m->amount),
                        'date' => Carbon::parse($m->delivered_at)->format('d M Y'),
                    ], $url, $project, Carbon::parse($m->delivered_at), $to));
                }
            }

            if ($level !== null && (float) $project->project_budget > 0) {
                $margin = \Illuminate\Support\Facades\Cache::remember('ws-margin:' . $project->id . ':' . now()->format('Y-m-d'), 21600,
                    fn () => app(\App\Services\Tracker\ProjectFinance::class)->forProject($project)['forecast']['final_margin'] ?? null);
                if ($margin !== null && $margin < (float) $level) {
                    $out->push(self::alert('margin', 'g:' . $project->id . ':' . now()->format('Y-m'), ':project margin is :margin%',
                        'Margin at completion :margin%, under the :level% alert level.', [
                            'project' => $project->project_name, 'margin' => $margin, 'level' => rtrim(rtrim(number_format((float) $level, 1), '0'), '.'),
                        ], $url, $project, null, $to));
                }
            }
        }

        return $out;
    }

    /** Who gets the money alerts in the bell: active CFO, CEO and Manager Admin. */
    public static function moneyPeople(int $companyId): array
    {
        return DB::table('users as u')->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('u.company_id', $companyId)->where('u.status', 'active')->whereIn('r.name', ['cfo', 'ceo', 'manager_admin'])
            ->distinct()->pluck('u.id')->map(fn ($id) => (int) $id)->all();
    }

    /** The project's admin, else whoever added it. */
    public static function owners(?Project $project): array
    {
        if (!$project) {
            return [];
        }

        return array_values(array_filter([(int) ($project->project_admin ?: $project->added_by)]));
    }

    /** Keys this person marked as seen. */
    public static function seenKeys(int $userId): array
    {
        return DB::table('tracker_alert_states')->where('user_id', $userId)->whereNotNull('seen_at')->pluck('alert_key')->all();
    }

    public static function markSeen(int $userId, array $keys, bool $seen = true): void
    {
        foreach (array_slice(array_unique($keys), 0, 500) as $key) {
            $key = mb_substr((string) $key, 0, 120);
            $row = DB::table('tracker_alert_states')->where('user_id', $userId)->where('alert_key', $key);
            if ($row->exists()) {
                $row->update(['seen_at' => $seen ? now() : null, 'updated_at' => now()]);
            } elseif ($seen) {
                DB::table('tracker_alert_states')->insert(['company_id' => company()?->id ?? 0, 'user_id' => $userId, 'alert_key' => $key,
                    'seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * Send each alert to its people's bell, once per person and key (never e-mail). Returns how many went.
     */
    public static function notify(int $companyId, Collection $alerts): int
    {
        $sent = 0;
        foreach ($alerts as $a) {
            foreach (array_unique(array_filter(array_map('intval', $a->to))) as $uid) {
                $fresh = DB::table('tracker_alert_states')->insertOrIgnore(['company_id' => $companyId, 'user_id' => $uid, 'alert_key' => $a->key,
                    'notified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                if (!$fresh) {
                    // known: send only if it never went to the bell (it was only marked seen)
                    $updated = DB::table('tracker_alert_states')->where('user_id', $uid)->where('alert_key', $a->key)->whereNull('notified_at')->whereNull('seen_at')
                        ->update(['notified_at' => now(), 'updated_at' => now()]);
                    if (!$updated) {
                        continue;
                    }
                }
                try {
                    $user = \App\Models\User::withoutGlobalScopes()->find($uid);
                    if ($user && $user->status === 'active') {
                        $user->notify(new WorkAlert($a->type, $a->title, $a->text, $a->params, $a->url));
                        $sent++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Work alert not sent: ' . $e->getMessage());
                }
            }
        }

        return $sent;
    }

    private static function alert(string $type, string $key, string $title, string $text, array $params, string $url, ?Project $project, ?Carbon $at, array $to, ?string $tone = null): object
    {
        return (object) ['key' => mb_substr($key, 0, 120), 'type' => $type, 'tone' => $tone ?? self::TYPES[$type][2], 'title' => $title, 'text' => $text,
            'params' => $params, 'url' => $url, 'project' => $project, 'at' => $at, 'to' => array_values(array_unique(array_filter(array_map('intval', $to)))), 'seen' => false];
    }
}
