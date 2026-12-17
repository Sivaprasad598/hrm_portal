<?php

namespace AppModules\CrmOpportunities\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Approvals;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\CrmOpportunities\Services\QuoteLinks;
use AppModules\CrmOpportunities\Services\Quotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Quotes: the quote register, the quote builder (lines, discount, tax, the margin panel, live totals),
 * the quote panel (approval status and decision, send, accepted / declined, revise), and the PDF.
 */
class QuoteController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Quotes';

        $this->middleware(function ($request, $next) {
            abort_403(!OppAccess::canSee());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $base = $this->visible(Quotes::query());
        $status = $request->status ?: 'latest';
        $query = (clone $base)
            ->when($status === 'latest', fn ($q) => $q->where('q.is_latest', 1))
            ->when($status === 'mine', fn ($q) => $q->where('q.status', 'pending_approval')->whereIn('q.id', $this->waitingIds() ?: [0]))
            ->when(isset(Quotes::STATUSES[$status]), fn ($q) => $q->where('q.status', $status))
            ->when($request->owner, fn ($q, $o) => $q->where('o.owner_id', $o))
            ->when($request->expiring, fn ($q) => $q->whereIn('q.status', ['approved', 'sent'])
                ->whereBetween('q.validity_date', [now(company()->timezone)->toDateString(), now(company()->timezone)->addDays(CrmSettings::int('quote.reminder_days', 5))->toDateString()]))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('q.number', 'like', "%$s%")->orWhere('o.name', 'like', "%$s%")
                ->orWhere('o.number', 'like', "%$s%")->orWhere('cd.company_name', 'like', "%$s%")))
            ->orderByDesc('q.updated_at');

        if (Sheet::asked($request)) {
            return $this->listFile($query->get(), $request->format);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->quotes = $query->paginate($perPage)->withQueryString();
        $this->counts = (clone $base)->where('q.is_latest', 1)->groupBy('q.status')->selectRaw('q.status, count(*) as n')->pluck('n', 'status')->all();
        $this->waiting = count($this->waitingIds());
        $this->owners = $this->staff();
        $this->margins = OppAccess::canSeeMargins();

        return view('crmopportunities::quotes.index', $this->data);
    }

    /** The quotes as filtered (cost and margin only for people who may see them). */
    protected function listFile($rows, string $format)
    {
        $margins = OppAccess::canSeeMargins();

        return Sheet::download('quotes', array_merge(['Quote no.', 'Version', 'Status', 'Opportunity', 'Opportunity name', 'Account', 'Currency', 'Value', 'Discount %', 'Tax', 'Total', 'Valid until', 'Payment terms', 'Prepared by', 'Sent', 'Decision', 'Created'],
            $margins ? ['Internal cost', 'Outsource cost', 'Margin %'] : []), $rows->map(fn ($q) => array_merge([$q->number, (int) $q->version, Quotes::label($q->status), $q->opp_number, $q->opp_name, $q->client_name, $q->currency,
                Sheet::num($q->value), Sheet::num($q->discount_pct), Sheet::num($q->tax_amount), Sheet::num($q->total), $q->validity_date, \AppModules\Crm\Support\Options::label('payment_terms', $q->payment_terms) ?: $q->payment_terms, $q->prepared_name,
                substr((string) $q->sent_at, 0, 10), substr((string) $q->decision_date, 0, 10), substr((string) $q->created_at, 0, 10)],
                $margins ? [Sheet::num($q->cost_internal), Sheet::num($q->cost_outsource), Sheet::num($q->margin_pct)] : []))->all(), $format);
    }

    public function create(Request $request)
    {
        $o = Opportunities::find((int) $request->opportunity);
        abort_if(!$o, 404);
        abort_403(!OppAccess::canEdit($o));
        $tz = company()->timezone;
        $line = Opportunities::lineLabel($o->service_line);
        $this->opportunity = $o;
        $this->quote = (object) ['id' => null, 'status' => 'draft', 'version' => 1, 'discount_pct' => 0, 'discount_amount' => 0, 'tax_pct' => 18, 'export_lut' => 0,
            'validity_date' => now($tz)->addDays(CrmSettings::int('quote.validity_days', 30))->toDateString(), 'payment_terms' => '30',
            'delivery_terms' => \AppModules\Crm\Support\Options::label('delivery_terms', 'phased'), 'cost_internal' => null, 'cost_outsource' => null,
            'intro' => 'Thank you for the opportunity. We are pleased to submit our offer for ' . $o->name . '.', 'notes' => null, 'currency' => $o->currency];
        $review = Opportunities::review((int) $o->id);
        $this->lines = collect([(object) ['service' => trim(($line ? $line . ' ' : '') . 'services'), 'description' => $review->scope ?? $o->description,
            'sac' => \AppModules\Crm\Support\TaxCodes::sac($o->service_line), 'unit' => $review && $review->man_hours ? 'hours' : 'lump_sum', 'qty' => $review->man_hours ?? 1,
            'rate' => $review && $review->man_hours ? null : $o->estimated_value]]);

        return $this->builder('New quote · ' . $o->number);
    }

    public function edit(int $quote)
    {
        $q = $this->record($quote);
        abort_403(!Quotes::canEdit($q));
        $this->quote = $q;
        $this->opportunity = Quotes::opportunity($q);
        $this->lines = Quotes::lines($quote);

        return $this->builder('Edit ' . $q->number);
    }

    public function store(Request $request)
    {
        $o = Opportunities::find((int) $request->opportunity_id);
        abort_if(!$o, 404);
        abort_403(!OppAccess::canEdit($o));

        if (in_array($o->stage, ['closed_won', 'closed_lost'], true)) {
            return Reply::error('The opportunity is closed.');
        }

        return $this->save($o, null, $request);
    }

    public function update(Request $request, int $quote)
    {
        $q = $this->record($quote);
        abort_403(!Quotes::canEdit($q));

        return $this->save(Quotes::opportunity($q), DB::table('crm_quotes')->find($quote), $request);
    }

    /** Live totals for the builder (what the save would store). */
    public function preview(Request $request)
    {
        $o = Opportunities::find((int) $request->opportunity_id);
        abort_if(!$o || !OppAccess::canEdit($o), 404);
        $c = Quotes::compute($request->all(), $o);
        $c['currency'] = $o->currency;
        $c['exchange_rate'] = $o->exchange_rate;
        $reasons = Quotes::approvalReasons($c);
        unset($c['lines']);

        if (!OppAccess::canSeeMarginsOf($o)) {   // the preparer enters the cost; the margin itself shows only with view_crm_margins
            unset($c['margin_pct']);
            $reasons = array_map(fn ($r) => str_starts_with($r, 'Margin') ? 'Margin below the floor' : $r, $reasons);
        }

        return Reply::dataOnly(['status' => 'success', 'c' => $c, 'reasons' => $reasons,
            'levels' => $reasons ? array_map(fn ($r) => Quotes::roleName($r), Quotes::levels($c)) : []]);
    }

    public function show(int $quote)
    {
        $q = $this->record($quote);
        $this->quote = $q;
        $this->opportunity = Quotes::opportunity($q);
        $this->lines = Quotes::lines($quote);
        $this->canEdit = Quotes::canEdit($q, $this->opportunity);
        $this->canAct = OppAccess::canEdit($this->opportunity);
        $this->margins = OppAccess::canSeeMarginsOf($this->opportunity);
        $this->approvalRows = Approvals::latest('quote', 'quote', $quote);
        $this->myApproval = Quotes::pendingFor($q);
        $this->versions = DB::table('crm_quotes')->where('company_id', company()->id)->where('base_number', $q->base_number)->whereNull('deleted_at')->orderByDesc('version')->get();
        $this->clientLink = QuoteLinks::of($quote);
        $this->review = Opportunities::review((int) $q->opportunity_id);
        $this->submitProblems = $q->status === 'draft' ? Quotes::submitProblems($q) : [];
        $this->reasons = Quotes::approvalReasons($q);
        $this->files = Files::for('quote', $quote);
        $this->history = Audit::history('quote', $quote);
        $this->subjectType = 'quote';
        $this->subjectId = $quote;

        return $this->panel('crmopportunities::quotes.panel', $q->number . ' · ' . $q->opp_name);
    }

    public function submit(int $quote)
    {
        $q = $this->record($quote);
        abort_403(!OppAccess::canEdit(Quotes::opportunity($q)));

        try {
            $message = Quotes::submit($q);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData($message, ['panel' => route('crm.quotes.show', $quote)]);
    }

    /** The approver's decision (the approver themselves). */
    public function decide(Request $request, int $quote)
    {
        $q = $this->record($quote);
        $approve = $request->decision === 'approve';

        if (!$approve && trim((string) $request->comment) === '') {
            return $this->fieldErrors(['comment' => 'Give the reason for rejecting; the preparer sees it.']);
        }

        try {
            $message = Quotes::decide($q, $approve, trim((string) $request->comment) ?: null);
        } catch (\RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        return Reply::successWithData($message, ['panel' => route('crm.quotes.show', $quote)]);
    }

    public function sent(Request $request, int $quote)
    {
        $q = $this->record($quote);
        abort_403(!OppAccess::canEdit(Quotes::opportunity($q)));

        try {
            Quotes::markSent($q, $request->date ?: null);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData($q->number . ' marked as sent.', ['panel' => route('crm.quotes.show', $quote)]);
    }

    public function outcome(Request $request, int $quote)
    {
        $q = $this->record($quote);
        abort_403(!OppAccess::canEdit(Quotes::opportunity($q)));

        try {
            Quotes::outcome($q, (string) $request->outcome, $request->date ?: null, trim((string) $request->note) ?: null);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData($q->number . ' marked as ' . $request->outcome . '.', ['panel' => route('crm.quotes.show', $quote)]);
    }

    /** AC-5.11: a new version, with the reason. */
    public function revise(Request $request, int $quote)
    {
        $q = $this->record($quote);
        abort_403(!OppAccess::canEdit(Quotes::opportunity($q)));

        if (trim((string) $request->reason) === '') {
            return $this->fieldErrors(['reason' => 'Give the reason for the revision.']);
        }

        try {
            $id = Quotes::revise($q, (string) $request->reason);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData('Version ' . DB::table('crm_quotes')->where('id', $id)->value('number') . ' started from ' . $q->number . '.',
            ['panel' => route('crm.quotes.edit', $id)]);
    }

    public function destroy(int $quote)
    {
        $q = $this->record($quote);
        abort_403(!Quotes::canEdit($q) || $q->status !== 'draft');
        DB::transaction(function () use ($q) {
            DB::table('crm_quotes')->where('id', $q->id)->update(['deleted_at' => now(), 'is_latest' => 0]);

            // the version before it is the latest again
            $prev = DB::table('crm_quotes')->where('base_number', $q->base_number)->where('company_id', company()->id)->whereNull('deleted_at')->orderByDesc('version')->first();

            if ($prev) {
                DB::table('crm_quotes')->where('id', $prev->id)->update(['is_latest' => 1, 'status' => $prev->status === 'revised' ? 'approved' : $prev->status]);
            }

            Audit::event('quote', (int) $q->id, 'removed', $q->number);
        });

        return Reply::successWithData($q->number . ' removed.', ['panel' => route('crm.opportunities.show', $q->opportunity_id) . '?tab=quotes']);
    }

    /** The quote as a PDF (or ?view=1 for the on-screen preview). */
    public function pdf(Request $request, int $quote)
    {
        $q = $this->record($quote);
        $forPdf = !$request->boolean('view');
        $html = view('crmopportunities::quotes.sheet', $this->sheet($q, $forPdf))->render();

        if (!$forPdf) {
            return response($html);
        }

        return Pdf::loadHTML($html)->setPaper('a4')->setOption('dpi', 96)->setOption('isFontSubsettingEnabled', true)
            ->download(str_replace('/', '-', $q->number) . '.pdf');
    }

    // -----------------------------------------------------------------

    protected function sheet(object $q, bool $forPdf): array
    {
        return QuoteLinks::sheet($q, $forPdf);
    }

    protected function builder(string $title)
    {
        $this->margins = OppAccess::canSeeMarginsOf($this->opportunity);

        return $this->panel('crmopportunities::quotes.builder', $title);
    }

    protected function save(object $o, ?object $current, Request $request)
    {
        [$v, $errors] = Quotes::validate($request->all(), $o, $current);

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        $id = Quotes::save($o, $current, $v);
        $q = DB::table('crm_quotes')->find($id);
        $message = ($current ? 'Saved ' : 'Created ') . $q->number . '.';

        if ($request->boolean('submit')) {
            try {
                $message .= ' ' . Quotes::submit(Quotes::find($id));
            } catch (\InvalidArgumentException $e) {
                $message .= ' Not submitted: ' . $e->getMessage();
            }
        }

        return Reply::successWithData($message, ['panel' => route('crm.quotes.show', $id)]);
    }

    protected function record(int $id): object
    {
        $q = Quotes::find($id);
        abort_if(!$q, 404);
        $o = Quotes::opportunity($q);
        abort_403(!$o || !(OppAccess::canView($o) || $this->waitsForMe($q)));

        return $q;
    }

    protected function waitsForMe(object $q): bool
    {
        return (bool) Quotes::pendingFor($q);
    }

    protected function waitingIds(): array
    {
        return Approvals::waitingFor()->where('subject_type', 'quote')->pluck('subject_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Quotes of the opportunities this user may see. */
    protected function visible($query)
    {
        if (OppAccess::view() === 'all') {
            return $query;
        }

        $ids = OppAccess::scope(DB::table('crm_opportunities as o')->where('o.company_id', company()->id))->pluck('o.id')->all();

        return $query->where(fn ($w) => $w->whereIn('q.opportunity_id', $ids ?: [0])->orWhereIn('q.id', $this->waitingIds() ?: [0]));
    }
}
