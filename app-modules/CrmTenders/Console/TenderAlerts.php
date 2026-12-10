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
}
