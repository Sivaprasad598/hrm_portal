<?php

namespace AppModules\CrmLeads\Console;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lead reminders in the bell (after the leads branch's send-auto-followup-reminder; never e-mail). From 9:00 company
 * time, once a day per person:
 *  - owners: their follow-ups due today and overdue (stale ones named);
 *  - a sales person: hand-offs waiting for them past the acceptance time;
 *  - Sales Managers: hand-offs past their time, and qualified leads waiting in the Sales Manager queue.
 * Runs hourly from the scheduler; crm_notices_sent keeps it to once a day.
 */
class LeadReminders extends Command
{
    protected $signature = 'crm:lead-reminders {--now : ignore the 9:00 start (for a manual run)}';

    protected $description = 'CRM: daily lead follow-up and hand-off reminders in the bell';

    public function handle(): int
    {
        $sent = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $tz = $company->timezone ?: config('app.timezone');
            $local = now($tz);

            if (!$this->option('now') && $local->hour < 9) {
                continue;
            }

            $today = $local->toDateString();
            $stale = (int) CrmSettings::get('followup_stale_days', 3, (int) $company->id);
            $open = ['new', 'researching', 'contacted', 'qualified', 'nurture', 'returned'];
            $url = route('crm.leads.index');

            $byOwner = DB::table('crm_leads')->where('company_id', $company->id)->whereNull('deleted_at')->whereIn('status', $open)
                ->whereNotNull('owner_id')->where('next_action_date', '<=', $today)->get(['id', 'owner_id', 'number', 'company_name', 'next_action', 'next_action_date'])
                ->groupBy('owner_id');

            // the CRM daily digest (crm:daily-digest) carries the follow-ups while it is on
            if (class_exists(\AppModules\CrmEngage\Console\DailyDigest::class) && CrmSettings::get('digest.enabled', '0', (int) $company->id) === '1') {
                $byOwner = collect();
            }

            foreach ($byOwner as $owner => $leads) {
                $todayN = $leads->where('next_action_date', $today)->count();
                $late = $leads->where('next_action_date', '<', $today);
                $staleN = $late->filter(fn ($l) => \Carbon\Carbon::parse($l->next_action_date)->diffInDays($local->copy()->startOfDay()) >= $stale)->count();
                $first = $leads->sortBy('next_action_date')->first();
                $title = 'Follow-ups: ' . $todayN . ' today' . ($late->count() ? ', ' . $late->count() . ' overdue' : '');
                $text = $first->number . ' ' . $first->company_name . ': ' . $first->next_action . ($staleN ? " · $staleN stale" : '');
                $sent += (int) Notices::once((int) $owner, 'lead_followups', 'digest', $title, $text, $url . '?status=open&due=' . ($late->count() ? 'overdue' : 'today'), $today);
            }

            $managers = Notices::roleHolders('bd_master', (int) $company->id);
            $late = DB::table('crm_leads')->where('company_id', $company->id)->whereNull('deleted_at')->where('status', 'qualified')
                ->where('handoff_status', 'pending')->whereNotNull('handoff_due_at')->where('handoff_due_at', '<', now())->get(['id', 'number', 'company_name', 'handoff_to_id']);

            foreach ($late as $l) {
                $show = route('crm.leads.show', $l->id);

                if ($l->handoff_to_id) {
                    $sent += (int) Notices::once((int) $l->handoff_to_id, 'lead_handoff_late', (string) $l->id, 'Waiting for you: ' . $l->number,
                        $l->company_name . ' - accept or reject the hand-off (past its time).', $show, $today);
                }

                foreach ($managers as $m) {
                    $sent += (int) Notices::once($m, 'lead_handoff_late', (string) $l->id, 'Hand-off not answered: ' . $l->number,
                        $l->company_name . ($l->handoff_to_id ? ' - with ' . DB::table('users')->where('id', $l->handoff_to_id)->value('name') : ' - in the Sales Manager queue'), $show, $today);
                }
            }

            $queue = DB::table('crm_leads')->where('company_id', $company->id)->whereNull('deleted_at')->where('status', 'qualified')
                ->where('handoff_status', 'pending')->whereNull('handoff_to_id')->count();

            if ($queue) {
                foreach ($managers as $m) {
                    $sent += (int) Notices::once($m, 'lead_queue', 'queue', 'Sales Manager queue: ' . $queue . ' lead(s)',
                        'Qualified leads waiting for a sales owner.', $url . '?status=all&queue=unassigned', $today);
                }
            }
        }

        $this->info("Lead reminders sent: $sent");

        return self::SUCCESS;
    }
}
