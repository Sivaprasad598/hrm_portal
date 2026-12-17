<?php

namespace AppModules\Crm\Http\Controllers;

use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sales -> Activities (SRS 4.8): everything logged on the CRM records, as a list or a month; by person, account and type. */
class ActivityLogController extends CrmBaseController
{
    public const COLOURS = ['call' => '#0ba5ec', 'meeting' => '#12b76a', 'email' => '#6172f3', 'whatsapp' => '#039855', 'site_visit' => '#f79009'];

    /** The most activities a month view draws; the list has them all. */
    private const MONTH_LIMIT = 1500;

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Activities';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canSeeAccounts() && CrmAccess::level('view_crm_leads') === 'none');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $tz = company()->timezone;
        $query = $this->filtered($request);

        if (Sheet::asked($request)) {
            return $this->listFile($this->dates($query, $request)->get(), $request->format);
        }

        $this->calendar = $request->view === 'calendar';

        if ($this->calendar) {
            $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->month) ? Carbon::createFromFormat('Y-m-d', $request->month . '-01', $tz)->startOfDay() : now($tz)->startOfMonth();
            $this->month = $month;
            $this->from = $month->copy()->startOfWeek(Carbon::MONDAY);
            $this->to = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
            $rows = $query->whereBetween('a.happened_at', [$this->from->copy()->utc(), $this->to->copy()->utc()])->reorder('a.happened_at')->limit(self::MONTH_LIMIT)->get();
            $this->days = $this->named($rows)->groupBy(fn ($a) => Carbon::parse($a->happened_at)->timezone($tz)->toDateString());
        } else {
            $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
            $this->rows = $this->dates($query, $request)->paginate($perPage)->withQueryString();
            $this->named($this->rows->getCollection());
        }

        $this->accounts = CrmAccess::canSeeAccounts() ? Accounts::visible(Accounts::query())->orderBy('cd.company_name')->get() : collect();
        // only people who logged something this person may see
        $people = $this->visible()->distinct()->pluck('a.created_by')->filter()->all();
        $this->people = DB::table('users')->whereIn('id', $people ?: [0])->orderBy('name')->get(['id', 'name']);

        return view('crm::activities.index', $this->data);
    }

    // ------------------------------------------------------------------

    /** What this person may see: their team's, those on accounts they may see, and those on leads they may see. */
    private function visible()
    {
        $team = CrmAccess::team();
        $q = DB::table('crm_activities as a')->where('a.company_id', company()->id)->whereNull('a.deleted_at');
        $accounts = CrmAccess::accounts('view');
        $leads = Schema::hasTable('crm_leads') ? CrmAccess::level('view_crm_leads') : 'none';

        return $q->where(function ($w) use ($team, $accounts, $leads) {
            $w->whereIn('a.created_by', $team);

            // the account's own history, as on its Activities tab
            if ($accounts === 'all') {
                $w->orWhereNotNull('a.client_id');
            } elseif ($accounts === 'owned') {
                $w->orWhereIn('a.client_id', DB::table('client_details')->whereIn('account_owner_id', $team)->select('user_id'));
            }

            if ($leads === 'all') {
                $w->orWhere('a.subject_type', 'lead');
            } elseif ($leads !== 'none') {
                $w->orWhere(fn ($x) => $x->where('a.subject_type', 'lead')->whereIn('a.subject_id', DB::table('crm_leads')
                    ->where(fn ($l) => $l->whereIn('owner_id', $team)->orWhereIn('sdr_id', $team)->orWhereIn('handoff_to_id', $team))->select('id')));
            }
        });
    }

    private function filtered(Request $request)
    {
        return $this->visible()->leftJoin('users as u', 'u.id', '=', 'a.created_by')->leftJoin('client_details as cd', 'cd.user_id', '=', 'a.client_id')
            ->when($request->person, fn ($q, $v) => $q->where('a.created_by', (int) $v))
            ->when($request->account, fn ($q, $v) => $q->where('a.client_id', (int) $v))
            ->when($request->type, fn ($q, $v) => $q->where('a.type', $v))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('a.summary', 'like', "%$s%")->orWhere('a.next_action', 'like', "%$s%")->orWhere('cd.company_name', 'like', "%$s%")))
            ->orderByDesc('a.happened_at')->orderByDesc('a.id')
            ->select('a.*', 'u.name as by_name', 'cd.company_name');
    }

    /** The From / To of the list, in company time. */
    private function dates($query, Request $request)
    {
        $tz = company()->timezone;
        $day = function ($v) use ($tz) {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) && strtotime($v) ? Carbon::parse($v, $tz) : null;
        };
        $from = $day($request->from);
        $to = $day($request->to);

        return $query->when($from, fn ($q) => $q->where('a.happened_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('a.happened_at', '<=', $to->copy()->endOfDay()->utc()));
    }

    /** The record each activity is on: its label, and its link for people who may open it. */
    private function named($rows)
    {
        $seen = [];

        foreach ($rows as $a) {
            $key = $a->subject_type . ':' . $a->subject_id;

            if (!isset($seen[$key])) {
                $handler = Subjects::type((string) $a->subject_type);
                $record = $handler?->find((int) $a->subject_id);
                $seen[$key] = [$record ? $handler->label($record) : ucfirst((string) $a->subject_type) . ' #' . $a->subject_id,
                    $record && $handler->canView($record) ? $handler->url($record) : null];
            }

            [$a->record_label, $a->record_url] = $seen[$key];
        }

        return $rows;
    }

    private function listFile($rows, string $format)
    {
        $tz = company()->timezone;

        return Sheet::download('activities', ['Date', 'Time', 'Type', 'Account', 'On', 'What was discussed', 'Outcome', 'Next action', 'Next date', 'Logged by'], $this->named($rows)->map(function ($a) use ($tz) {
            $at = Carbon::parse($a->happened_at)->timezone($tz);

            return [Sheet::date($at), $at->format('H:i'), Options::label('activity_type', $a->type) ?: $a->type, $a->company_name, $a->record_label, $a->summary,
                Options::label('activity_outcome', $a->outcome) ?: $a->outcome, $a->next_action, Sheet::date($a->next_action_date), $a->by_name];
        })->all(), $format);
    }
}
