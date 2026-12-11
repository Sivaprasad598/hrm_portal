<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Meetings;
use AppModules\CrmEngage\Services\AccountInsights;
use AppModules\CrmEngage\Services\Empanelments;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company 360 (SRS 4.7): one page per account - header (code, owner, lifecycle, tier, currency, GSTIN, health), parent
 * group and sibling accounts, contacts and who reports to whom, open and past leads, meetings, projects, invoices
 * (invoiced / received / outstanding by currency), vendor empanelment, the activity timeline and files.
 * And the parent groups of accounts (SRS 4.1).
 */
class AccountHubController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Company 360';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canSeeAccounts());

            return $next($request);
        });
    }

    public function show(int $client)
    {
        $account = Accounts::find($client);
        abort_if(!$account, 404);
        abort_403(!CrmAccess::canViewAccount($account));

        $this->account = $account;
        $this->pageTitle = ($account->company_name ?: $account->name) . ' · 360';
        $this->canEdit = CrmAccess::canEditAccount($account);
        $this->health = AccountInsights::health($client);
        $this->group = $account->crm_group_id ? DB::table('crm_account_groups')->find($account->crm_group_id) : null;
        $this->siblings = $this->group
            ? DB::table('client_details')->where('crm_group_id', $this->group->id)->where('user_id', '!=', $client)->orderBy('company_name')->get(['user_id', 'company_name', 'client_code', 'lifecycle_status'])
            : collect();
        $this->groups = DB::table('crm_account_groups')->where('company_id', company()->id)->orderBy('name')->get(['id', 'name']);

        $contacts = DB::table('client_contacts')->where('user_id', $client)->orderBy('contact_name')->get();
        $this->contacts = $contacts;
        $this->contactNames = $contacts->pluck('contact_name', 'id');

        $this->openLeads = Leads::query()->where('l.client_id', $client)->whereIn('l.status', Leads::OPEN)->orderBy('l.next_action_date')->get();
        $this->pastLeads = Leads::query()->where('l.client_id', $client)->whereNotIn('l.status', Leads::OPEN)->orderByDesc('l.updated_at')->limit(10)->get();
        $this->meetings = Meetings::for('account', $client);
        $this->activities = Activities::for('account', $client, 30);
        $this->files = Files::for('account', $client);
        $this->empanelments = Empanelments::query()->where('e.client_id', $client)->orderByDesc('e.id')->get();

        $this->projects = Schema::hasTable('projects')
            ? DB::table('projects')->where('client_id', $client)->whereNull('deleted_at')->orderByDesc('start_date')->limit(15)
                ->get(['id', 'project_name', 'project_short_code', 'status', 'start_date', 'deadline'])
            : collect();

        $this->money = collect();

        if (Schema::hasTable('invoices')) {
            $this->money = DB::table('invoices as i')->leftJoin('currencies as c', 'c.id', '=', 'i.currency_id')
                ->where('i.client_id', $client)->whereNotIn('i.status', ['canceled', 'draft'])
                ->groupBy('c.currency_code')
                ->selectRaw('COALESCE(c.currency_code, "INR") as currency, SUM(i.total) as invoiced, SUM(i.total - COALESCE(i.due_amount, 0)) as received, '
                    . 'SUM(COALESCE(i.due_amount, 0)) as outstanding, SUM(CASE WHEN i.due_date < ? AND i.status IN ("unpaid","partial") THEN COALESCE(i.due_amount, 0) ELSE 0 END) as overdue', [now()->toDateString()])
                ->get();
        }

        return view('crmengage::accounts.360', $this->data);
    }

    public function setGroup(Request $request, int $client)
    {
        $account = Accounts::find($client);
        abort_if(!$account, 404);
        abort_403(!CrmAccess::canEditAccount($account));

        $groupId = null;

        if (trim((string) $request->new_group) !== '') {
            $name = mb_substr(trim((string) $request->new_group), 0, 150);
            $groupId = DB::table('crm_account_groups')->where('company_id', company()->id)->where('name', $name)->value('id')
                ?: DB::table('crm_account_groups')->insertGetId(['company_id' => company()->id, 'name' => $name, 'created_by' => user()->id,
                    'created_at' => now(), 'updated_at' => now()]);
        } elseif ($request->filled('group_id')) {
            $groupId = DB::table('crm_account_groups')->where('company_id', company()->id)->where('id', (int) $request->group_id)->value('id');

            if (!$groupId) {
                return $this->fieldErrors(['group_id' => 'Choose a group.']);
            }
        }

        DB::table('client_details')->where('user_id', $client)->update(['crm_group_id' => $groupId, 'updated_at' => now()]);
        Audit::changes('account', $client, ['crm_group_id' => $account->crm_group_id], ['crm_group_id' => $groupId], ['crm_group_id']);

        return Reply::success($groupId ? 'Group set.' : 'Taken out of its group.');
    }

    public function groups(Request $request)
    {
        $this->pageTitle = 'Account groups';
        $this->groups = DB::table('crm_account_groups as g')->where('g.company_id', company()->id)
            ->when($request->search, fn ($q, $s) => $q->where('g.name', 'like', "%$s%"))
            ->leftJoin('client_details as cd', 'cd.crm_group_id', '=', 'g.id')
            ->groupBy('g.id', 'g.name', 'g.notes')->orderBy('g.name')
            ->selectRaw("g.id, g.name, g.notes, COUNT(cd.id) as accounts, GROUP_CONCAT(COALESCE(cd.client_code, cd.company_name) ORDER BY cd.company_name SEPARATOR ', ') as members")
            ->get();
        $this->canEdit = CrmAccess::accounts('edit') !== 'none';

        return view('crmengage::accounts.groups', $this->data);
    }

    public function groupForm(?int $group = null)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        $this->group = $group ? DB::table('crm_account_groups')->where('company_id', company()->id)->where('id', $group)->first() : (object) ['id' => null, 'name' => '', 'notes' => ''];
        abort_if(!$this->group, 404);
        $this->members = $group ? DB::table('client_details')->where('crm_group_id', $group)->orderBy('company_name')->pluck('user_id')->all() : [];
        $this->accounts = Accounts::visible(Accounts::query())->orderBy('cd.company_name')->get(['cd.user_id', 'cd.company_name', 'cd.client_code', 'cd.crm_group_id']);

        return $this->panel('crmengage::accounts.group-form', $group ? 'Edit group' : 'Add group');
    }

    public function saveGroup(Request $request, ?int $group = null)
    {
        abort_403(CrmAccess::accounts('edit') === 'none');
        $name = mb_substr(trim((string) $request->name), 0, 150);

        if ($name === '') {
            return $this->fieldErrors(['name' => 'Name the group (e.g. the parent company).']);
        }

        if (DB::table('crm_account_groups')->where('company_id', company()->id)->where('name', $name)->when($group, fn ($q) => $q->where('id', '!=', $group))->exists()) {
            return $this->fieldErrors(['name' => 'There is a group with this name already.']);
        }

        $values = ['name' => $name, 'notes' => mb_substr(trim((string) $request->notes), 0, 500) ?: null, 'updated_at' => now()];

        if ($group) {
            abort_if(!DB::table('crm_account_groups')->where('company_id', company()->id)->where('id', $group)->exists(), 404);
            DB::table('crm_account_groups')->where('id', $group)->update($values);
        } else {
            $group = (int) DB::table('crm_account_groups')->insertGetId($values + ['company_id' => company()->id, 'created_by' => user()->id, 'created_at' => now()]);
        }

        // members: only accounts this person may see change
        $visible = Accounts::visible(Accounts::query())->pluck('cd.user_id')->map(fn ($i) => (int) $i)->all();
        $chosen = array_values(array_intersect(array_map('intval', (array) $request->members), $visible));
        DB::table('client_details')->where('crm_group_id', $group)->whereIn('user_id', $visible)->whereNotIn('user_id', $chosen ?: [0])->update(['crm_group_id' => null]);
        DB::table('client_details')->whereIn('user_id', $chosen ?: [0])->update(['crm_group_id' => $group]);

        return Reply::success('Group saved.');
    }

    public function deleteGroup(int $group)
    {
        abort_403(CrmAccess::accounts('edit') !== 'all');
        abort_if(!DB::table('crm_account_groups')->where('company_id', company()->id)->where('id', $group)->exists(), 404);
        DB::table('client_details')->where('crm_group_id', $group)->update(['crm_group_id' => null]);
        DB::table('crm_account_groups')->where('id', $group)->delete();

        return Reply::success('Group removed; its accounts stay.');
    }
}
