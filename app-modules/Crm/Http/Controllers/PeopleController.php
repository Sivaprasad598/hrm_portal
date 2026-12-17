<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Contacts;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> Contacts: the people at the accounts (SRS 4.3, 4.8), and who takes over when one leaves (4.9). */
class PeopleController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Contacts';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canSeeAccounts());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $base = Accounts::visible(Contacts::query());
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->rows = $this->filtered($request)->paginate($perPage)->withQueryString();
        $this->counts = ['all' => (clone $base)->count()];
        foreach (array_keys(Contacts::STATUSES) as $s) {
            $this->counts = $this->counts + [$s => $this->status(clone $base, $s)->count()];
        }
        $this->owners = $this->staff();
        $this->accounts = $this->accountList();
        $this->canAdd = CrmAccess::accounts('edit') !== 'none';

        return view('crm::people.index', $this->data);
    }

    public function export(Request $request)
    {
        $roles = fn ($list) => implode(', ', array_map(fn ($r) => Options::label('contact_role', $r) ?: $r, array_filter(explode(',', (string) $list))));
        $rows = $this->filtered($request)->get()->map(fn ($c) => [Contacts::number((int) $c->id), Options::label('salutation', $c->salutation), $c->first_name, $c->last_name, $c->client_code, $c->company_name, $c->firm_name, $c->title,
            $c->department, $roles($c->contact_roles), $c->reports_to, $c->email, $c->email2, $c->phone, $c->mobile, $c->other_phone, Options::label('preferred_contact', $c->preferred_contact), $c->email_opt_out ? 'Yes' : 'No',
            Options::label('lead_source', $c->lead_source), $c->owner_name, Contacts::STATUSES[$c->contact_status ?: 'active'] ?? $c->contact_status, $c->address])->all();

        return Sheet::download('contacts', ['Contact ID', 'Salutation', 'First name', 'Last name', 'Client code', 'Account', 'Consultant firm', 'Title', 'Department', 'Roles', 'Reports to', 'Email', 'Second email', 'Phone',
            'Mobile', 'Other phone', 'Preferred contact', 'Email opt-out', 'Lead source', 'Owner', 'Status', 'Address'], $rows, $request->format);
    }

    public function create(Request $request)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        $account = $request->account ? Accounts::find((int) $request->account) : null;

        return $this->form((object) ['id' => null, 'user_id' => $account->user_id ?? null, 'owner_id' => $account->account_owner_id ?? user()->id, 'contact_status' => 'active']);
    }

    public function edit(int $contact)
    {
        return $this->form($this->record($contact));
    }

    public function store(Request $request)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        [$v, $errors] = Contacts::validate($request->all(), null);
        if ($errors) {
            return $this->fieldErrors($errors);
        }
        Contacts::save(null, $v);

        // Save and new: the same account, an empty form
        return Reply::dataOnly(['status' => 'success', 'message' => 'Contact saved.', 'panel' => $request->again ? route('crm.people.create', ['account' => $v['user_id']]) : null]);
    }

    public function update(Request $request, int $contact)
    {
        $c = $this->record($contact);
        abort_403(!$this->mayEdit($c));
        [$v, $errors] = Contacts::validate($request->all(), $c);
        if (!$errors && $v['user_id'] !== (int) $c->user_id && Contacts::openWork($contact)) {
            $errors['user_id'] = 'This person is on open work of ' . $c->company_name . '. Mark them as Left company there, and add them to the new account.';
        }
        if ($errors) {
            return $this->fieldErrors($errors);
        }
        Contacts::save($c, $v);
        $ask = $v['contact_status'] === 'left' && Contacts::openWork($contact);

        return Reply::dataOnly(['status' => 'success', 'message' => $ask ? 'Saved. Choose who takes over the open work.' : 'Contact saved.', 'panel' => $ask ? route('crm.people.replace', $contact) : null]);
    }

    /** Someone left: who takes their place on the open opportunities and projects. */
    public function replaceForm(int $contact)
    {
        $this->contact = $this->record($contact);
        $this->work = Contacts::openWork($contact);
        $this->others = Contacts::others($this->contact);
        $this->canEdit = $this->mayEdit($this->contact);

        return $this->panel('crm::people.replace', __('Who takes over?'));
    }

    public function replace(Request $request, int $contact)
    {
        $c = $this->record($contact);
        abort_403(!$this->mayEdit($c));
        $n = Contacts::replace($c, (array) $request->to);

        return $n ? Reply::success('Changed in ' . $n . ' place(s).') : Reply::error('Choose a contact for at least one.');
    }

    // ------------------------------------------------------------------

    private function form(object $contact)
    {
        $this->contact = $contact;
        $this->canEdit = !$contact->id || $this->mayEdit($contact);
        $this->owners = $this->staff();
        $this->accounts = $this->accountList();
        $this->firms = DB::table('client_details')->where('company_id', company()->id)->whereNotNull('company_name')->orderBy('company_name')->get(['user_id', 'company_name', 'client_code']);
        // only the people of the accounts this person may see
        $this->people = DB::table('client_contacts')->whereIn('user_id', $this->accounts->pluck('user_id')->all() ?: [0])->when($contact->id, fn ($q) => $q->where('id', '!=', $contact->id))->orderBy('contact_name')->get(['id', 'user_id', 'contact_name', 'title']);
        $this->work = $contact->id ? Contacts::openWork((int) $contact->id) : [];

        return $this->panel('crm::people.form', $contact->id ? Contacts::number((int) $contact->id) . ' · ' . $contact->contact_name : __('Add contact'));
    }

    private function accountList()
    {
        return Accounts::visible(Accounts::query())->orderBy('cd.company_name')->get();
    }

    private function status($q, string $status)
    {
        return $status === 'active' ? $q->where(fn ($w) => $w->whereNull('c.contact_status')->orWhere('c.contact_status', 'active')) : $q->where('c.contact_status', $status);
    }

    private function filtered(Request $request)
    {
        return Accounts::visible(Contacts::query())
            ->when(isset(Contacts::STATUSES[$request->status]), fn ($q) => $this->status($q, $request->status))
            ->when($request->account, fn ($q, $v) => $q->where('c.user_id', $v))->when($request->owner, fn ($q, $v) => $q->where('c.owner_id', $v))
            ->when($request->role, fn ($q, $v) => $q->whereRaw('FIND_IN_SET(?, c.contact_roles)', [$v]))
            ->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($w) => $w->where('c.contact_name', 'like', "%$s%")->orWhere('c.email', 'like', "%$s%")->orWhere('c.phone', 'like', "%$s%")
                ->orWhere('c.mobile', 'like', "%$s%")->orWhere('cd.company_name', 'like', "%$s%")->orWhere('cd.client_code', 'like', "%$s%")))
            ->orderBy('c.contact_name')->orderBy('c.id');
    }

    private function record(int $id): object
    {
        $c = Contacts::find($id);
        abort_if(!$c, 404);
        $account = Accounts::find((int) $c->user_id);
        abort_403(!$account || !CrmAccess::canViewAccount($account));

        return $c;
    }

    private function mayEdit(object $contact): bool
    {
        $account = Accounts::find((int) $contact->user_id);

        return $account && CrmAccess::canEditAccount($account);
    }
}
