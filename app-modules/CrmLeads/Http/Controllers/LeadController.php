<?php

namespace AppModules\CrmLeads\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Converter;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\FitScore;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmLeads\Services\Questionnaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> Leads: the work queue, the lead form (with the service questionnaire), the lead panel, moves, hand-off, convert. */
class LeadController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Leads';

        $this->middleware(function ($request, $next) {
            abort_403(!LeadAccess::canSeeLeads());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $today = now(company()->timezone)->toDateString();
        $base = LeadAccess::scope(Leads::query());
        $query = (clone $base)
            ->when($request->status === 'open' || !$request->filled('status'), fn ($q) => $q->whereIn('l.status', Leads::OPEN))
            ->when($request->filled('status') && !in_array($request->status, ['open', 'all'], true), fn ($q) => $q->where('l.status', $request->status))
            ->when($request->owner, fn ($q, $o) => $q->where('l.owner_id', $o))
            ->when($request->line, fn ($q, $l) => $q->where(fn ($w) => $w->where('l.service_line', $l)->orWhereRaw('FIND_IN_SET(?, l.service_lines)', [$l])))
            ->when($request->source, fn ($q, $s) => $q->where('l.source', $s))
            ->when($request->rating, fn ($q, $r) => $q->where('l.rating', $r))
            ->when($request->budget, fn ($q, $b) => $q->where('l.budget_status', $b))
            ->when($request->due === 'overdue', fn ($q) => $q->where('l.next_action_date', '<', $today))
            ->when($request->due === 'today', fn ($q) => $q->where('l.next_action_date', $today))
            ->when($request->due === 'week', fn ($q) => $q->whereBetween('l.next_action_date', [$today, now(company()->timezone)->addDays(7)->toDateString()]))
            ->when($request->queue === 'mine', fn ($q) => $q->where('l.handoff_to_id', user()->id)->where('l.handoff_status', 'pending'))
            ->when($request->queue === 'unassigned', fn ($q) => $q->where('l.status', 'qualified')->where('l.handoff_status', 'pending')->whereNull('l.handoff_to_id'))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('l.company_name', 'like', "%$s%")->orWhere('l.number', 'like', "%$s%")
                ->orWhere('l.last_name', 'like', "%$s%")->orWhere('l.first_name', 'like', "%$s%")->orWhere('l.email', 'like', "%$s%")))
            ->orderByRaw('l.next_action_date IS NULL')->orderBy('l.next_action_date')->orderByDesc('l.id');

        if (Sheet::asked($request)) {
            return $this->listFile($query->get(), $request->format);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->leads = $query->paginate($perPage)->withQueryString();
        $this->statusCounts = (clone $base)->groupBy('l.status')->selectRaw('l.status, count(*) as n')->pluck('n', 'status')->all();
        $this->myQueue = (clone $base)->where('l.handoff_to_id', user()->id)->where('l.handoff_status', 'pending')->count();
        $this->unassigned = LeadAccess::isManager() ? (clone $base)->where('l.status', 'qualified')->where('l.handoff_status', 'pending')->whereNull('l.handoff_to_id')->count() : 0;
        $this->overdue = (clone $base)->whereIn('l.status', Leads::OPEN)->where('l.next_action_date', '<', $today)->count();
        $this->owners = $this->staff();
        $this->canAdd = LeadAccess::canAdd();
        $this->canAssign = LeadAccess::isManager();

        return view('crmleads::leads.index', $this->data);
    }

    /**
     * The board (after the leads branch's LeadBoardController): a column per status, cards by next follow-up.
     * Dragging a card asks for the same move as the panel; a move that needs a reason / date opens its form.
     */
    public function board(Request $request)
    {
        $this->pageTitle = 'Leads board';
        $base = LeadAccess::scope(Leads::query())
            ->when($request->owner, fn ($q, $o) => $q->where('l.owner_id', $o))
            ->when($request->line, fn ($q, $l) => $q->where(fn ($w) => $w->where('l.service_line', $l)->orWhereRaw('FIND_IN_SET(?, l.service_lines)', [$l])))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('l.company_name', 'like', "%$s%")->orWhere('l.number', 'like', "%$s%")
                ->orWhere('l.last_name', 'like', "%$s%")));
        $per = 40;
        $columns = [];

        foreach (Leads::STATUSES as $status => [$label, $colour]) {
            $q = (clone $base)->where('l.status', $status);
            // closed columns: the latest only
            in_array($status, Leads::OPEN, true)
                ? $q->orderByRaw('l.next_action_date IS NULL')->orderBy('l.next_action_date')
                : $q->where('l.updated_at', '>=', now()->subDays(90))->orderByDesc('l.updated_at');
            $columns[$status] = ['label' => $label, 'colour' => $colour, 'count' => (clone $q)->count(), 'cards' => $q->limit($per)->get()];
        }

        $this->columns = $columns;

        $this->owners = $this->staff();
        $this->canAdd = LeadAccess::canAdd();
        $this->per = $per;

        return view('crmleads::leads.board', $this->data);
    }

    public function create(Request $request)
    {
        abort_403(!LeadAccess::canAdd());
        $this->lead = (object) ['id' => null, 'status' => 'new', 'owner_id' => user()->id, 'currency' => CrmSettings::get('default_currency', 'INR'),
            'service_line' => $request->line, 'service_lines' => null, 'source' => null, 'country_id' => DB::table('countries')->where('iso', 'IN')->value('id')];
        $this->answers = [];

        return $this->formPanel('Add lead');
    }

    public function edit(int $lead)
    {
        $row = $this->lead($lead, true);
        abort_if($row->status === 'converted', 403, 'A converted lead is read-only.');
        $this->lead = $row;
        $this->answers = Questionnaire::answers($lead);

        return $this->formPanel('Edit ' . $row->number);
    }

    /** Duplicate check while typing (company, email, phone, website). */
    public function check(Request $request)
    {
        $result = Duplicates::check($request->only(['email', 'email2', 'phone', 'mobile', 'company_name', 'website']), (int) $request->lead_id ?: null);

        return Reply::dataOnly(['status' => 'success', 'block' => $result['block'], 'warnings' => $result['warnings'],
            'account' => $result['account'] ? ['id' => $result['account']->user_id, 'name' => $result['account']->company_name, 'code' => $result['account']->client_code] : null]);
    }

    public function store(Request $request)
    {
        abort_403(!LeadAccess::canAdd());

        return $this->saveLead(null, $request);
    }

    public function update(Request $request, int $lead)
    {
        $row = $this->lead($lead, true);
        abort_if($row->status === 'converted', 403);

        return $this->saveLead($row, $request);
    }

    public function show(Request $request, int $lead)
    {
        $row = $this->lead($lead, false);
        $this->lead = $row;
        $this->tab = in_array($request->tab, ['overview', 'requirements', 'activities', 'meetings', 'files', 'history'], true) ? $request->tab : 'overview';
        $this->canEdit = LeadAccess::canEdit($row) && $row->status !== 'converted';
        $this->answers = Questionnaire::answers($lead);
        $this->lines = Questionnaire::linesOf($row);
        $this->activities = Activities::for('lead', $lead);
        $this->files = Files::for('lead', $lead);
        $this->meetings = \AppModules\Crm\Services\Meetings::for('lead', $lead);
        $this->staffList = $this->staff();
        $this->history = Audit::history('lead', $lead);
        $this->flags = Leads::flags($row);
        $this->breakdown = json_decode((string) $row->fit_breakdown, true) ?: [];
        $this->threshold = CrmSettings::int('fit_threshold', 60);
        $this->next = $this->canEdit ? Leads::STATUSES[$row->status][2] : [];

        if ($row->status === 'disqualified' && LeadAccess::isManager()) {
            $this->next = ['researching'];
        }

        $this->canAnswerHandoff = $row->handoff_status === 'pending' && ((int) $row->handoff_to_id === (int) user()->id
            || (!$row->handoff_to_id && LeadAccess::isManager()));
        $this->account = $row->client_id ? DB::table('client_details')->where('user_id', $row->client_id)->first(['company_name', 'client_code', 'user_id']) : null;
        $this->subjectType = 'lead';
        $this->subjectId = (int) $row->id;

        return $this->panel('crmleads::leads.panel', $row->number . ' · ' . $row->company_name);
    }

    /** The small form a move needs (reason, re-check date, hand-off person, override). */
    public function moveForm(int $lead, string $to)
    {
        $row = $this->lead($lead, true);
        abort_if(!isset(Leads::STATUSES[$to]), 404);
        $this->lead = $row;
        $this->to = $to;
        $this->problems = Leads::moveProblems($row, $to, ['override' => 'x', 'nurture_reason' => Options::of('nurture_reason')->first()->value ?? null,
            'recheck_date' => now()->addMonth()->toDateString(), 'disqualify_reason' => Options::of('disqualify_reason')->first()->value ?? null, 'return_reason' => 'x']);
        $this->belowThreshold = $to === 'qualified' && (int) $row->fit_score < CrmSettings::int('fit_threshold', 60);
        $this->threshold = CrmSettings::int('fit_threshold', 60);
        $this->owners = $this->staff();
        $this->suggested = $to === 'qualified' ? \AppModules\CrmLeads\Services\Assignment::salesOwner($row, false) : null;

        return $this->panel('crmleads::leads.move', __('Move :v1 to :v2', ['v1' => $row->number, 'v2' => __t(Leads::STATUSES[$to][0])]));
    }

    public function move(Request $request, int $lead)
    {
        $row = $this->lead($lead, true);
        $to = (string) $request->to;
        abort_if(!isset(Leads::STATUSES[$to]), 422);

        if ($problems = Leads::moveProblems($row, $to, $request->all())) {
            return $this->fieldErrors($problems);
        }

        return Reply::success(Leads::move($row, $to, $request->all()));
    }

    public function accept(int $lead)
    {
        $row = $this->lead($lead, false);
        abort_403(!($row->handoff_status === 'pending' && ((int) $row->handoff_to_id === (int) user()->id || (!$row->handoff_to_id && LeadAccess::isManager()))));
        Leads::accept($row);

        return Reply::success('Lead accepted: you are its owner now. Next: book the discovery.');
    }

    public function reject(Request $request, int $lead)
    {
        $row = $this->lead($lead, false);
        abort_403(!($row->handoff_status === 'pending' && ((int) $row->handoff_to_id === (int) user()->id || LeadAccess::isManager())));

        if (trim((string) $request->reason) === '') {
            return $this->fieldErrors(['reason' => 'Give the reason; it goes back to ' . (DB::table('users')->where('id', $row->sdr_id)->value('name') ?: 'the SDR') . '.']);
        }

        Leads::reject($row, trim((string) $request->reason));

        return Reply::success('Lead returned to research with your reason.');
    }

    public function convertForm(int $lead)
    {
        $row = $this->lead($lead, true);
        $this->lead = $row;
        $this->accounts = Converter::accountChoices($row);
        $this->suggestedCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', \AppModules\Crm\Services\Accounts::normalName($row->company_name) ?: $row->company_name), 0, 10));
        // what stops the conversion itself (status, hand-off), not the fields filled in on the screen
        [, $problems] = Converter::validate($row, ['account_mode' => $row->client_id ? 'existing' : 'new', 'client_id' => $row->client_id, 'client_code' => 'ZZ-TEST-CHECK']);
        unset($problems['client_code'], $problems['client_id']);
        $this->problems = $problems;
        $this->groups = \Illuminate\Support\Facades\Schema::hasTable('crm_account_groups') ? DB::table('crm_account_groups')->where('company_id', company()->id)->orderBy('name')->pluck('name', 'id') : collect();

        return $this->panel('crmleads::leads.convert', __('Convert :v1', ['v1' => $row->number]));
    }

    public function convert(Request $request, int $lead)
    {
        $row = $this->lead($lead, true);
        [$v, $errors] = Converter::validate($row, $request->all());

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        $clientId = Converter::convert($row, $v);

        $opp = \Illuminate\Support\Facades\Schema::hasTable('crm_opportunities')
            ? DB::table('crm_opportunities')->where('lead_id', $row->id)->whereNull('deleted_at')->first(['id', 'number']) : null;

        return Reply::successWithData('Converted: the account and contact are ready. ' . ($opp ? 'Opportunity ' . $opp->number . ' is in the pipeline (Discover).' : 'The opportunity is made when Opportunities is switched on.'),
            ['redirectUrl' => route('crm.accounts.show', $clientId), 'client_id' => $clientId]);
    }

    /** Bulk assign (Sales Manager / admin): new owner for the chosen open leads. */
    public function assign(Request $request)
    {
        abort_403(!LeadAccess::isManager());
        $owner = (int) $request->owner_id;
        $ids = array_map('intval', (array) $request->ids);

        if (!$owner || !DB::table('users')->where('id', $owner)->where('status', 'active')->exists()) {
            return Reply::error('Choose the new owner.');
        }

        if (!$ids) {
            return Reply::error('Tick the leads to assign.');
        }

        $n = 0;

        foreach (Leads::query()->whereIn('l.id', $ids)->whereIn('l.status', Leads::OPEN)->get() as $row) {
            DB::table('crm_leads')->where('id', $row->id)->update(['owner_id' => $owner, 'updated_by' => user()->id, 'updated_at' => now()]);
            Audit::changes('lead', (int) $row->id, $row, ['owner_id' => $owner], ['owner_id'], 'Bulk assign');
            $n++;
        }

        if ($n && $owner !== (int) user()->id) {
            Notices::send([$owner], 'lead_assigned', $n . ' lead(s) for you', 'Given to you by ' . user()->name . '.', route('crm.leads.index', ['status' => 'open']));
        }

        return Reply::success($n . ' lead(s) assigned to ' . DB::table('users')->where('id', $owner)->value('name') . '.');
    }

    /** Soft delete; only for leads that were never worked (New) or by a manager. */
    public function destroy(int $lead)
    {
        $row = $this->lead($lead, true);
        abort_403(!LeadAccess::isManager() && $row->status !== 'new');
        abort_if($row->status === 'converted', 403, 'A converted lead stays on record.');
        DB::table('crm_leads')->where('id', $row->id)->update(['deleted_at' => now(), 'updated_by' => user()->id]);
        Audit::event('lead', (int) $row->id, 'deleted', $row->number);

        return Reply::successWithData('Lead deleted.', ['redirectUrl' => route('crm.leads.index')]);
    }

    /** Every lead this person may see; the list itself gives what is filtered (?format=). */
    public function export(Request $request)
    {
        return $this->listFile(LeadAccess::scope(Leads::query())->orderByDesc('l.id')->get(), $request->format === 'csv' ? 'csv' : 'xlsx');
    }

    protected function listFile($rows, string $format)
    {
        return Sheet::download('leads', ['Lead ID', 'Status', 'Company', 'Contact', 'Title', 'Email', 'Phone', 'Service line', 'Source', 'Owner', 'Rating', 'Fit score',
            'Estimated value', 'Currency', 'Budget status', 'Procurement', 'Expected decision', 'Next action', 'Next date', 'Created', 'Email opt-out'], $rows->map(fn ($l) => [
                $l->number, Leads::STATUSES[$l->status][0] ?? $l->status, $l->company_name, Leads::name($l), $l->title, $l->email, $l->mobile ?: $l->phone,
                Leads::lines()[$l->service_line] ?? $l->service_line, Options::label('lead_source', $l->source), $l->owner_name, Options::label('lead_rating', $l->rating),
                (int) $l->fit_score, Sheet::num($l->estimated_value), $l->currency, Options::label('budget_status', $l->budget_status), Options::label('procurement_type', $l->procurement_type),
                $l->expected_decision_date, $l->next_action, $l->next_action_date, substr((string) $l->created_at, 0, 10), $l->email_opt_out ? 'Yes' : 'No'])->all(), $format);
    }

    // -----------------------------------------------------------------

    protected function saveLead(?object $lead, Request $request)
    {
        [$v, $errors] = Leads::validate($request->all(), $lead);

        // a sales person / SDR with "own" leads keeps them: only a manager gives a lead to someone else
        if (!LeadAccess::isManager() && $v['owner_id'] && (int) $v['owner_id'] !== (int) user()->id && (int) $v['owner_id'] !== (int) ($lead->owner_id ?? 0)) {
            $errors['owner_id'] = 'Only a Sales Manager or admin can give a lead to someone else.';
        }

        $dup = $errors ? ['block' => null, 'warnings' => [], 'account' => null] : Duplicates::check($v, $lead->id ?? null);

        if ($dup['block']) {
            $errors['email'] = $dup['block'];
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        // a lookalike company or phone: save only with a reason (flags the lead for review). On an edit only when
        // the company, website or phone changed - not every time a later lead turns out to look like this one.
        $duplicateNote = null;
        $changed = !$lead || collect(['company_name', 'website', 'phone', 'mobile', 'email', 'email2'])
            ->contains(fn ($k) => mb_strtolower(trim((string) $lead->{$k})) !== mb_strtolower(trim((string) $v[$k])));
        $isNewWarning = $dup['warnings'] && $changed && (!$lead || !$lead->duplicate_flag);

        if ($isNewWarning) {
            if (trim((string) $request->duplicate_reason) === '') {
                return response()->json(['status' => 'fail', 'message' => 'Possible duplicate. ' . implode(' ', $dup['warnings']) . ' Give a reason to save anyway.',
                    'duplicates' => $dup['warnings'], 'errors' => ['duplicate_reason' => ['Possible duplicate: give the reason to save anyway.']]], 422);
            }

            $duplicateNote = trim((string) $request->duplicate_reason) . ' (' . implode(' ', $dup['warnings']) . ')';
        }

        $accountId = (int) $request->client_id ?: ($dup['account']->user_id ?? null);
        $id = Leads::save($lead, $v, (array) $request->input('answers', []), $accountId, $duplicateNote);
        $saved = Leads::find($id);
        $url = route('crm.leads.show', $id);

        // the owner hears of a lead somebody else gave them (SRS 3.12), the account owner of a new enquiry on their account
        if ((int) $saved->owner_id !== (int) user()->id && (int) $saved->owner_id !== (int) ($lead->owner_id ?? 0)) {
            Notices::send([(int) $saved->owner_id], 'lead_assigned', 'Lead for you: ' . $saved->number, $saved->company_name . ' - from ' . user()->name . '.', $url);
        }

        $keeper = !$lead && $saved->client_id ? (int) DB::table('client_details')->where('user_id', $saved->client_id)->value('account_owner_id') : 0;

        if ($keeper && !in_array($keeper, [(int) user()->id, (int) $saved->owner_id], true)) {
            Notices::send([$keeper], 'lead_on_account', 'New lead on your account: ' . $saved->number, $saved->company_name . ' - owner ' . $saved->owner_name . '.', $url);
        }

        return Reply::successWithData(($lead ? 'Lead saved.' : 'Lead ' . $saved->number . ' added.')
            . ($dup['account'] && !$lead ? ' Linked to the existing account ' . $dup['account']->company_name . '.' : '')
            . ' Fit score ' . $saved->fit_score . '.', ['redirectUrl' => route('crm.leads.index'), 'lead_id' => $id]);
    }

    protected function formPanel(string $title)
    {
        $this->owners = $this->staff();
        $this->questions = Questionnaire::all();
        $this->countries = DB::table('countries')->orderBy('name')->get(['id', 'name', 'iso']);
        $this->accounts = DB::table('client_details')->where('company_id', company()->id)->orderBy('company_name')->get(['user_id', 'company_name', 'client_code']);
        $this->isManager = LeadAccess::isManager();

        return $this->panel('crmleads::leads.form', $title);
    }

    protected function lead(int $id, bool $forEdit): object
    {
        $row = Leads::find($id);
        abort_if(!$row, 404);
        abort_403(!($forEdit ? LeadAccess::canEdit($row) : LeadAccess::canView($row)));

        return $row;
    }
}
