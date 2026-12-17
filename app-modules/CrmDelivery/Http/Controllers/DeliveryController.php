<?php

namespace AppModules\CrmDelivery\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Support\Options;
use AppModules\CrmDelivery\Services\ChangeOrders;
use AppModules\CrmDelivery\Services\Completion;
use AppModules\CrmDelivery\Services\Delivery;
use AppModules\CrmDelivery\Services\DeliveryAccess;
use AppModules\CrmDelivery\Services\Submissions;
use AppModules\CrmPurchaseOrders\Services\Handoff;
use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
use AppModules\Finance\Services\ProjectShares;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> Project Delivery: the project register and each project's delivery panel. */
class DeliveryController extends CrmBaseController
{
    public const TABS = ['overview' => 'Overview', 'submissions' => 'Submissions', 'changes' => 'Change orders', 'money' => 'Money', 'answers' => 'Requirements', 'files' => 'Files',
        'activities' => 'Activities', 'feedback' => 'Feedback', 'history' => 'History'];

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Project Delivery';

        $this->middleware(function ($request, $next) {
            abort_403(!DeliveryAccess::canSee());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $show = $request->show ?: 'running';
        $base = DeliveryAccess::scope(Delivery::query());
        $query = $this->filtered($request, $show);
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->rows = $query->paginate($perPage)->withQueryString();
        $this->cors = ChangeOrders::approvedTotals($this->rows->pluck('id')->all());
        $this->counts = ['running' => (clone $base)->whereNotIn('p.status', ['finished', 'canceled'])->count(), 'delayed' => Delivery::whereDelayed(clone $base)->count(),
            'all' => (clone $base)->count()];
        foreach (array_keys(Delivery::STATUSES) as $s) {
            $this->counts = $this->counts + [$s => Delivery::whereStatus(clone $base, $s)->count()];
        }
        $this->filterOptions();
        $this->canImport = DeliveryAccess::isManager();

        return view('crmdelivery::delivery.index', $this->data);
    }

    /** The register as Excel / CSV, in the old sheet's layout plus priority, progress and the delay flag. */
    public function export(Request $request)
    {
        $rows = $this->filtered($request, $request->show ?: 'all')->get();
        $cors = DB::table('crm_change_orders')->whereIn('project_id', $rows->pluck('id')->all() ?: [0])->where('status', 'approved')->whereNull('deleted_at')->orderBy('seq')->get()->groupBy('project_id');
        $most = max(2, (int) $cors->map->count()->max());
        $corHead = array_map(fn ($n) => 'COR #' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), range(1, $most));
        $out = [];

        foreach ($rows as $i => $p) {
            $m = ProjectShares::money((int) $p->id);
            $own = $cors[$p->id] ?? collect();
            $invoices = ProjectShares::invoices((int) $p->id)->pluck('invoice_number')->implode(', ');
            $out[] = array_merge([$i + 1, $p->project_short_code, Options::label('service_line', $p->service_line), $p->project_name, $p->client_code ?: $p->client_name, $p->client_name, $p->cpm_name,
                $p->quote_number ?: $p->quote_ref, $p->client_po_number ?: $p->po_ref, Options::label('project_priority', $p->priority), $p->pe_name, Options::label('office_location', $p->office),
                $p->outsourced ? 'Yes - ' . $p->vendor : 'No', $p->location, Options::label('software_version', $p->software_version), Options::label('environment_standard', $p->environment),
                Sheet::date($p->start_date), $p->per_client ? 'Per client' : Sheet::date($p->deadline), Sheet::date($p->actual_start), Sheet::date($p->latest_submission), Sheet::date($p->delivery_date),
                Sheet::date($p->completion_date), Delivery::STATUSES[Delivery::status($p)][0], Delivery::SUB[$p->sub_status] ?? '', (int) $p->completion_percent, Delivery::delayed($p) ? 'Yes' : 'No', $p->delay_reason,
                Delivery::code($p), (float) $p->awarded_amount], array_map(fn ($n) => isset($own[$n]) ? (float) $own[$n]->amount : null, range(0, $most - 1)),
                [round((float) $p->awarded_amount + (float) $own->sum('amount'), 2), $invoices, $m['invoiced'], $m['received'], $m['outstanding'], $p->remarks]);
        }

        return Sheet::download('project-register', array_merge(['SL No', 'Project number', 'DEPT', 'Project name', 'Client code', 'Client', 'Client PM', 'Quote NO', 'PO Number', 'Priority', 'PE',
            'Office location', 'Outsource', 'Project location', 'Software version', 'Environment', 'Start date', 'Scheduled date', 'Actual start', 'Latest submission', 'Delivery date',
            'Actual completion', 'Status', 'Sub-status', 'Progress %', 'Delayed', 'Delay reason', 'Currency', 'Awarded amt'], $corHead,
            ['Total contract value', 'Invoices', 'Invoiced (INR)', 'Received (INR)', 'Outstanding (INR)', 'Remarks']), $out, $request->format);
    }

