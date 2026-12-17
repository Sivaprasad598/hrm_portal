<?php

namespace AppModules\CrmTenders\Console;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmTenders\Services\Tenders;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tender alerts (SRS 3.12, D18), hourly; each at most once a day per person and tender (crm_notices_sent):
 *  - deadline within the alert days (default 3) and not yet Submitted - or already passed - to the bid owner and the
 *    Sales Managers, in the bell and by email (CRM setting tender.alert_email; mail goes through the portal's mail
 *    settings, so nothing leaves where sending is switched off);
 *  - a Go/No-Go waiting more than a day - a reminder to the approvers.
 */
class TenderAlerts extends Command
{
    protected $signature = 'crm:tender-alerts';

    protected $description = 'CRM: tender deadline alerts and Go/No-Go reminders';

    public function handle(): int
    {
        $sent = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $tz = $company->timezone ?: config('app.timezone');
            $today = now($tz)->toDateString();
            $days = max(1, (int) CrmSettings::get('tender.alert_days', 3, $cid));
            $email = CrmSettings::get('tender.alert_email', '1', $cid) === '1';
            $managers = Notices::roleHolders('bd_master', $cid);

            $due = DB::table('crm_tenders')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', Tenders::PRE_SUBMISSION)
                ->where('deadline_at', '<=', now()->addDays($days))->get(['id', 'number', 'title', 'deadline_at', 'bid_owner_id', 'status']);

            foreach ($due as $t) {
                $deadline = Carbon::parse($t->deadline_at)->timezone($tz);
                $late = $deadline->isPast();
                $title = ($late ? 'Deadline passed: ' : 'Tender due ' . $deadline->format('d M, H:i') . ': ') . $t->number;
                $text = $t->title . ' - ' . (Tenders::STATUSES[$t->status][0] ?? $t->status) . ', not yet submitted.';
                $url = route('crm.tenders.show', $t->id);

                foreach (array_unique(array_filter(array_merge([(int) $t->bid_owner_id], $managers))) as $userId) {
                    if (!Notices::once((int) $userId, 'tender_deadline', (string) $t->id, $title, $text, $url, $today)) {
                        continue;
                    }

                    $sent++;

                    if ($email && ($to = DB::table('users')->where('id', $userId)->where('status', 'active')->value('email'))) {
                        try {
                            \Illuminate\Support\Facades\Mail::raw($text . "\n\nOpen: " . $url, fn ($m) => $m->to($to)->subject($title));
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('Tender alert email not sent: ' . $e->getMessage());
                        }
                    }
                }
            }

            $sent += $this->addOns($cid, $tz, $today, $managers);

            // Go/No-Go waiting more than a day: remind the approvers
            $waiting = DB::table('crm_approvals as a')->join('crm_tenders as t', 't.id', '=', 'a.subject_id')
                ->where('a.company_id', $cid)->where('a.kind', 'tender_go')->where('a.subject_type', 'tender')->where('a.status', 'pending')
                ->where('a.requested_at', '<', now()->subDay())->whereNull('t.deleted_at')
                ->get(['a.approver_role', 'a.approver_id', 't.id', 't.number', 't.title', 't.deadline_at']);

            foreach ($waiting as $w) {
                $who = $w->approver_id ? [(int) $w->approver_id] : Notices::roleHolders((string) $w->approver_role, $cid);

                foreach ($who as $userId) {
                    $sent += (int) Notices::once((int) $userId, 'tender_go_waiting', (string) $w->id, 'Go/No-Go waiting: ' . $w->number,
                        $w->title . ' - deadline ' . Carbon::parse($w->deadline_at)->timezone($tz)->format('d M, H:i'), route('crm.tenders.show', $w->id), $today);
                }
            }
        }

        $this->info("Tender alerts sent: $sent");

