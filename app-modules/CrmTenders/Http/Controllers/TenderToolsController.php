<?php

namespace AppModules\CrmTenders\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\CrmTenders\Services\BidWork;
use AppModules\CrmTenders\Services\Library;
use AppModules\CrmTenders\Services\TenderAccess;
use AppModules\CrmTenders\Services\Tenders;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Tenders, around the register: the board (by status, drag to move), the calendar (deadlines, pre-bids,
 * openings), the company document library, the EMD / guarantee tracker, and the portal watch list.
 */
class TenderToolsController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Tenders';

        $this->middleware(function ($request, $next) {
            abort_403(!TenderAccess::canSee());

            return $next($request);
        });
    }

    public function board(Request $request)
    {
        $this->pageTitle = 'Tenders board';
        $base = TenderAccess::scope(Tenders::query())
            ->when($request->owner, fn ($q, $o) => $q->where('t.bid_owner_id', $o))
            ->when($request->type, fn ($q, $t) => $q->where('t.type', $t));
        $columns = [];

        foreach (Tenders::STATUSES as $status => [$label, $colour]) {
            $q = (clone $base)->where('t.status', $status);
            in_array($status, Tenders::OPEN, true) ? $q->orderBy('t.deadline_at') : $q->where('t.updated_at', '>=', now()->subDays(90))->orderByDesc('t.updated_at');
            $columns[$status] = ['label' => $label, 'colour' => $colour, 'count' => (clone $q)->count(), 'cards' => $q->limit(40)->get()];
        }

        $this->columns = $columns;
        $this->owners = $this->staff();
        $this->allowed = collect(Tenders::STATUSES)->keys()->mapWithKeys(fn ($s) => [$s => Tenders::next((object) ['status' => $s, 'hold_from' => null])])->all();

        return view('crmtenders::tenders.board', $this->data);
    }

    public function calendar(Request $request)
    {
        $this->pageTitle = 'Tenders calendar';
        $tz = company()->timezone;

        try {
            $month = Carbon::createFromFormat('Y-m', (string) $request->month, $tz)->startOfMonth();
        } catch (\Throwable $e) {
            $month = now($tz)->startOfMonth();
        }

        $from = $month->copy()->startOfWeek(Carbon::MONDAY);
        $to = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $rows = TenderAccess::scope(Tenders::query())->where(fn ($q) => $q->whereBetween('t.deadline_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->orWhereBetween('t.prebid_at', [$from->copy()->utc(), $to->copy()->utc()])->orWhereBetween('t.tech_opening_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->orWhereBetween('t.fin_opening_at', [$from->copy()->utc(), $to->copy()->utc()]))->get();
        $events = [];

        foreach ($rows as $t) {
            foreach (['deadline_at' => ['Deadline', '#d92d20'], 'prebid_at' => ['Pre-bid', '#7a5af8'], 'tech_opening_at' => ['Technical opening', '#0ba5ec'],
                'fin_opening_at' => ['Financial opening', '#12b76a']] as $col => [$label, $colour]) {
                if ($t->$col && ($at = Carbon::parse($t->$col)->timezone($tz))->between($from, $to)) {
                    $events[$at->toDateString()][] = ['t' => $t, 'label' => $label, 'colour' => $colour, 'time' => $at->format('H:i')];
                }
            }
        }

        $this->month = $month;
        $this->from = $from;
        $this->to = $to;
        $this->events = $events;

        return view('crmtenders::tenders.calendar', $this->data);
    }

    // ----- company document library

    public function library(Request $request)
    {
        $this->pageTitle = 'Tender document library';
        $this->docs = Library::query()->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('d.name', 'like', "%$s%")->orWhere('d.doc_number', 'like', "%$s%")))
            ->when($request->state === 'expiring', fn ($q) => $q->whereNotNull('d.expires_on')->whereBetween('d.expires_on', [now()->toDateString(), now()->addDays(30)->toDateString()]))
            ->when($request->state === 'expired', fn ($q) => $q->whereNotNull('d.expires_on')->where('d.expires_on', '<', now()->toDateString()))
            ->orderByRaw('d.expires_on IS NULL')->orderBy('d.expires_on')->orderBy('d.name')->get();
        $all = Library::query()->get();
        $this->counts = ['all' => $all->count(), 'expiring' => $all->filter(fn ($d) => Library::state($d) === 'expiring')->count(),
            'expired' => $all->filter(fn ($d) => Library::state($d) === 'expired')->count()];
        $this->canEdit = TenderAccess::canAdd();

        return view('crmtenders::library.index', $this->data);
    }

    public function libraryForm(?int $doc = null)
    {
        abort_403(!TenderAccess::canAdd());
        $this->doc = $doc ? Library::query()->where('d.id', $doc)->first() : (object) ['id' => null, 'name' => '', 'category' => null, 'doc_number' => null, 'issued_on' => null,
            'expires_on' => null, 'notes' => null, 'is_active' => 1, 'file_name' => null];
        abort_if(!$this->doc, 404);

        return $this->panel('crmtenders::library.form', $doc ? 'Edit document' : 'Add document');
    }

    public function librarySave(Request $request, ?int $doc = null)
    {
        abort_403(!TenderAccess::canAdd());
        $current = $doc ? Library::query()->where('d.id', $doc)->first() : null;
        abort_if($doc && !$current, 404);
        $errors = Library::save($request->all(), $request->file('file'), $current);

        return $errors ? $this->fieldErrors($errors) : Reply::success('Document saved.');
    }

    public function libraryDownload(int $doc)
    {
        $row = Library::query()->where('d.id', $doc)->first();
        abort_if(!$row || !$row->file_path || !is_file(storage_path('app/' . $row->file_path)), 404);

        return response()->download(storage_path('app/' . $row->file_path), $row->file_name ?: basename($row->file_path));
    }

    public function libraryDelete(int $doc)
    {
        abort_403(!TenderAccess::isManager());
        $row = Library::query()->where('d.id', $doc)->first();
        abort_if(!$row, 404);
        DB::table('crm_company_documents')->where('id', $doc)->update(['is_active' => 0, 'updated_at' => now()]);

        return Reply::success($row->name . ' taken out of use (tenders that have it keep it).');
    }

    // ----- EMD / guarantees across tenders

    public function securities(Request $request)
    {
        $this->pageTitle = 'EMD & guarantees';
        $visible = TenderAccess::scope(Tenders::query())->pluck('t.id')->all();
        $this->rows = DB::table('crm_tender_securities as s')->join('crm_tenders as t', 't.id', '=', 's.tender_id')
            ->whereIn('s.tender_id', $visible ?: [0])->whereNull('t.deleted_at')
            ->when($request->show !== 'all', fn ($q) => $q->whereIn('s.status', ['held', 'refund_requested']))
            ->when($request->show === 'due', fn ($q) => $q->whereNotNull('s.refund_due')->where('s.refund_due', '<=', now()->toDateString()))
            ->when($request->show === 'expiring', fn ($q) => $q->whereNotNull('s.valid_until')->where('s.valid_until', '<=', now()->addDays(30)->toDateString()))
            ->orderByRaw('s.refund_due IS NULL')->orderBy('s.refund_due')
            ->get(['s.*', 't.number', 't.title', 't.status as tender_status', 't.currency']);
        $held = DB::table('crm_tender_securities')->whereIn('tender_id', $visible ?: [0])->whereIn('status', ['held', 'refund_requested']);
        $this->totals = ['held' => (clone $held)->sum('amount'), 'count' => (clone $held)->count(),
            'due' => (clone $held)->whereNotNull('refund_due')->where('refund_due', '<=', now()->toDateString())->sum('amount'),
            'due_count' => (clone $held)->whereNotNull('refund_due')->where('refund_due', '<=', now()->toDateString())->count()];

        return view('crmtenders::tenders.securities', $this->data);
    }

    // ----- portal watch list

    public function portals()
    {
        $this->pageTitle = 'Tender portals';
        $this->portals = DB::table('crm_tender_portals as p')->leftJoin('users as u', 'u.id', '=', 'p.last_checked_by')
            ->where('p.company_id', company()->id)->orderBy('p.name')->get(['p.*', 'u.name as checked_by']);
        $this->canEdit = TenderAccess::canAdd();

        return view('crmtenders::tenders.portals', $this->data);
    }

    public function portalSave(Request $request, ?int $portal = null)
    {
        abort_403(!TenderAccess::canAdd());
        $name = mb_substr(trim((string) $request->name), 0, 150);
        $url = trim((string) $request->url);

        if ($name === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->fieldErrors(array_filter(['name' => $name === '' ? 'Name the portal.' : null, 'url' => !filter_var($url, FILTER_VALIDATE_URL) ? 'Paste the full link (https://...).' : null]));
        }

        $v = ['name' => $name, 'url' => mb_substr($url, 0, 500), 'notes' => mb_substr(trim((string) $request->notes), 0, 255) ?: null, 'updated_at' => now()];
        $portal ? DB::table('crm_tender_portals')->where('company_id', company()->id)->where('id', $portal)->update($v)
            : DB::table('crm_tender_portals')->insert($v + ['company_id' => company()->id, 'created_at' => now()]);

        return Reply::success('Portal saved.');
    }

    public function portalChecked(int $portal)
    {
        DB::table('crm_tender_portals')->where('company_id', company()->id)->where('id', $portal)->update(['last_checked_at' => now(), 'last_checked_by' => user()->id]);

        return Reply::success('Marked as checked today.');
    }

    public function portalDelete(int $portal)
    {
        abort_403(!TenderAccess::isManager());
        DB::table('crm_tender_portals')->where('company_id', company()->id)->where('id', $portal)->delete();

        return Reply::success('Portal removed.');
    }
}