    public function show(Request $request, int $project)
    {
        $p = $this->record($project);
        $this->p = $p;
        $tab = isset(self::TABS[$request->tab]) ? $request->tab : 'overview';
        $this->tab = $tab;
        $this->canEdit = DeliveryAccess::canEdit($p);
        $this->canWork = DeliveryAccess::mayWork($p);
        $this->canSeeCost = DeliveryAccess::canSeeCost($p);
        $this->canSeeFiles = DeliveryAccess::canSeeFiles($project);
        $this->status = Delivery::status($p);
        $this->delayed = Delivery::delayed($p);
        $this->contract = Delivery::contractValue($p);
        $this->corList = ChangeOrders::of($project);
        $this->submissions = Submissions::of($project);
        $this->cycles = Submissions::cycles($p);
        $this->revisions = Submissions::revisions($project);
        $this->pos = PurchaseOrders::ofProject($project);
        $this->answers = $p->opportunity_id ? $this->answersOf((int) $p->opportunity_id) : [];
        $this->members = DB::table('project_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.project_id', $project)->orderBy('u.name')->distinct()->pluck('u.name');

        if ($tab === 'overview') {
            $this->closeProblem = $this->status === 'completed' ? Delivery::closeProblem($p) : null;
            $this->handoffLabel = Handoff::STATUSES[$p->handoff_status] ?? null;
        }
        if ($tab === 'money') {
            $this->sums = ProjectShares::money($project);
            $this->invoices = ProjectShares::invoices($project);
            $this->cost = $this->canSeeCost ? Delivery::cost($p) : null;
            $this->milestones = $this->pos->flatMap(fn ($po) => PurchaseOrders::milestonesWithInvoiced(PurchaseOrders::find((int) $po->id))->each(function ($m) use ($po) {
                $m->po_number = $po->number;
                $m->currency = $po->currency;
            }));
            $this->canInvoice = \AppModules\Finance\Services\GstInvoice::canUse();
        }
        if ($tab === 'changes') {
            $this->billed = ChangeOrders::billed($this->corList->pluck('id')->all());
            $this->approvers = DeliveryAccess::approvers();
            $this->canApprove = DeliveryAccess::canApprove();
            $this->canInvoice = \AppModules\Finance\Services\GstInvoice::canUse();
            $this->editCor = $request->cor ? $this->corList->firstWhere('id', (int) $request->cor) : null;
            $this->newCor = $request->boolean('new');
        }
        if (in_array($tab, ['changes', 'overview'], true)) {
            $this->contacts = DB::table('client_contacts')->where('user_id', $p->client_id)->orderBy('contact_name')->get(['id', 'contact_name', 'title']);
            $this->staffList = $this->staff();
        }
        if ($tab === 'files') {
            $this->files = $this->canSeeFiles ? Files::for('project_file', $project) : collect();
        }
        if ($tab === 'activities') {
            $this->activities = Activities::for('project', $project);
        }
        if ($tab === 'feedback') {
            $this->feedbackRow = in_array($this->status, ['completed', 'closed'], true) ? Completion::feedbackFor($project) : null;
        }
        if ($tab === 'history') {
            $this->history = $this->words(Audit::history('project', $project, 200));
        }

        return $this->panel('crmdelivery::delivery.panel', ($p->project_short_code ?: '#' . $p->id) . ' · ' . $p->project_name);
    }

    public function edit(int $project)
    {
        $p = $this->record($project, true);
        $this->p = $p;
        $this->canSeeCost = DeliveryAccess::canSeeCost($p);
        $this->contacts = DB::table('client_contacts')->where('user_id', $p->client_id)->orderBy('contact_name')->get(['id', 'contact_name', 'title']);
        $this->staffList = $this->staff();
        $this->progressFromTasks = Delivery::progressFromTasks($project);

        return $this->panel('crmdelivery::delivery.form', __('Edit') . ' ' . ($p->project_short_code ?: $p->project_name));
    }

