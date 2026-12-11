<?php

namespace AppModules\CrmOpportunities\Console;

use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\CrmOpportunities\Services\Quotes;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Opportunity and quote alerts (SRS 5.17), daily; in the bell, each at most once a day per person and record:
 *  - stale deal: an open opportunity with no activity or change for opportunity.stale_days (14), or its next step overdue,
 *    to the owner and the follow-up owner;
 *  - a quote's validity ending within quote.reminder_days (5), to the preparer and the owner;
 *  - approved / sent quotes past their validity become Expired;
 *  - a technical review pending more than 2 days, to the reviewer;
 *  - a quote approval waiting more than a day, to the approvers.
 */
class OpportunityAlerts extends Command
{
    protected $signature = 'crm:opportunity-alerts';

    protected $description = 'CRM: stale deals, quote validity reminders and expiry, pending reviews and approvals';

    public function handle(): int
    {
        $sent = 0;
        $expired = 0;

        foreach (DB::table('companies')->get(['id', 'timezone']) as $company) {
            $cid = (int) $company->id;
            $tz = $company->timezone ?: config('app.timezone');
            $today = now($tz)->toDateString();
            $staleDays = max(1, (int) CrmSettings::get('opportunity.stale_days', 14, $cid));
            $cutoff = now()->subDays($staleDays);

            $expired += Quotes::expire($cid);

            // stale / overdue deals
            $open = DB::table('crm_opportunities')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('stage', Opportunities::OPEN)
                ->get(['id', 'number', 'name', 'owner_id', 'followup_owner_id', 'next_step', 'next_step_date', 'updated_at']);
            $touched = DB::table('crm_activities')->where('subject_type', 'opportunity')->whereIn('subject_id', $open->pluck('id')->all() ?: [0])
                ->groupBy('subject_id')->selectRaw('subject_id, max(created_at) as at')->pluck('at', 'subject_id')->all();

            foreach ($open as $o) {
                $last = max((string) ($touched[$o->id] ?? ''), (string) $o->updated_at);
                $overdue = $o->next_step_date && $o->next_step_date < $today;
                $stale = $last && Carbon::parse($last)->lt($cutoff);

                if (!$overdue && !$stale) {
                    continue;
                }

                $text = $o->name . ' - ' . ($overdue ? 'next step "' . $o->next_step . '" was due ' . Carbon::parse($o->next_step_date)->format('d M') : '')
                    . ($overdue && $stale ? '; ' : '') . ($stale ? 'no activity for ' . $staleDays . '+ days' : '') . '.';

                foreach (array_unique(array_filter([(int) $o->owner_id, (int) $o->followup_owner_id])) as $userId) {
                    $sent += (int) Notices::once($userId, 'opp_stale', (string) $o->id, 'Deal needs attention: ' . $o->number, $text,
                        route('crm.opportunities.show', $o->id), $today);
                }
            }

            // quote validity ending soon
            $days = max(1, (int) CrmSettings::get('quote.reminder_days', 5, $cid));
            $ending = DB::table('crm_quotes as q')->join('crm_opportunities as o', 'o.id', '=', 'q.opportunity_id')
                ->where('q.company_id', $cid)->whereNull('q.deleted_at')->where('q.is_latest', 1)->whereIn('q.status', ['approved', 'sent'])
                ->whereBetween('q.validity_date', [$today, now($tz)->addDays($days)->toDateString()])
                ->get(['q.id', 'q.number', 'q.validity_date', 'q.prepared_by', 'o.owner_id', 'o.name']);

            foreach ($ending as $q) {
                foreach (array_unique(array_filter([(int) $q->prepared_by, (int) $q->owner_id])) as $userId) {
                    $sent += (int) Notices::once($userId, 'quote_validity', (string) $q->id, 'Quote validity ends ' . Carbon::parse($q->validity_date)->format('d M') . ': ' . $q->number,
                        $q->name . ' - follow up, extend or revise.', route('crm.quotes.show', $q->id), $today);
                }
            }

            // technical reviews pending more than 2 days
            $reviews = DB::table('crm_technical_reviews as r')->join('crm_opportunities as o', 'o.id', '=', 'r.opportunity_id')
                ->where('r.company_id', $cid)->where('r.status', 'pending')->where('r.created_at', '<', now()->subDays(2))->whereNull('o.deleted_at')
                ->whereIn('o.stage', Opportunities::OPEN)->get(['r.id', 'r.reviewer_id', 'o.id as opp_id', 'o.number', 'o.name']);

            foreach ($reviews as $r) {
                if ($r->reviewer_id) {
                    $sent += (int) Notices::once((int) $r->reviewer_id, 'opp_review_waiting', (string) $r->id, 'Technical review waiting: ' . $r->number,
                        $r->name, route('crm.opportunities.show', $r->opp_id) . '?tab=review', $today);
                }
            }

            // quote approvals waiting more than a day
            $waiting = DB::table('crm_approvals as a')->join('crm_quotes as q', 'q.id', '=', 'a.subject_id')
                ->where('a.company_id', $cid)->where('a.kind', 'quote')->where('a.subject_type', 'quote')->where('a.status', 'pending')
                ->where('a.requested_at', '<', now()->subDay())->whereNull('q.deleted_at')->get(['a.approver_role', 'a.approver_id', 'q.id', 'q.number', 'q.approval_reasons']);

            foreach ($waiting as $w) {
                $who = $w->approver_id ? [(int) $w->approver_id] : Notices::roleHolders((string) $w->approver_role, $cid);

                foreach ($who as $userId) {
                    $sent += (int) Notices::once((int) $userId, 'quote_approval_waiting', (string) $w->id, 'Quote approval waiting: ' . $w->number,
                        (string) $w->approval_reasons, route('crm.quotes.show', $w->id), $today);
                }
            }
        }

        $this->info($sent . ' alert(s), ' . $expired . ' quote(s) expired.');

        return self::SUCCESS;
    }
}
