<?php

namespace AppModules\CrmTenders\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Approvals;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Meetings;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\Options;
use AppModules\CrmTenders\Services\TenderAccess;
use AppModules\CrmTenders\Services\Tenders;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Tenders: the tender register (SRS 3.11 Tender pipeline: filters, deadline colour bands, approval status),
 * the tender form (Register tender, Save & Request Approval), the tender panel, status moves, the Go/No-Go decision.
 */
class TenderController extends CrmBaseController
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

    public function index(Request $request)
    {
        $base = TenderAccess::scope(Tenders::query());
        $now = now();
        $query = (clone $base)
            ->when($request->status === 'open' || !$request->filled('status'), fn ($q) => $q->whereIn('t.status', Tenders::OPEN))
            ->when($request->filled('status') && !in_array($request->status, ['open', 'all'], true), fn ($q) => $q->where('t.status', $request->status))
            ->when($request->type, fn ($q, $t) => $q->where('t.type', $t))
            ->when($request->owner, fn ($q, $o) => $q->where('t.bid_owner_id', $o))
            ->when($request->line, fn ($q, $l) => $q->where('t.service_line', $l))
            ->when($request->month, function ($q, $m) {
                try {
                    $d = Carbon::createFromFormat('Y-m', $m, company()->timezone)->startOfMonth();
                    $q->whereBetween('t.deadline_at', [$d->copy()->utc(), $d->copy()->endOfMonth()->utc()]);
                } catch (\Throwable $e) {
                }
            })
            ->when($request->band, function ($q, $b) use ($now) {
                $q->whereIn('t.status', Tenders::PRE_SUBMISSION);
                match ($b) {
                    'overdue' => $q->where('t.deadline_at', '<', $now),
                    'le3' => $q->whereBetween('t.deadline_at', [$now, $now->copy()->addDays(4)]),
                    'd4_5' => $q->whereBetween('t.deadline_at', [$now->copy()->addDays(4), $now->copy()->addDays(6)]),
                    'gt5' => $q->where('t.deadline_at', '>=', $now->copy()->addDays(6)),
                    default => null,
                };
            })
            ->when($request->approval === 'pending', fn ($q) => $q->where('t.status', 'go_no_go'))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('t.title', 'like', "%$s%")->orWhere('t.number', 'like', "%$s%")
                ->orWhere('t.reference_no', 'like', "%$s%")->orWhere('t.authority', 'like', "%$s%")->orWhere('cd.company_name', 'like', "%$s%")))
            ->orderByRaw("t.status IN ('identified','go_no_go','documents') DESC")->orderBy('t.deadline_at');

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->tenders = $query->paginate($perPage)->withQueryString();
        $this->counts = (clone $base)->groupBy('t.status')->selectRaw('t.status, count(*) as n')->pluck('n', 'status')->all();
        $this->summary = Tenders::summary($base);
        $this->approvals = DB::table('crm_approvals')->where('company_id', company()->id)->where('kind', 'tender_go')->where('subject_type', 'tender')
            ->whereIn('subject_id', $this->tenders->getCollection()->pluck('id')->all() ?: [0])->orderBy('id')->get()->groupBy('subject_id')
            ->map(fn ($rows) => Tenders::approvalState((int) $rows->first()->subject_id))->all();
        $this->owners = $this->staff();
        $this->canAdd = TenderAccess::canAdd();
        $this->months = collect(range(-2, 4))->map(fn ($i) => now(company()->timezone)->addMonths($i)->format('Y-m'))->all();

        return view('crmtenders::tenders.index', $this->data);
    }

    public function create(Request $request)
    {
        abort_403(!TenderAccess::canAdd());
        $tender = ['id' => null, 'status' => 'identified', 'type' => 'government', 'bid_owner_id' => user()->id, 'currency' => 'INR', 'checklist' => '',
            'deadline_at' => null, 'client_id' => null, 'lead_id' => null, 'title' => '', 'service_line' => null, 'emd_exempt' => 0];

        // from a lead whose procurement type is Tender (SRS 3.12): its details carried over
        if ($request->lead && ($lead = DB::table('crm_leads')->where('company_id', company()->id)->where('id', (int) $request->lead)->whereNull('deleted_at')->first())) {
            $tender = array_merge($tender, ['lead_id' => $lead->id, 'title' => $lead->company_name . ' - ' . (Options::label('service_line', $lead->service_line) ?: 'tender'),
                'client_id' => $lead->client_id, 'authority' => $lead->client_id ? null : $lead->company_name, 'service_line' => $lead->service_line,
                'estimated_value' => $lead->estimated_value, 'currency' => $lead->currency ?: 'INR', 'bid_owner_id' => $lead->owner_id ?: user()->id,
                'description' => $lead->trigger]);
        }

        if ($request->client) {
            $tender['client_id'] = (int) $request->client;
        }

        // "New tender seen" on a watched portal
        if ($request->portal && filter_var($request->portal, FILTER_VALIDATE_URL)) {
            $tender['portal_url'] = mb_substr($request->portal, 0, 500);
        }

        $this->tender = (object) $tender;

        return $this->form('Register tender');
    }

    public function edit(int $tender)
    {
        $this->tender = $this->record($tender, true);

        return $this->form('Edit ' . $this->tender->number);
    }

    public function store(Request $request)
    {
        abort_403(!TenderAccess::canAdd());

        return $this->save(null, $request);
    }

    public function update(Request $request, int $tender)
    {
        return $this->save($this->record($tender, true), $request);
    }

    public function show(Request $request, int $tender)
    {
        $t = $this->record($tender, false);
        $this->tender = $t;
        $this->tab = in_array($request->tab, ['overview', 'scorecard', 'documents', 'team', 'emd', 'amendments', 'result', 'activities', 'meetings', 'progress', 'history'], true)
            ? $request->tab : 'overview';
        $this->scorecard = \AppModules\CrmTenders\Services\Scorecard::of($t);
        $this->libraryDocs = \AppModules\CrmTenders\Services\Library::forTender($tender);
        $this->library = \AppModules\CrmTenders\Services\Library::query()->where('d.is_active', 1)->orderBy('d.name')->get();
        $this->securities = DB::table('crm_tender_securities')->where('tender_id', $tender)->orderBy('id')->get();
        $this->corrigenda = DB::table('crm_tender_corrigenda as c')->leftJoin('users as u', 'u.id', '=', 'c.created_by')->where('c.tender_id', $tender)
            ->orderByDesc('c.issued_on')->orderByDesc('c.id')->get(['c.*', 'u.name as by_name']);
        $this->queries = DB::table('crm_tender_queries')->where('tender_id', $tender)->orderBy('asked_on')->orderBy('id')->get();
        $this->tasks = DB::table('crm_tender_tasks as k')->leftJoin('users as u', 'u.id', '=', 'k.assignee_id')->where('k.tender_id', $tender)
            ->orderByRaw("k.status = 'done'")->orderBy('k.due_date')->get(['k.*', 'u.name as assignee_name']);
        $this->bidders = DB::table('crm_tender_bidders')->where('tender_id', $tender)->orderByRaw('`rank` IS NULL')->orderBy('rank')->orderBy('bidder')->get();
        $this->l1 = \AppModules\CrmTenders\Services\BidWork::l1($tender);
        $this->missing = Tenders::missingDocuments($t);
        $this->canEdit = TenderAccess::canEdit($t);
        $this->next = $this->canEdit ? Tenders::next($t) : [];
        $this->approvalRows = Approvals::latest('tender_go', 'tender', $tender);
        $this->approval = Tenders::approvalState($tender);
        $this->myApproval = $this->approvalRows->first(fn ($r) => Approvals::canDecide($r));
        $this->files = Files::for('tender', $tender);
        $this->activities = Activities::for('tender', $tender);
        $this->meetings = Meetings::for('tender', $tender);
        $this->progress = Tenders::progress($tender);
        $this->history = Audit::history('tender', $tender);
        $this->lead = $t->lead_id ? DB::table('crm_leads')->where('id', $t->lead_id)->first(['id', 'number', 'company_name', 'status']) : null;
        $this->staffList = $this->staff();
        $this->subjectType = 'tender';
        $this->subjectId = $tender;

        return $this->panel('crmtenders::tenders.panel', $t->number . ' · ' . $t->title);
    }

    public function moveForm(int $tender, string $to)
    {
        $t = $this->record($tender, true);
        abort_if(!in_array($to, Tenders::next($t), true), 404);
        $this->tender = $t;
        $this->to = $to;

        return $this->panel('crmtenders::tenders.move', Tenders::STATUSES[$to][0] . ' · ' . $t->number);
    }

    public function move(Request $request, int $tender)
    {
        $t = $this->record($tender, true);
        $to = (string) $request->to;

        if ($errors = Tenders::moveProblems($t, $to, $request->all())) {
            return $this->fieldErrors($errors);
        }

        return Reply::success(Tenders::move($t, $to, $request->all()));
    }

    /** The Go/No-Go decision, by the approver themselves (management / CEO). */
    public function decide(Request $request, int $tender)
    {
        $t = $this->record($tender, false);
        $row = Approvals::latest('tender_go', 'tender', $tender)->first(fn ($r) => Approvals::canDecide($r));
        abort_403(!$row);
        $approve = $request->decision === 'approve';

        if (!$approve && trim((string) $request->comment) === '') {
            return $this->fieldErrors(['comment' => 'Give the reason for a No-Go.']);
        }

        $state = Approvals::decide((int) $row->id, $approve, trim((string) $request->comment) ?: null);
        DB::table('crm_tender_progress')->insert(['tender_id' => $tender, 'from_status' => $t->status, 'to_status' => $t->status,
            'note' => ($approve ? 'Go approved' : 'No-Go') . ($request->comment ? ': ' . mb_substr((string) $request->comment, 0, 450) : ''), 'created_by' => user()->id, 'created_at' => now()]);

        $tell = array_unique(array_filter([(int) $t->bid_owner_id, (int) $t->created_by]));
        Notices::send($tell, 'tender_go_decided', ($state === 'approved' ? 'Go: ' : ($state === 'rejected' ? 'No-Go: ' : 'Go/No-Go: next level · ')) . $t->number,
            $t->title . ($request->comment ? ' - ' . $request->comment : ''), route('crm.tenders.show', $tender));

        return Reply::success($state === 'approved' ? 'Approved: the bid can go ahead to Documents in Preparation.'
            : ($state === 'rejected' ? 'No-Go recorded; the bid owner is told.' : 'Approved at your level; the next approver is asked.'));
    }

    public function destroy(int $tender)
    {
        $t = $this->record($tender, true);
        abort_403(!TenderAccess::isManager());
        DB::table('crm_tenders')->where('id', $tender)->update(['deleted_at' => now(), 'updated_by' => user()->id]);
        Audit::event('tender', $tender, 'removed', $t->number);

        return Reply::success($t->number . ' removed.');
    }

    public function export()
    {
        $rows = TenderAccess::scope(Tenders::query())->orderByDesc('t.id')->get();
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Tenders');
        $head = ['Tender ID', 'Status', 'Title', 'Type', 'Account', 'Authority', 'Reference no.', 'Service line', 'Deadline', 'Submitted', 'Estimated value', 'Currency',
            'Tender fee', 'EMD', 'EMD exempt', 'Bid owner', 'Go/No-Go', 'Award ref.', 'Award value', 'Loss reason', 'Competitor', 'Next action', 'Next date'];
        $sheet->fromArray($head, null, 'A1');
        $sheet->getStyle('A1:W1')->getFont()->setBold(true);
        $r = 2;
        $tz = company()->timezone;

        foreach ($rows as $t) {
            $sheet->fromArray([$t->number, Tenders::STATUSES[$t->status][0] ?? $t->status, $t->title, Tenders::TYPES[$t->type] ?? $t->type, $t->client_name, $t->authority,
                $t->reference_no, Options::label('service_line', $t->service_line), Carbon::parse($t->deadline_at)->timezone($tz)->format('d-m-Y H:i'),
                $t->submitted_at ? Carbon::parse($t->submitted_at)->timezone($tz)->format('d-m-Y H:i') : null, $t->estimated_value, $t->currency, $t->tender_fee,
                $t->emd_amount, $t->emd_exempt ? 'Yes' : 'No', $t->owner_name, ucfirst(Tenders::approvalState((int) $t->id)), $t->award_reference, $t->award_value,
                Options::label('tender_loss_reason', $t->loss_reason) ?: Options::label('tender_cancel_reason', $t->loss_reason), $t->competitor, $t->next_action, $t->next_action_date], null, 'A' . $r++);
        }

        foreach (range('A', 'W') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'tenders-' . now()->format('Y-m-d') . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    // -----------------------------------------------------------------

    protected function form(string $title)
    {
        $this->owners = $this->staff();
        $this->accounts = \AppModules\Crm\Services\Accounts::visible(\AppModules\Crm\Services\Accounts::query())->orderBy('cd.company_name')
            ->get(['cd.user_id', 'cd.company_name', 'cd.client_code']);

        return $this->panel('crmtenders::tenders.form', $title);
    }

    protected function save(?object $current, Request $request)
    {
        [$v, $errors] = Tenders::validate($request->all(), $current);

        if (!$errors && !$request->boolean('confirm_duplicate') && ($dup = Tenders::duplicate($v, $current->id ?? null))) {
            $errors['title'] = "Looks like {$dup->number} ({$dup->title}) - same reference number, or same title and authority. Tick \"It is a different tender\" to save anyway.";
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        $id = Tenders::save($current, $v);
        $message = $current ? 'Tender saved.' : 'Tender ' . DB::table('crm_tenders')->where('id', $id)->value('number') . ' registered.';

        // Save & Request Management Approval (SRS 3.11): straight to Go/No-Go Review
        if (!$current && $request->boolean('request_approval')) {
            $t = Tenders::find($id);

            if (!Tenders::moveProblems($t, 'go_no_go', [])) {
                $message .= ' ' . Tenders::move($t, 'go_no_go', []);
            }
        }

        return Reply::successWithData($message, ['panel' => route('crm.tenders.show', $id)]);
    }

    protected function record(int $id, bool $edit): object
    {
        $t = Tenders::find($id);
        abort_if(!$t, 404);
        abort_403(!($edit ? TenderAccess::canEdit($t) : TenderAccess::canView($t)));

        return $t;
    }
}