        return self::SUCCESS;
    }

    /**
     * The add-on reminders, each once per day / record (crm_notices_sent):
     *  - pre-bid meeting tomorrow (the meeting itself reminds 15 minutes before) - bid owner;
     *  - library document expiring within tender.doc_expiry_days (30) or expired - Sales Managers and whoever uploaded it;
     *  - EMD / bid security refund due and not back - bid owner and the CFO;
     *  - bid validity ending within tender.validity_alert_days (15) while the result is awaited - bid owner;
     *  - bid team tasks due today or overdue - the person it is for.
     */
    protected function addOns(int $cid, string $tz, string $today, array $managers): int
    {
        $sent = 0;
        $local = now($tz);
        $tenders = fn () => DB::table('crm_tenders')->where('company_id', $cid)->whereNull('deleted_at');

        if (\Illuminate\Support\Facades\Schema::hasColumn('crm_tenders', 'bid_validity_until')) {
            foreach ($tenders()->whereIn('status', Tenders::PRE_SUBMISSION)->whereNotNull('prebid_at')
                ->whereBetween('prebid_at', [$local->copy()->addDay()->startOfDay()->utc(), $local->copy()->addDay()->endOfDay()->utc()])->whereNotNull('bid_owner_id')
                ->get(['id', 'number', 'title', 'prebid_at', 'bid_owner_id']) as $t) {
                $sent += (int) Notices::once((int) $t->bid_owner_id, 'tender_prebid', (string) $t->id, 'Pre-bid tomorrow: ' . $t->number,
                    $t->title . ' - ' . Carbon::parse($t->prebid_at)->timezone($tz)->format('d M, H:i') . '. Prepare the queries.', route('crm.tenders.show', $t->id) . '?tab=amendments', $today);
            }

            $days = (int) CrmSettings::get('tender.validity_alert_days', 15, $cid);

            foreach ($tenders()->whereIn('status', ['submitted', 'under_evaluation', 'clarification', 'qualified', 'financial_bid'])->whereNotNull('bid_validity_until')
                ->where('bid_validity_until', '<=', $local->copy()->addDays($days)->toDateString())->whereNotNull('bid_owner_id')
                ->get(['id', 'number', 'title', 'bid_validity_until', 'bid_owner_id']) as $t) {
                $sent += (int) Notices::once((int) $t->bid_owner_id, 'tender_validity', (string) $t->id, 'Bid validity ends ' . Carbon::parse($t->bid_validity_until)->format('d M') . ': ' . $t->number,
                    $t->title . ' - still awaiting the result; ask the authority or extend the validity.', route('crm.tenders.show', $t->id), (string) $t->bid_validity_until);
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('crm_company_documents')) {
            $docDays = (int) CrmSettings::get('tender.doc_expiry_days', 30, $cid);

            foreach (DB::table('crm_company_documents')->where('company_id', $cid)->where('is_active', 1)->whereNotNull('expires_on')
                ->where('expires_on', '<=', $local->copy()->addDays($docDays)->toDateString())->get(['id', 'name', 'expires_on', 'uploaded_by']) as $d) {
                $past = $d->expires_on < $today;

                foreach (array_unique(array_filter(array_merge($managers, [(int) $d->uploaded_by]))) as $userId) {
                    $sent += (int) Notices::once((int) $userId, 'tender_doc_expiry', (string) $d->id, ($past ? 'Expired: ' : 'Expires ' . Carbon::parse($d->expires_on)->format('d M') . ': ') . $d->name,
                        'Company document in the tender library - upload the renewed one before the next bid.', route('crm.tenders.library'), $past ? $today : (string) $d->expires_on);
                }
            }

            $cfo = Notices::roleHolders('cfo', $cid);

            foreach (DB::table('crm_tender_securities as s')->join('crm_tenders as t', 't.id', '=', 's.tender_id')->where('t.company_id', $cid)->whereNull('t.deleted_at')
                ->whereIn('s.status', ['held', 'refund_requested'])->whereNotNull('s.refund_due')->where('s.refund_due', '<=', $today)
                ->get(['s.id', 's.amount', 's.kind', 't.id as tender_id', 't.number', 't.title', 't.bid_owner_id']) as $s) {
                foreach (array_unique(array_filter(array_merge([(int) $s->bid_owner_id], $cfo))) as $userId) {
                    $sent += (int) Notices::once((int) $userId, 'tender_refund_due', (string) $s->id, 'EMD refund due: ' . $s->number,
                        $s->title . ($s->amount !== null ? ' - ' . \AppModules\Crm\Support\Money::num((float) $s->amount) : '') . ' is still with the client.', route('crm.tenders.show', $s->tender_id) . '?tab=emd', $today);
                }
            }

            foreach (DB::table('crm_tender_tasks as k')->join('crm_tenders as t', 't.id', '=', 'k.tender_id')->where('t.company_id', $cid)->whereNull('t.deleted_at')
                ->where('k.status', 'open')->whereNotNull('k.assignee_id')->whereNotNull('k.due_date')->where('k.due_date', '<=', $today)
                ->get(['k.id', 'k.title', 'k.due_date', 'k.assignee_id', 't.id as tender_id', 't.number']) as $k) {
                $sent += (int) Notices::once((int) $k->assignee_id, 'tender_task_due', (string) $k->id, ($k->due_date < $today ? 'Overdue: ' : 'Due today: ') . $k->title,
                    'Bid task on ' . $k->number, route('crm.tenders.show', $k->tender_id) . '?tab=team', $today);
            }
        }

        return $sent;
    }
}
