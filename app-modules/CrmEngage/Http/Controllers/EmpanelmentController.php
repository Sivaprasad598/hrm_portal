<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\Empanelments;
use AppModules\CrmEngage\Services\EmpanelmentSubject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> Vendor Empanelment: the register (SRS 4.4 / 4.8), the record panel (details, progress, files) and status updates. */
class EmpanelmentController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Vendor Empanelment';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canSeeAccounts());

            return $next($request);
        });
    }

    /** What this person may see: every registration, or those of their own accounts / where they are the BD owner. */
    protected function scoped()
    {
        $q = Empanelments::query();

        return CrmAccess::accounts('view') === 'all' ? $q
            : $q->where(fn ($w) => $w->whereIn('cd.account_owner_id', CrmAccess::team())->orWhereIn('e.bd_owner_id', CrmAccess::team()));
    }

    public function index(Request $request)
    {
        $today = now()->toDateString();
        $days = (int) CrmSettings::get('empanelment.reminder_days', 30);
        $base = $this->scoped();

        $query = (clone $base)
            ->when($request->status === 'open' || !$request->filled('status'), fn ($q) => $q->whereIn('e.status', Empanelments::OPEN))
            ->when($request->filled('status') && !in_array($request->status, ['open', 'all'], true), fn ($q) => $q->where('e.status', $request->status))
            ->when($request->owner, fn ($q, $o) => $q->where('e.bd_owner_id', $o))
            ->when($request->category, fn ($q, $c) => $q->whereRaw('FIND_IN_SET(?, e.vendor_categories)', [$c]))
            ->when($request->expiring, fn ($q, $d) => $q->whereNotNull('e.certificate_expiry')->whereBetween('e.certificate_expiry', [$today, now()->addDays((int) $d)->toDateString()]))
            ->when($request->renewal === 'due', fn ($q) => $q->where(fn ($w) => $w->whereIn('e.renewal_status', ['due', 'in_progress'])->orWhere(fn ($x) => $x->whereNotNull('e.renewal_reminder')->where('e.renewal_reminder', '<=', $today)->where('e.renewal_status', 'not_due'))))
            ->when($request->due === 'overdue', fn ($q) => $q->where('e.next_action_date', '<', $today))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('cd.company_name', 'like', "%$s%")->orWhere('cd.client_code', 'like', "%$s%")
                ->orWhere('e.vendor_code', 'like', "%$s%")->orWhere('e.reference_no', 'like', "%$s%")))
            ->orderByRaw('e.next_action_date IS NULL')->orderBy('e.next_action_date')->orderByDesc('e.id');

        if (Sheet::asked($request)) {
            return $this->listFile($query->get(), $request->format);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->rows = $query->paginate($perPage)->withQueryString();
        $this->counts = (clone $base)->groupBy('e.status')->selectRaw('e.status, count(*) as n')->pluck('n', 'status')->all();
        $this->expiring = [30 => (clone $base)->whereNotNull('e.certificate_expiry')->whereBetween('e.certificate_expiry', [$today, now()->addDays(30)->toDateString()])->count(),
            60 => (clone $base)->whereNotNull('e.certificate_expiry')->whereBetween('e.certificate_expiry', [$today, now()->addDays(60)->toDateString()])->count(),
            90 => (clone $base)->whereNotNull('e.certificate_expiry')->whereBetween('e.certificate_expiry', [$today, now()->addDays(90)->toDateString()])->count()];
        $this->renewalsDue = (clone $base)->where(fn ($w) => $w->whereIn('e.renewal_status', ['due', 'in_progress'])->orWhere(fn ($x) => $x->whereNotNull('e.renewal_reminder')->where('e.renewal_reminder', '<=', $today)->where('e.renewal_status', 'not_due')))->count();
        $this->overdue = (clone $base)->whereIn('e.status', Empanelments::OPEN)->where('e.next_action_date', '<', $today)->count();
        $this->owners = $this->staff();
        $this->canAdd = CrmAccess::accounts('edit') !== 'none';
        $this->reminderDays = $days;

        return view('crmengage::empanelment.index', $this->data);
    }

    /** The register as filtered. */
    protected function listFile($rows, string $format)
    {
        return Sheet::download('vendor-registrations', ['Account', 'Client code', 'Registration', 'Categories', 'Status', 'Vendor ID', 'Reference no.', 'Portal', 'Target date', 'Approved on', 'Rejection reason', 'Compliance', 'Certificate expiry',
            'Renewal due', 'Renewal status', 'BD owner', 'Contact e-mail', 'Contact phone', 'Next action', 'Next date', 'Remarks'], $rows->map(fn ($r) => [$r->company_name, $r->client_code, Empanelments::TYPES[$r->registration_type] ?? $r->registration_type,
                $r->vendor_categories, Empanelments::STATUSES[$r->status][0] ?? $r->status, $r->vendor_code, $r->reference_no, $r->portal_url, $r->target_date, $r->approved_on, $r->rejection_reason, Empanelments::COMPLIANCE[$r->compliance_status] ?? $r->compliance_status,
                $r->certificate_expiry, $r->renewal_due, Empanelments::RENEWAL[$r->renewal_status] ?? $r->renewal_status, $r->owner_name, $r->contact_email, $r->contact_phone, $r->next_action, $r->next_action_date, $r->remarks])->all(), $format);
    }

    public function create(Request $request)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        $this->row = (object) ['id' => null, 'client_id' => (int) $request->client ?: null, 'registration_type' => 'new', 'vendor_categories' => '', 'portal_url' => null,
            'reference_no' => null, 'target_date' => now()->addDays(30)->toDateString(), 'status' => 'target', 'vendor_code' => null, 'approved_on' => null,
            'rejection_reason' => null, 'bd_owner_id' => user()->id, 'contact_id' => null, 'contact_email' => null, 'contact_phone' => null,
            'compliance_status' => 'pending', 'certificate_expiry' => null, 'renewal_due' => null, 'renewal_reminder' => null, 'renewal_status' => 'not_due',
            'next_action' => 'Collect the registration documents', 'next_action_date' => now()->addDays(3)->toDateString(), 'remarks' => null];

        return $this->form('Add vendor registration');
    }

    public function edit(int $id)
    {
        $this->row = $this->record($id, true);

        return $this->form('Edit vendor registration');
    }

    public function store(Request $request)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        [$v, $e] = Empanelments::validate($request->all());

        if (!$e && $v['client_id']) {
            $account = Accounts::find($v['client_id']);
            if (!$account || !CrmAccess::canEditAccount($account) && (int) $v['bd_owner_id'] !== (int) user()->id) {
                $e['client_id'] = 'You cannot add registrations for this account.';
            }
        }

        if ($e) {
            return $this->fieldErrors($e);
        }

        $id = Empanelments::save(null, $v);

        return Reply::successWithData('Registration added.', ['panel' => route('crm.empanelment.show', $id)]);
    }

    public function update(Request $request, int $id)
    {
        $row = $this->record($id, true);
        [$v, $e] = Empanelments::validate($request->all() + ['status' => $row->status], $row);
        $v['status'] = $row->status;   // the status moves through "Update status", with its progress entry

        if ($e) {
            return $this->fieldErrors($e);
        }

        Empanelments::save($row, $v);

        return Reply::success('Registration saved.');
    }

    public function show(Request $request, int $id)
    {
        $row = $this->record($id, false);
        $this->row = $row;
        $this->tab = in_array($request->tab, ['details', 'progress', 'files'], true) ? $request->tab : 'details';
        $this->progress = Empanelments::progress($id);
        $this->files = Files::for('empanelment', $id);
        $this->canEdit = (new EmpanelmentSubject())->canEdit($row);
        $this->contact = $row->contact_id ? DB::table('client_contacts')->find($row->contact_id) : null;
        $this->subjectType = 'empanelment';
        $this->subjectId = $id;

        return $this->panel('crmengage::empanelment.panel', __('Vendor registration') . ' · ' . ($row->company_name ?: ''));
    }

    public function statusForm(int $id)
    {
        $this->row = $this->record($id, true);

        return $this->panel('crmengage::empanelment.status', __('Update status') . ' · ' . ($this->row->company_name ?: ''));
    }

    public function status(Request $request, int $id)
    {
        $row = $this->record($id, true);
        $in = array_merge((array) $row, array_filter($request->only(['status', 'reference_no', 'vendor_code', 'approved_on', 'rejection_reason',
            'next_action', 'next_action_date', 'certificate_expiry', 'renewal_due', 'renewal_status', 'compliance_status']), fn ($v) => $v !== null));
        $in['vendor_categories'] = array_filter(explode(',', (string) $row->vendor_categories));
        [$v, $e] = Empanelments::validate($in, $row);

        if (trim((string) $request->action_taken) === '') {
            $e['action_taken'] = 'Say what was done.';
        }

        if ($e) {
            return $this->fieldErrors($e);
        }

        Empanelments::save($row, $v, $request->only(['pending_with', 'action_taken', 'remarks']));

        // SRS 4.9: a rejection goes to the Sales Manager
        if ($v['status'] === 'rejected' && $row->status !== 'rejected') {
            \AppModules\Crm\Services\Notices::send(\AppModules\Crm\Services\Notices::roleHolders('bd_master', (int) company()->id), 'empanelment_rejected',
                'Vendor registration rejected: ' . $row->company_name, (string) $v['rejection_reason'], route('crm.empanelment.show', $id));
        }

        return Reply::success('Status updated.');
    }

    public function destroy(int $id)
    {
        $row = $this->record($id, true);
        DB::table('crm_empanelments')->where('id', $id)->update(['deleted_at' => now(), 'updated_by' => user()->id]);
        Audit::event('empanelment', $id, 'removed', $row->company_name);

        return Reply::success('Registration removed.');
    }

    protected function form(string $title)
    {
        $this->accounts = Accounts::visible(Accounts::query())->orderBy('cd.company_name')->get(['cd.user_id', 'cd.company_name', 'cd.client_code']);
        $this->owners = $this->staff();
        $this->contacts = $this->row->client_id ? DB::table('client_contacts')->where('user_id', $this->row->client_id)->orderBy('contact_name')->get(['id', 'contact_name', 'email', 'phone']) : collect();

        return $this->panel('crmengage::empanelment.form', $title);
    }

    protected function record(int $id, bool $edit): object
    {
        $row = Empanelments::find($id);
        abort_if(!$row, 404);
        $subject = new EmpanelmentSubject();
        abort_403(!($edit ? $subject->canEdit($row) : $subject->canView($row)));

        return $row;
    }
}
