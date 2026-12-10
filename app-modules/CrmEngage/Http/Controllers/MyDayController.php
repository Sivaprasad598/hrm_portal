<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\CrmAccess;
use AppModules\CrmEngage\Services\MyDay;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> My Day: today's work in one list, with one-click Done / Snooze / Reschedule / Log call. */
class MyDayController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'My Day';

        $this->middleware(function ($request, $next) {
            abort_403(!LeadAccess::canSeeLeads() && !CrmAccess::canSeeAccounts());

            return $next($request);
        });
    }

    public function index()
    {
        $this->day = MyDay::for((int) user()->id);
        $this->tomorrow = MyDay::nextWorkingDay();
        $this->canLeads = LeadAccess::canSeeLeads();

        return view('crmengage::my-day', $this->data);
    }

    /** Move a lead's next follow-up: to the next working day, or to a chosen date. */
    public function snooze(Request $request)
    {
        $lead = Leads::find((int) $request->lead_id);
        abort_if(!$lead, 404);
        abort_403(!LeadAccess::canEdit($lead) || !in_array($lead->status, Leads::OPEN, true));

        $date = $request->filled('date') ? $request->date : MyDay::nextWorkingDay();

        try {
            $date = Carbon::parse($date, company()->timezone)->toDateString();
        } catch (\Throwable $e) {
            return $this->fieldErrors(['date' => 'Give a valid date.']);
        }

        if ($date < now(company()->timezone)->toDateString()) {
            return $this->fieldErrors(['date' => 'The follow-up cannot be in the past.']);
        }

        DB::table('crm_leads')->where('id', $lead->id)->update(['next_action_date' => $date, 'next_action' => $lead->next_action ?: 'Follow up',
            'updated_by' => user()->id, 'updated_at' => now()]);
        Audit::changes('lead', (int) $lead->id, $lead, ['next_action_date' => $date], ['next_action_date'], 'Moved from My Day');

        return Reply::success('Follow-up moved to ' . Carbon::parse($date)->format(company()->date_format) . '.');
    }
}