    public function update(Request $request, int $project)
    {
        $p = $this->record($project, true);
        [$d, $columns, $errors] = Delivery::validate($request->all(), $p);

        if ($errors) {
            return $this->fieldErrors($errors);
        }
        Delivery::save($p, $d, $columns);

        return Reply::successWithData('Saved.', ['panel' => route('crm.delivery.show', $project)]);
    }

    public function move(Request $request, int $project)
    {
        $p = $this->record($project);
        abort_403(!DeliveryAccess::mayWork($p));

        if ($errors = Delivery::move($p, (string) $request->to, $request->all())) {
            return $this->fieldErrors($errors);
        }

        return Reply::successWithData('Project ' . strtolower(Delivery::STATUSES[$request->to][0]) . '.', ['panel' => route('crm.delivery.show', $project) . ($request->to === 'completed' ? '?tab=feedback' : '')]);
    }

    // ------------------------------------------------------------------ submissions

    public function submit(Request $request, int $project)
    {
        $p = $this->record($project, true);
        if (Delivery::status($p) === 'handoff') {
            return Reply::error('The project is not in progress yet.');
        }
        $files = array_values(array_filter((array) $request->file('files')));
        [$v, $errors] = Submissions::validate($request->all(), $p, $files);

        return $errors ? $this->fieldErrors($errors)
            : Reply::successWithData(Submissions::add($p, $v, $files), ['panel' => route('crm.delivery.show', $project) . '?tab=submissions']);
    }

    public function respond(Request $request, int $project, int $submission)
    {
        $p = $this->record($project, true);
        $s = Submissions::find($submission);
        abort_if(!$s || (int) $s->project_id !== $project, 404);

        return ($errors = Submissions::respond($p, $s, $request->all())) ? $this->fieldErrors($errors)
            : Reply::successWithData('Saved.', ['panel' => route('crm.delivery.show', $project) . '?tab=submissions']);
    }

    public function removeSubmission(int $project, int $submission)
    {
        $this->record($project, true);
        $s = Submissions::find($submission);
        abort_if(!$s || (int) $s->project_id !== $project, 404);
        Submissions::remove($s);

        return Reply::success('Removed.');
    }

    // ------------------------------------------------------------------ change orders

