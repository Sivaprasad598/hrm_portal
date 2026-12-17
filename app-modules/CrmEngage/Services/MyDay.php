<?php

namespace AppModules\CrmEngage\Services;

use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> My Day: everything one person should act on today, in one list, each with its one-click actions.
 *   waiting   leads handed to me to accept (and, for a Sales Manager, the unassigned queue)
 *   overdue   my lead follow-ups past their date
 *   today     my lead follow-ups due today, nurture re-checks due
 *   meetings  my meetings today, and past meetings still without a result
 *   accounts  follow-ups I set on account activities, due or overdue (last 30 days)
 *   vendor    vendor-empanelment follow-ups and renewals due, where I am the BD owner
 *   upcoming  my lead follow-ups in the next 7 days (a count and the first few)
 */
class MyDay
{
    public static function for(int $userId): array
    {
        $tz = company()->timezone;
        $today = now($tz)->toDateString();
        $week = now($tz)->addDays(7)->toDateString();
        $mine = fn ($q) => $q->where('l.owner_id', $userId);

        $leads = fn () => Leads::query()->whereIn('l.status', Leads::OPEN);

        $waiting = (clone $leads())->where('l.status', 'qualified')->where('l.handoff_status', 'pending')->where('l.handoff_to_id', $userId)
            ->orderBy('l.handoff_due_at')->get();
        $queue = LeadAccess::isManager()
            ? (clone $leads())->where('l.status', 'qualified')->where('l.handoff_status', 'pending')->whereNull('l.handoff_to_id')->orderBy('l.updated_at')->get()
            : collect();

        $overdue = $mine((clone $leads())->where('l.next_action_date', '<', $today))->orderBy('l.next_action_date')->get();
        $dueToday = $mine((clone $leads())->where(fn ($q) => $q->where('l.next_action_date', $today)
            ->orWhere(fn ($w) => $w->where('l.status', 'nurture')->where('l.recheck_date', '<=', $today)->where(fn ($x) => $x->whereNull('l.next_action_date')->orWhere('l.next_action_date', '>', $today)))))
            ->orderByRaw("l.rating = 'hot' desc")->orderByDesc('l.fit_score')->get();
        $upcoming = $mine((clone $leads())->where('l.next_action_date', '>', $today)->where('l.next_action_date', '<=', $week))->orderBy('l.next_action_date')->get();

        $start = Carbon::parse($today, $tz)->startOfDay()->setTimezone(config('app.timezone'));
        $end = Carbon::parse($today, $tz)->endOfDay()->setTimezone(config('app.timezone'));
        $involved = fn ($q) => $q->where(fn ($w) => $w->where('m.organiser_id', $userId)->orWhereRaw('JSON_CONTAINS(COALESCE(m.attendee_ids, "[]"), ?)', [(string) $userId]));
        $meetingsToday = $involved(\AppModules\Crm\Services\Meetings::query()->where('m.status', 'planned')->whereBetween('m.starts_at', [$start, $end]))->orderBy('m.starts_at')->get();
        $resultsDue = $involved(\AppModules\Crm\Services\Meetings::query()->where('m.status', 'planned')->where('m.starts_at', '<', $start)
            ->where('m.starts_at', '>=', now()->subDays(30)))->orderByDesc('m.starts_at')->get();

        // account follow-ups: the latest activity of each of my accounts that set a next action which is now due
        $accountFollowUps = DB::table('crm_activities as a')
            ->join('client_details as cd', 'cd.user_id', '=', 'a.client_id')
            ->where('a.company_id', company()->id)->whereNull('a.deleted_at')->where('a.subject_type', 'account')
            ->where('a.created_by', $userId)->whereNotNull('a.next_action_date')
            ->whereBetween('a.next_action_date', [now($tz)->subDays(30)->toDateString(), $today])
            ->whereNotExists(fn ($q) => $q->from('crm_activities as b')->whereColumn('b.client_id', 'a.client_id')->whereNull('b.deleted_at')
                ->whereColumn('b.happened_at', '>', 'a.happened_at'))
            ->orderBy('a.next_action_date')->get(['a.id', 'a.client_id', 'a.next_action', 'a.next_action_date', 'cd.company_name', 'cd.client_code']);

        // account reviews due on my accounts
        $accountFollowUps = DB::table('client_details')->where('company_id', company()->id)->where('account_owner_id', $userId)->where('next_review_date', '<=', $today)
            ->whereNotIn('user_id', $accountFollowUps->pluck('client_id')->all() ?: [0])->orderBy('next_review_date')->get(['user_id as client_id', 'next_review_date as next_action_date', 'company_name', 'client_code'])
            ->each(fn ($r) => $r->next_action = __('Account review'))->concat($accountFollowUps)->values();

        $vendor = DB::getSchemaBuilder()->hasTable('crm_empanelments')
            ? DB::table('crm_empanelments as e')->join('client_details as cd', 'cd.user_id', '=', 'e.client_id')
                ->where('e.company_id', company()->id)->whereNull('e.deleted_at')->where('e.bd_owner_id', $userId)
                ->where(fn ($q) => $q->where(fn ($w) => $w->whereNotNull('e.next_action_date')->where('e.next_action_date', '<=', $today)
                        ->whereNotIn('e.status', ['vendor_id', 'rejected', 'expired']))
                    ->orWhere(fn ($w) => $w->whereNotNull('e.renewal_reminder')->where('e.renewal_reminder', '<=', $today)->whereIn('e.renewal_status', ['not_due', 'due'])))
                ->orderBy('e.next_action_date')->get(['e.*', 'cd.company_name', 'cd.client_code'])
            : collect();

        $touch = Engage::lastTouch(collect([$overdue, $dueToday, $waiting, $queue])->flatten(1)->pluck('id')->unique()->values()->all());

        // approvals waiting for me (Go/No-Go, quotes ...), with what they are about
        $approvals = \AppModules\Crm\Services\Approvals::waitingFor()->map(function ($a) {
            $handler = \AppModules\Crm\Services\Subjects::type($a->subject_type);
            $record = $handler ? $handler->find((int) $a->subject_id) : null;
            $a->label = $record ? $handler->label($record) : ucfirst($a->subject_type) . ' #' . $a->subject_id;
            $a->url = $record ? $handler->url($record) : null;

            return $a;
        })->filter(fn ($a) => $a->url)->values();

        // my tenders before submission, deadline within 5 days (or passed)
        $tenders = class_exists(\AppModules\CrmTenders\Services\Tenders::class)
            ? DB::table('crm_tenders')->where('company_id', company()->id)->whereNull('deleted_at')->where('bid_owner_id', $userId)
                ->whereIn('status', \AppModules\CrmTenders\Services\Tenders::PRE_SUBMISSION)->where('deadline_at', '<=', now()->addDays(5))
                ->orderBy('deadline_at')->get(['id', 'number', 'title', 'status', 'deadline_at', 'next_action'])
            : collect();

        // bid team tasks given to me, due within 3 days or overdue
        $tenderTasks = DB::getSchemaBuilder()->hasTable('crm_tender_tasks')
            ? DB::table('crm_tender_tasks as k')->join('crm_tenders as t', 't.id', '=', 'k.tender_id')->whereNull('t.deleted_at')
                ->where('t.company_id', company()->id)->where('k.assignee_id', $userId)->where('k.status', 'open')
                ->where(fn ($q) => $q->whereNull('k.due_date')->orWhere('k.due_date', '<=', now($tz)->addDays(3)->toDateString()))
                ->orderByRaw('k.due_date IS NULL')->orderBy('k.due_date')->get(['k.id', 'k.title', 'k.due_date', 't.id as tender_id', 't.number', 't.title as tender_title'])
            : collect();

        return compact('waiting', 'queue', 'overdue', 'dueToday', 'upcoming', 'meetingsToday', 'resultsDue', 'accountFollowUps', 'vendor', 'touch', 'today',
            'approvals', 'tenders', 'tenderTasks');
    }

    /** The counts the daily digest and the header use. */
    public static function counts(int $userId): array
    {
        $d = self::for($userId);

        return ['overdue' => $d['overdue']->count(), 'today' => $d['dueToday']->count(), 'meetings' => $d['meetingsToday']->count(),
            'waiting' => $d['waiting']->count() + $d['queue']->count(), 'results' => $d['resultsDue']->count(),
            'accounts' => $d['accountFollowUps']->count(), 'vendor' => $d['vendor']->count(),
            'approvals' => $d['approvals']->count(), 'tenders' => $d['tenders']->count() + $d['tenderTasks']->count()];
    }

    /** The next working day (Saturdays are worked; a Sunday moves to Monday), as Y-m-d, for "Snooze to tomorrow". */
    public static function nextWorkingDay(): string
    {
        $d = now(company()->timezone)->addDay();

        while ($d->isSunday()) {
            $d->addDay();
        }

        return $d->toDateString();
    }
}
