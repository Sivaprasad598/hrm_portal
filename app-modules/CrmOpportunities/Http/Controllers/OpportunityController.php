<?php

namespace AppModules\CrmOpportunities\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Meetings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Questionnaire;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\CrmOpportunities\Services\Quotes;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Pipeline: the Kanban by stage (value and weighted value per column), the opportunity list, the form,
 * the opportunity panel (overview, requirements, documents, technical review, quotes, activities, meetings,
 * stage-gate checklist, progress, history), stage moves with their gates, the technical review.
 */
class OpportunityController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Pipeline';

        $this->middleware(function ($request, $next) {
            abort_403(!OppAccess::canSee());

            return $next($request);
        });
    }

    /** Filters shared by the board and the list: owner, service line, close month, type, search. */
    protected function filtered(Request $request)
    {
        return OppAccess::scope(Opportunities::query())
            ->when($request->owner, fn ($q, $o) => $q->where(fn ($w) => $w->where('o.owner_id', $o)->orWhere('o.followup_owner_id', $o)))
            ->when($request->line, fn ($q, $l) => $q->where('o.service_line', $l))
            ->when($request->type, fn ($q, $t) => $q->where('o.opp_type', $t))
            ->when($request->month, function ($q, $m) {
                try {
                    $d = Carbon::createFromFormat('Y-m', $m)->startOfMonth();
                    $q->whereBetween('o.expected_close_date', [$d->toDateString(), $d->copy()->endOfMonth()->toDateString()]);
                } catch (\Throwable $e) {
                }
            })
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('o.name', 'like', "%$s%")->orWhere('o.number', 'like', "%$s%")
                ->orWhere('cd.company_name', 'like', "%$s%")));
    }

    public function board(Request $request)
    {
        $rows = $this->filtered($request)
            ->where(fn ($q) => $q->whereIn('o.stage', Opportunities::OPEN)->orWhere('o.closed_at', '>=', now()->subDays(90)))
            ->orderBy('o.expected_close_date')->get();
        $today = now(company()->timezone)->toDateString();
        $stale = max(1, \AppModules\Crm\Support\CrmSettings::int('opportunity.stale_days', 14));
        $touched = DB::table('crm_activities')->where('subject_type', 'opportunity')->whereIn('subject_id', $rows->pluck('id')->all() ?: [0])
            ->groupBy('subject_id')->selectRaw('subject_id, max(created_at) as at')->pluck('at', 'subject_id')->all();

        $columns = [];

        foreach (Opportunities::STAGES as $stage => [$label, $colour]) {
            $cards = $rows->where('stage', $stage)->values();
            $columns[$stage] = ['label' => $label, 'colour' => $colour, 'cards' => $cards, 'count' => $cards->count(),
                'value' => $cards->sum(fn ($o) => Opportunities::inr($o)),
                'weighted' => $cards->sum(fn ($o) => Opportunities::inr($o) * (int) $o->probability / 100)];
        }

        $this->columns = $columns;

        $this->flags = $rows->mapWithKeys(function ($o) use ($today, $stale, $touched) {
            $last = max((string) ($touched[$o->id] ?? ''), (string) $o->updated_at);
            $f = [];

            if (in_array($o->stage, Opportunities::OPEN, true)) {
                if ($o->next_step_date && $o->next_step_date < $today) {
                    $f[] = 'overdue';
                }

                if ($last && Carbon::parse($last)->lt(now()->subDays($stale))) {
                    $f[] = 'stale';
                }
            }

            return [$o->id => $f];
        })->all();
        $this->allowed = ['discover' => ['solve', 'closed_lost'], 'solve' => ['propose', 'discover', 'closed_lost'],
            'propose' => ['negotiate', 'closed_won', 'solve', 'closed_lost'], 'negotiate' => ['closed_won', 'propose', 'closed_lost']];
        $this->owners = $this->staff();
        $this->months = $this->months();
        $this->canAdd = OppAccess::canAdd();
        $this->pending = $this->pendingSources();

        return view('crmopportunities::opportunities.board', $this->data);
    }

    public function index(Request $request)
    {
        $base = $this->filtered($request);
        $stage = $request->stage ?: 'open';
        $query = (clone $base)
            ->when($stage === 'open', fn ($q) => $q->whereIn('o.stage', Opportunities::OPEN))
            ->when(isset(Opportunities::STAGES[$stage]), fn ($q) => $q->where('o.stage', $stage))
            ->when($request->due === 'overdue', fn ($q) => $q->whereIn('o.stage', Opportunities::OPEN)->where('o.next_step_date', '<', now(company()->timezone)->toDateString()))
            ->orderByRaw("FIELD(o.stage, 'negotiate', 'propose', 'solve', 'discover', 'closed_won', 'closed_lost')")->orderBy('o.expected_close_date');
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->opportunities = $query->paginate($perPage)->withQueryString();
        $this->counts = (clone $base)->groupBy('o.stage')->selectRaw('o.stage, count(*) as n')->pluck('n', 'stage')->all();
        $open = (clone $base)->whereIn('o.stage', Opportunities::OPEN)->get(['o.estimated_value', 'o.currency', 'o.exchange_rate', 'o.probability', 'o.next_step_date']);
        $won = (clone $base)->where('o.stage', 'closed_won')->where('o.closed_at', '>=', now()->startOfYear())->get(['o.estimated_value', 'o.currency', 'o.exchange_rate']);
        $closed = (clone $base)->whereIn('o.stage', ['closed_won', 'closed_lost'])->where('o.closed_at', '>=', now()->subDays(365))->groupBy('o.stage')
            ->selectRaw('o.stage, count(*) as n')->pluck('n', 'stage')->all();
        $this->summary = [
            'open' => $open->count(), 'value' => $open->sum(fn ($o) => Opportunities::inr($o)),
            'weighted' => $open->sum(fn ($o) => Opportunities::inr($o) * (int) $o->probability / 100),
            'overdue' => $open->filter(fn ($o) => $o->next_step_date && $o->next_step_date < now(company()->timezone)->toDateString())->count(),
            'won' => $won->sum(fn ($o) => Opportunities::inr($o)), 'won_count' => $won->count(),
            'win_rate' => ($closed['closed_won'] ?? 0) + ($closed['closed_lost'] ?? 0) ? round(($closed['closed_won'] ?? 0) * 100 / (($closed['closed_won'] ?? 0) + ($closed['closed_lost'] ?? 0))) : null,
        ];
        $this->owners = $this->staff();
        $this->months = $this->months();
        $this->canAdd = OppAccess::canAdd();
        $this->pending = $this->pendingSources();

        return view('crmopportunities::opportunities.index', $this->data);
    }

    public function create(Request $request)
    {
        abort_403(!OppAccess::canAdd());
        $tz = company()->timezone;
        $o = ['id' => null, 'stage' => 'discover', 'opp_type' => 'new_business', 'owner_id' => user()->id, 'followup_owner_id' => user()->id, 'currency' => 'INR',
            'probability' => Opportunities::probability('discover'), 'client_id' => null, 'expected_close_date' => now($tz)->addDays(60)->toDateString(),
            'next_step' => 'Discovery: confirm scope, timeline and buying process', 'next_step_date' => now($tz)->addDays(3)->toDateString()];

        if ($request->client) {
            $o['client_id'] = (int) $request->client;
        }

        if ($request->parent && ($p = Opportunities::find((int) $request->parent))) {
            $o = array_merge($o, ['parent_id' => $p->id, 'client_id' => $p->client_id, 'opp_type' => 'expansion', 'service_line' => $p->service_line,
                'contact_id' => $p->contact_id, 'decision_maker_id' => $p->decision_maker_id]);
        }

        $this->opportunity = (object) $o;

        return $this->form('New opportunity');
    }

    public function edit(int $opportunity)
    {
        $this->opportunity = $this->record($opportunity, true);

        return $this->form('Edit ' . $this->opportunity->number);
    }

    public function store(Request $request)
    {
        abort_403(!OppAccess::canAdd());

        return $this->save(null, $request);
    }

    public function update(Request $request, int $opportunity)
    {
        return $this->save($this->record($opportunity, true), $request);
    }

    public function show(Request $request, int $opportunity)
    {
        $o = $this->record($opportunity, false);
        $this->opportunity = $o;
        $this->tab = in_array($request->tab, ['overview', 'requirements', 'documents', 'review', 'quotes', 'activities', 'meetings', 'gates', 'progress', 'history'], true)
            ? $request->tab : 'overview';
        $this->canEdit = OppAccess::canEdit($o);
        $this->canReview = OppAccess::canReview($o);
        $this->next = $this->canEdit ? Opportunities::next($o) : [];
        $this->review = Opportunities::review($opportunity);
        $this->quotes = Quotes::forOpportunity($opportunity);
        $this->answers = Opportunities::answers($opportunity);
        $this->lines = Opportunities::lines($o);
        $this->files = Files::for('opportunity', $opportunity);
        $this->activities = Activities::for('opportunity', $opportunity);
        $this->meetings = Meetings::for('opportunity', $opportunity);
        $this->progress = Opportunities::progress($opportunity);
        $this->history = Audit::history('opportunity', $opportunity);
        $this->contacts = $o->client_id ? DB::table('client_contacts')->where('user_id', $o->client_id)->pluck('contact_name', 'id')->all() : [];
        $this->people = DB::table('users')->whereIn('id', array_filter([$o->followup_owner_id, $o->reviewer_id, $o->handoff_owner_id, $o->created_by]))->pluck('name', 'id')->all();
        $this->lead = $o->lead_id ? DB::table('crm_leads')->where('id', $o->lead_id)->first(['id', 'number', 'company_name']) : null;
        $this->tender = $o->tender_id ? DB::table('crm_tenders')->where('id', $o->tender_id)->first(['id', 'number', 'title']) : null;
        $this->parent = $o->parent_id ? DB::table('crm_opportunities')->where('id', $o->parent_id)->first(['id', 'number', 'name']) : null;
        $this->children = DB::table('crm_opportunities')->where('parent_id', $opportunity)->whereNull('deleted_at')->get(['id', 'number', 'name', 'stage']);
        $this->gaps = Opportunities::gaps($o);
        $this->gates = $this->gateChecklist($o);
        $this->staffList = $this->staff();
        $this->subjectType = 'opportunity';
        $this->subjectId = $opportunity;

        return $this->panel('crmopportunities::opportunities.panel', $o->number . ' · ' . $o->name);
    }

    public function moveForm(int $opportunity, string $to)
    {
        $o = $this->record($opportunity, true);
        abort_if(!in_array($to, Opportunities::next($o), true), 404);
        $this->opportunity = $o;
        $this->to = $to;
        $this->problems = Opportunities::moveProblems($o, $to, ['reviewer_id' => $o->reviewer_id, 'expected_start_date' => $o->expected_start_date ?: 'x',
            'handoff_owner_id' => 1, 'final_value' => 1, 'award_reference' => 'x', 'loss_reason' => 'price', 'note' => 'x']);
        $this->gapList = in_array($to, ['closed_lost'], true) ? [] : Opportunities::gaps($o);
        $this->staffList = $this->staff();
        $this->latestQuote = Quotes::latestFor($opportunity);

        return $this->panel('crmopportunities::opportunities.move', Opportunities::label($to) . ' · ' . $o->number);
    }

    public function move(Request $request, int $opportunity)
    {
        $o = $this->record($opportunity, true);
        $to = (string) $request->to;

        if ($errors = Opportunities::moveProblems($o, $to, $request->all())) {
            return $this->fieldErrors($errors);
        }

        return Reply::successWithData(Opportunities::move($o, $to, $request->all()), ['panel' => route('crm.opportunities.show', $opportunity)]);
    }

    /** The technical review (the reviewer, or a manager). */
    public function review(Request $request, int $opportunity)
    {
        $o = $this->record($opportunity, false);
        abort_403(!OppAccess::canReview($o));
        [$v, $errors] = Opportunities::validateReview($request->all());

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        Opportunities::saveReview($o, $v);

        return Reply::successWithData('Technical review saved: ' . Opportunities::OUTCOMES[$v['outcome']] . '.', ['panel' => route('crm.opportunities.show', $opportunity) . '?tab=review']);
    }

    /** The requirement answers (copied from the lead; editable here). */
    public function answers(Request $request, int $opportunity)
    {
        $o = $this->record($opportunity, true);
        $lines = $o->service_line === 'multiple' ? array_values(array_intersect((array) $request->lines, array_keys(Questionnaire::all()))) : Opportunities::lines($o);
        Opportunities::saveAnswers($opportunity, Questionnaire::clean((array) $request->answers, $lines));
        Audit::event('opportunity', $opportunity, 'requirements', 'Requirement answers updated');

        return Reply::successWithData('Requirements saved.', ['panel' => route('crm.opportunities.show', $opportunity) . '?tab=requirements']);
    }

    /** Make the opportunity of a converted lead / an awarded tender that is still "opportunity pending". */
    public function make(Request $request)
    {
        abort_403(!OppAccess::canAdd());

        try {
            $id = $request->tender ? Opportunities::fromTender((int) $request->tender) : Opportunities::fromLead((int) $request->lead);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData('Opportunity ' . DB::table('crm_opportunities')->where('id', $id)->value('number') . ' is ready.',
            ['panel' => route('crm.opportunities.show', $id)]);
    }

    public function destroy(int $opportunity)
    {
        $o = $this->record($opportunity, true);
        abort_403(!OppAccess::isManager());

        if (DB::table('crm_quotes')->where('opportunity_id', $opportunity)->whereNull('deleted_at')->whereNotIn('status', ['draft'])->exists()) {
            return Reply::error('It has quotes that went beyond draft; close it as Lost instead.');
        }

        DB::table('crm_opportunities')->where('id', $opportunity)->update(['deleted_at' => now(), 'updated_by' => user()->id]);
        DB::table('crm_quotes')->where('opportunity_id', $opportunity)->update(['deleted_at' => now()]);
        Audit::event('opportunity', $opportunity, 'removed', $o->number);

        return Reply::success($o->number . ' removed.');
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->orderByDesc('o.id')->get();
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Opportunities');
        $head = ['Opportunity ID', 'Name', 'Account', 'Stage', 'Type', 'Service line', 'Owner', 'Estimated value', 'Currency', 'Probability %', 'Expected revenue',
            'Expected close', 'Expected start', 'Next step', 'Next step date', 'Competitor', 'Loss reason', 'Award ref.', 'Created'];
        $sheet->fromArray($head, null, 'A1');
        $sheet->getStyle('A1:S1')->getFont()->setBold(true);
        $r = 2;

        foreach ($rows as $o) {
            $sheet->fromArray([$o->number, $o->name, $o->client_name, Opportunities::label($o->stage), Options::label('opportunity_type', $o->opp_type),
                Opportunities::lineLabel($o->service_line), $o->owner_name, $o->estimated_value, $o->currency, $o->probability, Opportunities::expected($o),
                $o->expected_close_date, $o->expected_start_date, $o->next_step, $o->next_step_date, $o->competitor,
                Options::label('opportunity_loss_reason', $o->loss_reason), $o->award_reference, substr((string) $o->created_at, 0, 10)], null, 'A' . $r++);
        }

        foreach (range('A', 'S') as $c) {
            $sheet->getColumnDimension($c)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            'opportunities-' . now()->format('Y-m-d') . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    // -----------------------------------------------------------------

    protected function form(string $title)
    {
        $this->owners = $this->staff();
        $this->accounts = \AppModules\Crm\Services\Accounts::visible(\AppModules\Crm\Services\Accounts::query())->orderBy('cd.company_name')
            ->get(['cd.user_id', 'cd.company_name', 'cd.client_code']);
        $this->allContacts = DB::table('client_contacts')->where('company_id', company()->id)->orderBy('contact_name')->get(['id', 'user_id', 'contact_name', 'title']);
        $this->parents = OppAccess::scope(Opportunities::query())->when($this->opportunity->id ?? null, fn ($q, $id) => $q->where('o.id', '!=', $id))
            ->orderByDesc('o.id')->limit(300)->get(['o.id', 'o.number', 'o.name']);

        return $this->panel('crmopportunities::opportunities.form', $title);
    }

    protected function save(?object $current, Request $request)
    {
        [$v, $errors] = Opportunities::validate($request->all(), $current);

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        if (!$current) {
            $v['stage'] = 'discover';
        }

        $id = Opportunities::save($current, $v);

        return Reply::successWithData($current ? 'Opportunity saved.' : 'Opportunity ' . DB::table('crm_opportunities')->where('id', $id)->value('number') . ' created.',
            ['panel' => route('crm.opportunities.show', $id)]);
    }

    protected function record(int $id, bool $edit): object
    {
        $o = Opportunities::find($id);
        abort_if(!$o, 404);
        abort_403(!($edit ? OppAccess::canEdit($o) : OppAccess::canView($o)));

        return $o;
    }

    protected function months(): array
    {
        return collect(range(-2, 6))->map(fn ($i) => now(company()->timezone)->startOfMonth()->addMonths($i)->format('Y-m'))->all();
    }

    /** Converted leads / awarded tenders still waiting for their opportunity (made before this phase, or by hand). */
    protected function pendingSources(): array
    {
        if (!OppAccess::canAdd()) {
            return [];
        }

        $leads = DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at')->where('pending_opportunity', 1)->where('status', 'converted')
            ->orderByDesc('converted_at')->limit(20)->get(['id', 'number', 'company_name as name'])->map(fn ($r) => (object) ['kind' => 'lead', 'id' => $r->id, 'label' => $r->number . ' · ' . $r->name]);
        $tenders = DB::table('crm_tenders')->where('company_id', company()->id)->whereNull('deleted_at')->where('pending_opportunity', 1)->where('status', 'awarded')
            ->orderByDesc('id')->limit(20)->get(['id', 'number', 'title as name'])->map(fn ($r) => (object) ['kind' => 'tender', 'id' => $r->id, 'label' => $r->number . ' · ' . $r->name]);

        return $leads->concat($tenders)->all();
    }

    /** The stage-gate checklist (SRS 5.2): what each stage needs, ticked from the record. */
    protected function gateChecklist(object $o): array
    {
        $review = Opportunities::review((int) $o->id);
        $quote = Quotes::latestFor((int) $o->id);
        $files = DB::table('crm_files')->where('subject_type', 'opportunity')->where('subject_id', $o->id)->whereNull('deleted_at')->pluck('category')->all();
        $feasible = $review && $review->status === 'done' && in_array($review->outcome, ['feasible', 'conditional'], true);

        return [
            'Discover → Solve' => [
                ['Description of the requirement', (bool) $o->description, true], ['Estimated value', (bool) $o->estimated_value, true],
                ['Expected close date', (bool) $o->expected_close_date, true], ['Technical reviewer named', (bool) $o->reviewer_id, true],
                ['Requirement questions marked "needed" answered', !Opportunities::missingGateAnswers($o), true],
                ['Primary contact', (bool) $o->contact_id, false], ['Location / site', (bool) $o->location, false],
                ['Requirement document uploaded', in_array('requirement', $files, true), false], ['Competitor / incumbent', (bool) $o->competitor, false],
            ],
            'Solve → Propose' => [
                ['Technical review Feasible (AC-5.10)', $feasible, true], ['Decision maker named (AC-5.10)', (bool) $o->decision_maker_id, true],
                ['Man-hours estimated', $review && $review->man_hours > 0, false], ['Risks and assumptions written', $review && $review->risks && $review->assumptions, false],
            ],
            'Propose → Negotiate' => [
                ['Latest quote approved', $quote && in_array($quote->status, ['approved', 'sent', 'accepted'], true), true],
                ['Next follow-up date', (bool) $o->next_step_date, true], ['Quote sent to the client', $quote && $quote->sent_at, false],
            ],
            'Closed Won' => [
                ['PO / award reference or document', $o->award_reference || in_array('po_award', $files, true), true],
                ['Expected project start date', (bool) $o->expected_start_date, true], ['Hand-off owner', (bool) $o->handoff_owner_id, true],
            ],
        ];
    }
}