    public function saveCor(Request $request, int $project)
    {
        $p = $this->record($project, true);
        $current = $request->id ? $this->cor($project, (int) $request->id) : null;
        [$v, $errors] = ChangeOrders::validate($request->all(), $p);

        if ($errors) {
            return $this->fieldErrors($errors);
        }
        try {
            ChangeOrders::save($p, $current, $v);
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::successWithData('Change order saved.', ['panel' => route('crm.delivery.show', $project) . '?tab=changes']);
    }

    public function moveCor(Request $request, int $project, int $cor)
    {
        $p = $this->record($project);
        $c = $this->cor($project, $cor);
        abort_403(Delivery::locked($p) || (!DeliveryAccess::mayWork($p) && !ChangeOrders::mayApprove($c)));

        try {
            $errors = ChangeOrders::move($p, $c, (string) $request->to, $request->all(), $request->file('document'));
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return $errors ? (isset($errors['cor']) ? Reply::error($errors['cor']) : $this->fieldErrors($errors))
            : Reply::successWithData('Saved.', ['panel' => route('crm.delivery.show', $project) . '?tab=changes']);
    }

    public function removeCor(int $project, int $cor)
    {
        $this->record($project, true);
        try {
            ChangeOrders::remove($this->cor($project, $cor));
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success('Removed.');
    }

    public function feedback(Request $request, int $project)
    {
        $p = $this->record($project);
        abort_403(!DeliveryAccess::mayWork($p) && (int) $p->account_owner_id !== (int) user()->id);
        if (!in_array(Delivery::status($p), ['completed', 'closed'], true)) {
            return Reply::error('Feedback is recorded when the project is completed.');
        }

        return ($errors = Completion::rate($p, Completion::feedbackFor($project), $request->all(), false)) ? $this->fieldErrors($errors)
            : Reply::successWithData('Feedback saved.', ['panel' => route('crm.delivery.show', $project) . '?tab=feedback']);
    }

    // ------------------------------------------------------------------

    protected function filtered(Request $request, string $show)
    {
        return DeliveryAccess::scope(Delivery::query())
            ->when($show === 'running', fn ($q) => $q->whereNotIn('p.status', ['finished', 'canceled']))
            ->when($show === 'delayed', fn ($q) => Delivery::whereDelayed($q))
            ->when(isset(Delivery::STATUSES[$show]), fn ($q) => Delivery::whereStatus($q, $show))
            ->when($request->line, fn ($q, $v) => $q->where('d.service_line', $v))
            ->when($request->client, fn ($q, $v) => $q->where('p.client_id', $v))
            ->when($request->pe, fn ($q, $v) => $q->where('d.pe_id', $v))
            ->when($request->office, fn ($q, $v) => $q->where('d.office', $v))
            ->when($request->priority, fn ($q, $v) => $q->where('d.priority', $v))
            ->when($this->day($request->from), fn ($q, $v) => $q->where('p.start_date', '>=', $v))
            ->when($this->day($request->to), fn ($q, $v) => $q->where('p.start_date', '<=', $v))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('p.project_name', 'like', "%$s%")->orWhere('p.project_short_code', 'like', "%$s%")
                ->orWhere('cd.company_name', 'like', "%$s%")->orWhere('cd.client_code', 'like', "%$s%")->orWhere('po.client_po_number', 'like', "%$s%")->orWhere('d.po_ref', 'like', "%$s%")))
            ->orderByRaw("p.status in ('finished', 'canceled')")->orderByRaw('p.deadline is null')->orderBy('p.deadline')->orderByDesc('p.id');
    }

    private function day($value): ?string
    {
        try {
            return trim((string) $value) === '' ? null : \Carbon\Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function filterOptions(): void
    {
        $base = DeliveryAccess::scope(Delivery::query());
        $this->clients = (clone $base)->whereNotNull('p.client_id')->orderBy('cd.company_name')->get()->unique('client_id')->map(fn ($r) => (object) ['id' => $r->client_id, 'name' => $r->client_name])->values();
        $this->engineers = (clone $base)->whereNotNull('d.pe_id')->get()->unique('pe_id')->sortBy('pe_name')->map(fn ($r) => (object) ['id' => $r->pe_id, 'name' => $r->pe_name])->values();
    }

    protected function record(int $project, bool $forEdit = false): object
    {
        $p = Delivery::find($project);
        abort_if(!$p, 404);
        abort_403(!DeliveryAccess::canView($p) || ($forEdit && !DeliveryAccess::canEdit($p)));

        return $p;
    }

    protected function cor(int $project, int $id): object
    {
        $c = ChangeOrders::find($id);
        abort_if(!$c || (int) $c->project_id !== $project, 404);

        return $c;
    }

    /** The requirement answers of the opportunity: line => [question, answer]. */
    protected function answersOf(int $opportunityId): array
    {
        $questions = class_exists(\AppModules\CrmLeads\Services\Questionnaire::class) ? require base_path('app-modules/CrmLeads/Support/questionnaire.php') : [];
        $out = [];
        foreach (DB::table('crm_opportunity_answers')->where('opportunity_id', $opportunityId)->get() as $a) {
            $v = json_decode((string) $a->value, true);
            $out[$a->line][] = [$questions[$a->line][$a->question][0] ?? $a->question, is_array($v) ? implode(', ', $v) : (string) $a->value];
        }

        return $out;
    }

    /** The history with names instead of ids and list values. */
    protected function words(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $people = DB::table('users')->whereIn('id', $rows->where('field', 'pe_id')->flatMap(fn ($h) => [$h->old_value, $h->new_value])->filter()->unique())->pluck('name', 'id');
        $contacts = DB::table('client_contacts')->whereIn('id', $rows->where('field', 'client_pm_contact_id')->flatMap(fn ($h) => [$h->old_value, $h->new_value])->filter()->unique())->pluck('contact_name', 'id');
        $lists = ['priority' => 'project_priority', 'office' => 'office_location', 'software_version' => 'software_version', 'environment' => 'environment_standard'];
        $word = fn ($f, $v) => $v === null || $v === '' ? null : match (true) {
            $f === 'pe_id' => $people[$v] ?? $v,
            $f === 'client_pm_contact_id' => $contacts[$v] ?? $v,
            $f === 'sub_status' => __t(Delivery::SUB[$v] ?? $v),
            $f === 'security_level' => __t(Delivery::SECURITY[$v] ?? $v),
            $f === 'status' => __t($v),
            $f === 'outsourced' => $v ? __('Yes') : __('No'),
            isset($lists[$f]) => Options::show($lists[$f], $v),
            (bool) preg_match('/^\d{4}-\d\d-\d\d$/', $v) => \Carbon\Carbon::parse($v)->translatedFormat(company()->date_format),
            default => $v,
        };

        return $rows->each(function ($h) use ($word) {
            $h->old_value = $word($h->field, $h->old_value);
            $h->new_value = $word($h->field, $h->new_value);
        });
    }
}
