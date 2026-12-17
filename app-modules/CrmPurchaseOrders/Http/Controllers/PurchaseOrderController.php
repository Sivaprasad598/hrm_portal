<?php

namespace AppModules\CrmPurchaseOrders\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Sheet;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\CrmPurchaseOrders\Services\Handoff;
use AppModules\CrmPurchaseOrders\Services\PoAccess;
use AppModules\CrmPurchaseOrders\Services\PoItems;
use AppModules\CrmPurchaseOrders\Services\Projects;
use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Purchase Orders: the PO register (and the won deals still waiting for one), the PO form (milestones, the PO /
 * award document, the project it makes), the PO panel (Finance verification, milestones invoiced, projects, documents,
 * history) and each project's delivery handoff checklist.
 */
class PurchaseOrderController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Purchase Orders';

        $this->middleware(function ($request, $next) {
            abort_403(!PoAccess::canSee());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        PurchaseOrders::syncStatuses();
        $base = PoAccess::scope(PurchaseOrders::query());
        $show = $request->show ?: 'open';
        $tz = company()->timezone;
        $query = (clone $base)
            ->when($show === 'open', fn ($q) => $q->whereNotIn('p.status', ['closed', 'cancelled']))
            ->when(isset(PurchaseOrders::VERIFICATION[$show]), fn ($q) => $q->where('p.verification', $show)->where('p.status', '!=', 'cancelled'))
            ->when(isset(PurchaseOrders::STATUSES[$show]), fn ($q) => $q->where('p.status', $show))
            ->when($show === 'expiring', fn ($q) => $q->whereNotIn('p.status', ['closed', 'cancelled', 'fully_invoiced'])
                ->whereBetween('p.expiry_date', [now($tz)->toDateString(), now($tz)->addDays(\AppModules\Crm\Support\CrmSettings::int('po.expiry_days', 30))->toDateString()]))
            ->when($request->bd, fn ($q, $b) => $q->where('p.bd_member_id', $b))
            ->when($request->line, fn ($q, $l) => $q->where('o.service_line', $l))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('p.number', 'like', "%$s%")->orWhere('p.client_po_number', 'like', "%$s%")
                ->orWhere('o.name', 'like', "%$s%")->orWhere('o.number', 'like', "%$s%")->orWhere('cd.company_name', 'like', "%$s%")))
            ->orderByDesc('p.received_date')->orderByDesc('p.id');

        if (Sheet::asked($request)) {
            return $this->listFile($query->get(), $request->format);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->pos = $query->paginate($perPage)->withQueryString();
        $this->invoiced = PurchaseOrders::invoicedAll();
        $this->counts = [
            'open' => (clone $base)->whereNotIn('p.status', ['closed', 'cancelled'])->count(),
            'pending' => (clone $base)->where('p.verification', 'pending')->where('p.status', '!=', 'cancelled')->count(),
            'rejected' => (clone $base)->where('p.verification', 'rejected')->where('p.status', '!=', 'cancelled')->count(),
        ] + (clone $base)->groupBy('p.status')->selectRaw('p.status, count(*) as n')->pluck('n', 'status')->all();
        $this->waiting = $this->waitingForPo();
        $this->staffList = $this->staff();
        $this->canAdd = PoAccess::canAdd();
        $this->canVerify = PurchaseOrders::canVerify();

        return view('crmpurchaseorders::pos.index', $this->data);
    }

    /** The register as filtered, with what is invoiced so far (INR). */
    protected function listFile($rows, string $format)
    {
        $invoiced = PurchaseOrders::invoicedAll();
        $option = fn ($list, $v) => \AppModules\Crm\Support\Options::label($list, $v) ?: $v;

        return Sheet::download('purchase-orders', ['PO ID', 'Client PO no.', 'Account', 'Opportunity', 'Opportunity name', 'Service line', 'Verification', 'Status', 'PO date', 'Received', 'Expiry', 'Currency', 'Value', 'Exchange rate',
            'Value (INR)', 'Invoiced (INR)', 'Payment terms', 'Lead source', 'BD member', 'Notes'], $rows->map(function ($p) use ($invoiced, $option) {
                $rate = ($p->currency ?: 'INR') === 'INR' ? 1.0 : (float) $p->exchange_rate;

                return [$p->number, $p->client_po_number, $p->client_name, $p->opp_number, $p->opp_name, $option('service_line', $p->service_line), PurchaseOrders::VERIFICATION[$p->verification][0] ?? $p->verification,
                    PurchaseOrders::STATUSES[$p->status][0] ?? $p->status, $p->po_date, $p->received_date, $p->expiry_date, $p->currency, (float) $p->value, $rate ?: null, $rate ? round((float) $p->value * $rate, 2) : null,
                    (float) ($invoiced[$p->id] ?? 0), $option('payment_terms', $p->payment_terms), $option('lead_source', $p->source), $p->bd_name, $p->notes];
            })->all(), $format);
    }

    public function create(Request $request)
    {
        abort_403(!PoAccess::canAdd());
        $o = $request->opportunity ? Opportunities::find((int) $request->opportunity) : null;
        abort_if($request->opportunity && (!$o || !OppAccess::canView($o)), 404);

        if ($o && !in_array($o->stage, PurchaseOrders::FROM_STAGES, true)) {
            return $this->panelMessage('A PO is recorded for an opportunity at Propose, Negotiate or Closed Won; ' . $o->number . ' is at ' . Opportunities::label($o->stage) . '.');
        }

        $quote = $o ? PurchaseOrders::quoteFor((int) $o->id) : null;
        $tz = company()->timezone;
        $this->opportunity = $o;
        $this->po = (object) ['id' => null, 'client_po_number' => null,
            'award_evidence' => 0, 'contact_id' => $o->contact_id ?? null, 'po_date' => null, 'received_date' => now($tz)->toDateString(), 'expiry_date' => null,
            'value' => $quote->value ?? ($o->estimated_value ?? null), 'currency' => $quote->currency ?? ($o->currency ?? 'INR'),
            'exchange_rate' => $quote->exchange_rate ?? ($o->exchange_rate ?? null), 'billing_address' => $o ? $this->billingAddress((int) $o->client_id) : null,
            'payment_terms' => $quote->payment_terms ?? null, 'source' => $o ? $this->leadSource($o) : null, 'bd_member_id' => $o->owner_id ?? user()->id, 'notes' => null];
        $this->milestones = collect([(object) ['name' => 'On completion', 'percent' => 100, 'trigger' => 'completion', 'due_date' => null]]);
        $this->project = ['line' => $o && $o->service_line !== 'multiple' ? $o->service_line : null, 'name' => $o->name ?? null,
            'pe_id' => $o->handoff_owner_id ?? null, 'priority' => 'medium', 'start_date' => $o->expected_start_date ?? null];

        $this->poItems = PoItems::fromQuote($quote->id ?? null);

        return $this->form('Record PO' . ($o ? ' · ' . $o->number : ''));
    }

    public function edit(int $po)
    {
        $p = $this->record($po, true);
        $this->po = $p;
        $this->opportunity = Opportunities::find((int) $p->opportunity_id);
        $this->milestones = PurchaseOrders::milestones($po);
        $this->poItems = PoItems::of($po);

        return $this->form('Edit ' . $p->number);
    }

    public function store(Request $request)
    {
        abort_403(!PoAccess::canAdd());
        $o = Opportunities::find((int) $request->opportunity_id);

        if (!$o || !OppAccess::canView($o)) {
            return $this->fieldErrors(['opportunity_id' => 'Choose the opportunity the PO is for.']);
        }

        if (!in_array($o->stage, PurchaseOrders::FROM_STAGES, true)) {
            return $this->fieldErrors(['opportunity_id' => $o->number . ' is at ' . Opportunities::label($o->stage) . '; a PO follows Propose, Negotiate or Closed Won.']);
        }

        return $this->save($o, null, $request);
    }

    public function update(Request $request, int $po)
    {
        $p = $this->record($po, true);

        return $this->save(Opportunities::find((int) $p->opportunity_id), DB::table('crm_purchase_orders')->find($po), $request);
    }

    public function show(Request $request, int $po)
    {
        $p = $this->record($po, false);
        $this->po = $p;
        $this->tab = in_array($request->tab, ['overview', 'lines', 'milestones', 'projects', 'documents', 'activities', 'history'], true) ? $request->tab : 'overview';
        $this->canEdit = PoAccess::canEdit($p);
        $this->canVerify = PurchaseOrders::canVerify() && $p->status !== 'cancelled';
        $this->milestones = PurchaseOrders::milestonesWithInvoiced($p);
        $this->invoicedInr = PurchaseOrders::invoiced($p);
        $this->poItems = PoItems::of($po);
        $this->poInvoices = $this->tab === 'lines' ? PoItems::invoices($po) : collect();
        $this->computed = PurchaseOrders::computedStatus($p);
        $this->projects = PurchaseOrders::projects($po);
        $this->linkable = $this->canEdit ? PurchaseOrders::linkableProjects((int) $p->client_id)->whereNotIn('id', $this->projects->pluck('id')->all()) : collect();
        $this->files = Files::for('po', $po);
        $this->activities = Activities::for('po', $po);
        $this->history = Audit::history('po', $po);
        $this->contact = $p->contact_id ? DB::table('client_contacts')->where('id', $p->contact_id)->first() : null;
        $this->quote = $p->quote_id ? DB::table('crm_quotes')->where('id', $p->quote_id)->first(['id', 'number', 'status']) : null;
        $this->people = DB::table('users')->whereIn('id', array_filter([$p->created_by, $p->verified_by]))->pluck('name', 'id')->all();
        $this->subjectType = 'po';
        $this->subjectId = $po;

        return $this->panel('crmpurchaseorders::pos.panel', $p->number . ' · ' . ($p->client_name ?: $p->opp_name));
    }

    /** Finance: Verified / Rejected (with a reason) / back to Pending. */
    public function verify(Request $request, int $po)
    {
        $p = $this->record($po, false);
        abort_403(!PurchaseOrders::canVerify());

        try {
            $message = PurchaseOrders::verify($p, (string) $request->decision, $request->note);
        } catch (\InvalidArgumentException $e) {
            return $this->fieldErrors(['note' => $e->getMessage()]);
        }

        return Reply::successWithData($message, ['panel' => route('crm.pos.show', $po)]);
    }

    public function cancel(Request $request, int $po)
    {
        $p = $this->record($po, true);

        try {
            $message = PurchaseOrders::cancel($p, $request->reason);
        } catch (\InvalidArgumentException $e) {
            return $this->fieldErrors(['reason' => $e->getMessage()]);
        }

        return Reply::successWithData($message, ['panel' => route('crm.pos.show', $po)]);
    }

    public function close(Request $request, int $po)
    {
        $p = $this->record($po, true);

        return Reply::successWithData(PurchaseOrders::close($p, $request->boolean('reopen') && $p->status === 'closed'), ['panel' => route('crm.pos.show', $po)]);
    }

    /** One PO, several projects: link another project of the account, or take one off. */
    public function link(Request $request, int $po)
    {
        $p = $this->record($po, true);

        try {
            DB::transaction(fn () => $request->boolean('remove') ? Projects::unlink($p, (int) $request->project) : Projects::link($p, (int) $request->project));
        } catch (\InvalidArgumentException $e) {
            return $this->fieldErrors(['project' => $e->getMessage()]);
        }

        return Reply::successWithData($request->boolean('remove') ? 'Project taken off.' : 'Project linked.', ['panel' => route('crm.pos.show', $po) . '?tab=projects']);
    }

    // ------------------------------------------------------------------ the project's handoff

    public function handoff(int $project)
    {
        [$pr, $d] = $this->projectRecord($project);
        $this->projectRow = $pr;
        $this->details = $d;
        $this->items = Handoff::items($project);
        $this->pos = PurchaseOrders::ofProject($project);
        $this->canTick = $this->canTick($project);
        $this->canDecide = Handoff::canDecide($d);
        $this->history = Audit::history('project', $project);

        return $this->panel('crmpurchaseorders::pos.handoff', __('Handoff') . ' · ' . ($pr->project_short_code ?: $pr->project_name));
    }

    public function handoffTick(Request $request, int $project)
    {
        $this->projectRecord($project);
        abort_403(!$this->canTick($project));

        try {
            DB::transaction(fn () => Handoff::tick($project, (string) $request->item, $request->boolean('done'), $request->note));
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData('Saved.', ['panel' => route('crm.pos.handoff', $project)]);
    }

    public function handoffSubmit(int $project)
    {
        $this->projectRecord($project);
        abort_403(!$this->canTick($project));

        try {
            $message = DB::transaction(fn () => Handoff::submit($project));
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData($message, ['panel' => route('crm.pos.handoff', $project)]);
    }

    public function handoffDecide(Request $request, int $project)
    {
        [, $d] = $this->projectRecord($project);
        abort_403(!Handoff::canDecide($d));

        try {
            $message = DB::transaction(fn () => Handoff::decide($project, $request->decision === 'accept', $request->note));
        } catch (\InvalidArgumentException $e) {
            return $this->fieldErrors(['note' => $e->getMessage()]);
        }

        return Reply::successWithData($message, ['panel' => route('crm.pos.handoff', $project)]);
    }

    // ------------------------------------------------------------------

    protected function form(string $title)
    {
        $o = $this->opportunity;
        $this->opportunities = $o ? collect() : OppAccess::scope(Opportunities::query())->whereIn('o.stage', PurchaseOrders::FROM_STAGES)
            ->orderByDesc('o.pending_po')->orderByDesc('o.updated_at')->limit(300)->get(['o.id', 'o.number', 'o.name', 'o.stage', 'o.pending_po', 'cd.company_name as client_name']);
        $this->contacts = $o && $o->client_id ? DB::table('client_contacts')->where('user_id', $o->client_id)->orderBy('contact_name')->get(['id', 'contact_name', 'title']) : collect();
        $this->linkable = $o && $o->client_id && empty($this->po->id) ? PurchaseOrders::linkableProjects((int) $o->client_id) : collect();
        $this->lines = Projects::lines();
        $this->staffList = $this->staff();
        $this->hasDocument = !empty($this->po->id) && Files::for('po', (int) $this->po->id)->where('category', 'po_award')->isNotEmpty();
        $peek = [];

        foreach (array_keys($this->lines) as $line) {
            $peek[$line] = \AppModules\Crm\Services\Numbering::peek('project', null, Projects::prefix($line));
        }

        $this->peek = $peek;

        return $this->panel('crmpurchaseorders::pos.form', $title);
    }

    protected function save(object $o, ?object $current, Request $request)
    {
        $document = $request->file('document');
        [$v, $errors] = PurchaseOrders::validate($request->all(), $o, $current, $document);
        // the PO's lines (the form says it sent them, so that none left = take them off)
        $withItems = PoItems::ready() && $request->boolean('items_sent');
        [$items, $itemProblem] = $withItems ? PoItems::validate((array) $request->items, $current ? (int) $current->id : null) : [[], null];
        if ($itemProblem) {
            $errors['items'] = $itemProblem;
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        try {
            [$id, $message] = DB::transaction(function () use ($o, $current, $v, $document, $withItems, $items) {
                $saved = PurchaseOrders::save($o, $current, $v, $document);
                if ($withItems) {
                    PoItems::save((int) $saved[0], $items);
                }

                return $saved;
            });
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData($message, ['panel' => route('crm.pos.show', $id)]);
    }

    protected function record(int $id, bool $forEdit): object
    {
        $p = PurchaseOrders::find($id);
        abort_if(!$p, 404);
        abort_403(!PoAccess::canView($p) || ($forEdit && !PoAccess::canEdit($p)));

        return $p;
    }

    /** @return array{0: object, 1: object} the project and its CRM record */
    protected function projectRecord(int $project): array
    {
        $pr = DB::table('projects')->where('company_id', company()->id)->where('id', $project)->whereNull('deleted_at')->first();
        $d = Projects::details($project);
        abort_if(!$pr || !$d, 404);
        $pos = PurchaseOrders::ofProject($project);
        abort_403(!((int) $d->pe_id === (int) user()->id || $pos->contains(fn ($p) => PoAccess::canView($p))));

        return [$pr, $d];
    }

    /** The sales side ticks: whoever may edit a PO funding the project. */
    protected function canTick(int $project): bool
    {
        return PurchaseOrders::ofProject($project)->contains(fn ($p) => PoAccess::canEdit($p));
    }

    /** Won opportunities this user may see that still wait for their PO. */
    protected function waitingForPo(): \Illuminate\Support\Collection
    {
        if (!class_exists(OppAccess::class) || OppAccess::view() === 'none') {
            return collect();
        }

        return OppAccess::scope(Opportunities::query())->where('o.stage', 'closed_won')->where('o.pending_po', 1)
            ->orderBy('o.closed_at')->get(['o.id', 'o.number', 'o.name', 'o.estimated_value', 'o.currency', 'o.closed_at', 'ow.name as owner_name', 'cd.company_name as client_name']);
    }

    protected function billingAddress(int $clientId): ?string
    {
        $cd = DB::table('client_details')->where('user_id', $clientId)->first();

        return $cd ? (trim((string) ($cd->address ?? '')) ?: null) : null;
    }

    protected function leadSource(object $o): ?string
    {
        return $o->lead_id ? DB::table('crm_leads')->where('id', $o->lead_id)->value('source') : null;
    }

    protected function panelMessage(string $text)
    {
        $this->message = $text;

        return $this->panel('crmpurchaseorders::pos.message', 'Purchase order');
    }
}
