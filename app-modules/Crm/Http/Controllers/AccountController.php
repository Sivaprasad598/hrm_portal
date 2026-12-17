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
        $query = $this->filtered($request);

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->accounts = $query->paginate($perPage)->withQueryString();
        $this->figures = Accounts::figures($this->accounts->getCollection()->pluck('user_id')->all());
        $this->activity = Activities::lastAndNext($this->accounts->getCollection()->pluck('user_id')->all());

        $all = Accounts::visible(Accounts::query());
        $this->counts = [
            'all' => (clone $all)->count(),
            'no_code' => (clone $all)->where(fn ($w) => $w->whereNull('cd.client_code')->orWhere('cd.client_code', ''))->count(),
            'review' => (clone $all)->where('cd.next_review_date', '<=', now(company()->timezone)->toDateString())->count(),
            'no_owner' => (clone $all)->whereNull('cd.account_owner_id')->count(),
        ];
        $this->owners = $this->staff();
        $this->types = Options::pairs('organisation_type');
        $this->lifecycles = Options::pairs('lifecycle');
        $this->currencies = Options::pairs('currency');
        $this->lines = Options::pairs('service_line');
        $this->tiers = Options::pairs('account_tier');
        $this->countries = DB::table('client_details as cd')->join('users as u', 'u.id', '=', 'cd.user_id')->join('countries as co', 'co.id', '=', 'u.country_id')
            ->where('cd.company_id', company()->id)->distinct()->orderBy('co.nicename')->pluck('co.nicename', 'co.id');
        $this->canEditAny = CrmAccess::accounts('edit') !== 'none';

        return view('crm::accounts.index', $this->data);
    }

    /** What the list's filters ask for; the export uses the same. */
    private function filtered(Request $request)
    {
        return Accounts::visible(Accounts::query())
            ->when($request->search, function ($q, $s) {
                $q->where(fn ($w) => $w->where('cd.company_name', 'like', "%$s%")->orWhere('cd.client_code', 'like', "%$s%")
                    ->orWhere('u.name', 'like', "%$s%")->orWhere('u.email', 'like', "%$s%")->orWhere('cd.gst_number', 'like', "%$s%"));
            })
            ->when($request->owner, fn ($q, $o) => $o === 'none' ? $q->whereNull('cd.account_owner_id') : $q->where('cd.account_owner_id', $o))
            ->when($request->type, fn ($q, $t) => $q->where('cd.organisation_type', $t))
            ->when($request->lifecycle, fn ($q, $l) => $q->where('cd.lifecycle_status', $l))
            ->when($request->currency, fn ($q, $c) => $q->where('cd.default_currency', $c))
            ->when($request->tier, fn ($q, $t) => $q->where('cd.account_tier', $t))
            ->when($request->country, fn ($q, $c) => $q->where('u.country_id', $c))
            ->when($request->line, fn ($q, $l) => $q->where(fn ($w) => $w->whereRaw('FIND_IN_SET(?, cd.services_interest)', [$l])
                ->orWhereExists(fn ($x) => $x->from('crm_opportunities as op')->whereColumn('op.client_id', 'cd.user_id')->whereNull('op.deleted_at')->where('op.service_line', $l)->selectRaw('1'))))
            ->when($request->missing === 'review', fn ($q) => $q->where('cd.next_review_date', '<=', now(company()->timezone)->toDateString()))
            ->when($request->missing === 'code', fn ($q) => $q->where(fn ($w) => $w->whereNull('cd.client_code')->orWhere('cd.client_code', '')))
            ->when($request->missing === 'owner', fn ($q) => $q->whereNull('cd.account_owner_id'))
            ->orderByRaw('cd.client_code IS NULL')->orderBy('cd.company_name');
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->get();
        $figures = Accounts::figures($rows->pluck('user_id')->all());
        $countries = DB::table('users as u')->join('countries as co', 'co.id', '=', 'u.country_id')->whereIn('u.id', $rows->pluck('user_id')->all() ?: [0])->pluck('co.nicename', 'u.id');
        $groups = DB::getSchemaBuilder()->hasTable('crm_account_groups') ? DB::table('crm_account_groups')->where('company_id', company()->id)->pluck('name', 'id') : collect();
        $date = fn ($d) => \AppModules\Crm\Services\Sheet::date($d);

        return \AppModules\Crm\Services\Sheet::download('accounts', ['Account ID', 'Client code', 'Account name', 'Parent group', 'Organisation type', 'Industry', 'Services of interest', 'Website', 'Email', 'Phone', 'Country', 'Billing state code',
            'Currency', 'Payment terms', 'GST registration', 'GSTIN', 'PAN', 'VAT / GST number (overseas)', 'Owner', 'Lifecycle', 'Tier', 'Customer since', 'Next review', 'Open pipeline (INR)', 'Revenue this year (INR)'],
            $rows->map(fn ($a) => [Accounts::number($a), $a->client_code, $a->company_name ?: $a->name, $groups[$a->crm_group_id ?? 0] ?? null, Options::label('organisation_type', $a->organisation_type), Options::label('industry', $a->industry),
                implode(', ', array_map(fn ($s) => Options::label('service_line', $s), array_filter(explode(',', (string) $a->services_interest)))), $a->website, $a->email, $a->mobile, $countries[$a->user_id] ?? null, $a->state_code,
                $a->default_currency, Options::label('payment_terms', $a->default_payment_terms), Options::label('gst_registration', $a->gst_registration_type), $a->gst_number, $a->pan_number, $a->overseas_tax_no, $a->owner_name,
                Options::label('lifecycle', $a->lifecycle_status), Options::label('account_tier', $a->account_tier), $date($a->customer_since), $date($a->next_review_date), round($figures[$a->user_id][0], 2), round($figures[$a->user_id][1], 2)])->all(),
            $request->format);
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
        $moved = $request->boolean('move_work') ? Accounts::handOver((int) $account->user_id, (int) $account->account_owner_id ?: null, (int) $values['account_owner_id']) : 0;

        return Reply::success('Account saved.' . ($moved ? ' ' . $moved . ' open item(s) went to the new owner.' : ''));
    }
}
