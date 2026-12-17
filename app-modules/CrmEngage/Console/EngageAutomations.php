<?php

namespace AppModules\CrmEngage\Console;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\AccountInsights;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM automations (SRS 3.12, 4.6, 4.9), hourly; each notice at most once (crm_notices_sent):
 *  - expected decision date passed on an open lead: ask the owner to update the date or close the lead (once per date);
 *  - preferred meeting date set: a planned meeting at 11:00 that day for the owner, unless one is already planned (once);
 *  - follow-up stale (overdue by the stale days, default 3): tell the owner's manager (reporting to; else Sales Managers),
 *    once a week per lead;
 *  - vendor empanelment: renewal reminder date reached (renewal marked Due, BD owner told), certificate expiring within
 *    the reminder days (BD owner told, once per expiry date);
 *  - account lifecycle rules, once a day after 6:00 (AccountInsights::runLifecycle).
 */
class EngageAutomations extends Command
{
    protected $signature = 'crm:engage-automations {--now : run every part now (ignore the 6:00 start of the lifecycle run)}';

    protected $description = 'CRM: lead and vendor-empanelment automations, account lifecycle';

    public function handle(): int
    {
        $n = ['decision' => 0, 'meetings' => 0, 'stale' => 0, 'renewals' => 0, 'certificates' => 0, 'reviews' => 0, 'lifecycle' => 0];

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $tz = $company->timezone ?: config('app.timezone');
            $local = now($tz);
            $today = $local->toDateString();
            $open = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', Leads::OPEN);

            // decision date passed
            foreach ((clone $open)->whereNotNull('expected_decision_date')->where('expected_decision_date', '<', $today)->whereNotNull('owner_id')
                ->get(['id', 'number', 'company_name', 'owner_id', 'expected_decision_date']) as $l) {
                $n['decision'] += (int) Notices::once((int) $l->owner_id, 'lead_decision_passed', (string) $l->id, 'Decision date passed: ' . $l->number,
                    $l->company_name . ' expected to decide by ' . Carbon::parse($l->expected_decision_date)->format('d M') . ' - update the date or close the lead.',
                    route('crm.leads.show', $l->id), (string) $l->expected_decision_date);
            }

            // preferred meeting date -> a planned meeting for the owner
            foreach ((clone $open)->whereNotNull('preferred_meeting_date')->where('preferred_meeting_date', '>=', $today)->whereNotNull('owner_id')
                ->get(['id', 'number', 'company_name', 'owner_id', 'client_id', 'preferred_meeting_date']) as $l) {
                $day = (string) $l->preferred_meeting_date;
                $start = Carbon::parse($day . ' 11:00', $tz);
                $exists = DB::table('crm_meetings')->where('subject_type', 'lead')->where('subject_id', $l->id)->where('status', 'planned')
                    ->whereBetween('starts_at', [Carbon::parse($day, $tz)->startOfDay()->utc(), Carbon::parse($day, $tz)->endOfDay()->utc()])->exists();
                $first = DB::table('crm_notices_sent')->insertOrIgnore(['user_id' => (int) $l->owner_id, 'kind' => 'lead_auto_meeting', 'ref' => $l->id . ':' . $day,
                    'day' => $day, 'created_at' => now()]);

                if ($exists || !$first) {
                    continue;
                }

                $meetingId = DB::table('crm_meetings')->insertGetId(['company_id' => $cid, 'subject_type' => 'lead', 'subject_id' => $l->id, 'client_id' => $l->client_id,
                    'title' => 'Meeting: ' . $l->company_name, 'mode' => 'online', 'starts_at' => $start->copy()->utc(), 'ends_at' => $start->copy()->addMinutes(30)->utc(),
                    'agenda' => 'The client prefers to meet on this day - set the time and link.', 'status' => 'planned',
                    'organiser_id' => $l->owner_id, 'created_by' => null, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('crm_audits')->insert(['company_id' => $cid, 'subject_type' => 'lead', 'subject_id' => $l->id, 'field' => 'meeting_scheduled',
                    'old_value' => null, 'new_value' => null, 'note' => 'Automatic: preferred meeting date ' . $start->format('d-m-Y') . ' (meeting #' . $meetingId . ')',
                    'user_id' => null, 'created_at' => now()]);
                Notices::send([(int) $l->owner_id], 'lead_auto_meeting', 'Meeting placed: ' . $l->number,
                    $l->company_name . ' prefers ' . $start->format('d M') . ' - a meeting is in your calendar at 11:00; set the time and link.', route('crm.leads.show', $l->id) . '?tab=meetings');
                $n['meetings']++;
            }

            // stale follow-ups -> the owner's manager, once a week per lead
            $staleDays = (int) CrmSettings::get('followup_stale_days', 3, $cid);
            $week = $local->copy()->startOfWeek()->toDateString();
            $managers = Notices::roleHolders('bd_master', $cid);

            foreach ((clone $open)->whereNotNull('owner_id')->where('next_action_date', '<=', $local->copy()->subDays($staleDays)->toDateString())
                ->get(['id', 'number', 'company_name', 'owner_id', 'next_action_date']) as $l) {
                $boss = (int) DB::table('employee_details')->where('user_id', $l->owner_id)->value('reporting_to');
                $to = $boss && $boss !== (int) $l->owner_id ? [$boss] : array_diff($managers, [(int) $l->owner_id]);
                $owner = DB::table('users')->where('id', $l->owner_id)->value('name');

                foreach ($to as $m) {
                    $n['stale'] += (int) Notices::once((int) $m, 'lead_stale_manager', (string) $l->id, 'Stale lead: ' . $l->number,
                        $l->company_name . ' - ' . $owner . "'s follow-up was due " . Carbon::parse($l->next_action_date)->format('d M') . '.', route('crm.leads.show', $l->id), $week);
                }
            }

            // vendor empanelment
            if (Schema::hasTable('crm_empanelments')) {
                $days = (int) CrmSettings::get('empanelment.reminder_days', 30, $cid);
                $emp = DB::table('crm_empanelments as e')->join('client_details as cd', 'cd.user_id', '=', 'e.client_id')
                    ->where('e.company_id', $cid)->whereNull('e.deleted_at');

                foreach ((clone $emp)->whereNotNull('e.renewal_reminder')->where('e.renewal_reminder', '<=', $today)->where('e.renewal_status', 'not_due')
                    ->get(['e.id', 'e.bd_owner_id', 'e.renewal_due', 'cd.company_name']) as $r) {
                    DB::table('crm_empanelments')->where('id', $r->id)->update(['renewal_status' => 'due', 'updated_at' => now()]);
                    DB::table('crm_empanelment_progress')->insert(['empanelment_id' => $r->id, 'status' => DB::table('crm_empanelments')->where('id', $r->id)->value('status'),
                        'action_taken' => 'Automatic: renewal reminder date reached - renewal marked Due', 'created_at' => now()]);

                    if ($r->bd_owner_id) {
                        Notices::send([(int) $r->bd_owner_id], 'empanelment_renewal', 'Renewal due: ' . $r->company_name,
                            'The vendor registration renews ' . ($r->renewal_due ? 'on ' . Carbon::parse($r->renewal_due)->format('d M Y') : 'soon') . '.', route('crm.empanelment.show', $r->id));
                    }

                    $n['renewals']++;
                }

                foreach ((clone $emp)->whereNotNull('e.certificate_expiry')->whereBetween('e.certificate_expiry', [$today, $local->copy()->addDays($days)->toDateString()])
                    ->whereNotNull('e.bd_owner_id')->get(['e.id', 'e.bd_owner_id', 'e.certificate_expiry', 'cd.company_name']) as $r) {
                    $n['certificates'] += (int) Notices::once((int) $r->bd_owner_id, 'empanelment_certificate', (string) $r->id, 'Certificate expiring: ' . $r->company_name,
                        'The vendor certificate expires on ' . Carbon::parse($r->certificate_expiry)->format('d M Y') . ' - start the renewal.',
                        route('crm.empanelment.show', $r->id), (string) $r->certificate_expiry);
                }
            }

            // account reviews: an active customer without a date gets one; the owner is told once when it is reached
            DB::table('client_details')->where('company_id', $cid)->where('lifecycle_status', 'active')->whereNull('next_review_date')
                ->update(['next_review_date' => $local->copy()->addDays(\AppModules\Crm\Services\Accounts::REVIEW_DAYS)->toDateString()]);
            foreach (DB::table('client_details')->where('company_id', $cid)->where('next_review_date', '<=', $today)->whereNotNull('account_owner_id')->get(['user_id', 'company_name', 'account_owner_id', 'next_review_date']) as $a) {
                $n['reviews'] += (int) Notices::once((int) $a->account_owner_id, 'account_review', (string) $a->user_id, 'Account review due: ' . $a->company_name,
                    'Go through the account with the client, then log an "Account review" activity on it.', route('crm.accounts.show', $a->user_id) . '?tab=activities', (string) $a->next_review_date);
            }

            // account lifecycle, once a day from 6:00
            if ($this->option('now') || $local->hour >= 6) {
                $first = DB::table('crm_notices_sent')->insertOrIgnore(['user_id' => 0, 'kind' => 'lifecycle_run', 'ref' => (string) $cid, 'day' => $today, 'created_at' => now()]);

                if ($first || $this->option('now')) {
                    $n['lifecycle'] += AccountInsights::runLifecycle($cid);
                }
            }
        }

        $this->info('CRM automations: ' . collect($n)->map(fn ($v, $k) => "$k $v")->implode(', '));

        return self::SUCCESS;
    }
}
