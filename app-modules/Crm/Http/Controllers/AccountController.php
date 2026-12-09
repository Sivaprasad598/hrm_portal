<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Support\GstStates;
use AppModules\Crm\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Accounts: the clients with their CRM details (Client Code, owner, organisation type, currency,
 * payment terms, GST registration, lifecycle), activities, files and history. Clients themselves are added
 * and edited in Clients; this screen keeps what the CRM needs on them.
 */
class AccountController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Accounts';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canSeeAccounts());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = Accounts::visible(Accounts::query())
            ->when($request->search, function ($q, $s) {
                $q->where(fn ($w) => $w->where('cd.company_name', 'like', "%$s%")->orWhere('cd.client_code', 'like', "%$s%")
                    ->orWhere('u.name', 'like', "%$s%")->orWhere('u.email', 'like', "%$s%")->orWhere('cd.gst_number', 'like', "%$s%"));
            })
            ->when($request->owner, fn ($q, $o) => $o === 'none' ? $q->whereNull('cd.account_owner_id') : $q->where('cd.account_owner_id', $o))
            ->when($request->type, fn ($q, $t) => $q->where('cd.organisation_type', $t))
            ->when($request->lifecycle, fn ($q, $l) => $q->where('cd.lifecycle_status', $l))
            ->when($request->currency, fn ($q, $c) => $q->where('cd.default_currency', $c))
            ->when($request->missing === 'code', fn ($q) => $q->where(fn ($w) => $w->whereNull('cd.client_code')->orWhere('cd.client_code', '')))
            ->when($request->missing === 'owner', fn ($q) => $q->whereNull('cd.account_owner_id'))
            ->orderByRaw('cd.client_code IS NULL')->orderBy('cd.company_name');

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->accounts = $query->paginate($perPage)->withQueryString();
        $this->activity = Activities::lastAndNext($this->accounts->getCollection()->pluck('user_id')->all());

        $all = Accounts::visible(Accounts::query());
        $this->counts = [
            'all' => (clone $all)->count(),
            'no_code' => (clone $all)->where(fn ($w) => $w->whereNull('cd.client_code')->orWhere('cd.client_code', ''))->count(),
            'no_owner' => (clone $all)->whereNull('cd.account_owner_id')->count(),
        ];
        $this->owners = $this->staff();
        $this->types = Options::pairs('organisation_type');
        $this->lifecycles = Options::pairs('lifecycle');
        $this->currencies = Options::pairs('currency');
        $this->canEditAny = CrmAccess::accounts('edit') !== 'none';

        return view('crm::accounts.index', $this->data);
    }

    public function show(Request $request, int $client)
    {
        $account = Accounts::find($client);
        abort_if(!$account, 404);
        abort_403(!CrmAccess::canViewAccount($account));

        $this->account = $account;
        $this->tab = in_array($request->tab, ['details', 'activities', 'meetings', 'files', 'history'], true) ? $request->tab : 'details';
        $this->canEdit = CrmAccess::canEditAccount($account);
        $this->stateCode = Accounts::stateCode($account);
        $this->states = GstStates::STATES;
        $this->owners = $this->staff();
        $this->activities = Activities::for('account', (int) $account->user_id);
        $this->files = Files::for('account', (int) $account->user_id);
        $this->meetings = \AppModules\Crm\Services\Meetings::for('account', (int) $account->user_id);
        $this->staffList = $this->owners;
        $this->history = Audit::history('account', (int) $account->user_id);
        $this->contacts = DB::table('client_contacts')->where('user_id', $account->user_id)->orderBy('contact_name')->get();
        $this->lookalikes = Accounts::lookalikes($account->company_name, $account->website, (int) $account->id);
        $this->subjectType = 'account';
        $this->subjectId = (int) $account->user_id;

        return $this->panel('crm::accounts.panel', Accounts::number($account) . ' · ' . ($account->company_name ?: $account->name));
    }

    public function update(Request $request, int $client)
    {
        $account = Accounts::find($client);
        abort_if(!$account, 404);
        abort_403(!CrmAccess::canEditAccount($account));

        [$values, $errors] = Accounts::validate($request->all(), $account);

        // someone who may only edit their own accounts cannot give the account away
        if (CrmAccess::accounts('edit') === 'owned' && (int) $values['account_owner_id'] !== (int) user()->id) {
            $errors['account_owner_id'] = 'Only a Sales Manager or admin can move an account to another owner.';
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        Accounts::save($account, $values);

        return Reply::success('Account saved.');
    }
}
