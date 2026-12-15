<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account health (0-100) and the customer lifecycle rules (SRS 4.6).
 *
 * Health: Recency 30 (last activity within 14 days 30, 30 days 22, 60 days 14, 90 days 6) · Engagement 20
 * (activities in 90 days: 6+ 20, 3+ 14, 1+ 8) · Pipeline 15 (open leads: 2+ 15, 1 10) · Meetings 10 (one held in
 * 180 days) · Business 15 (a project in the last 12 months or still running 15, any project 8) · Payments 10 (no
 * invoice unpaid more than 60 days past due). 70+ Healthy, 40+ Watch, below 40 At risk.
 *
 * Lifecycle (daily, crm:engage-automations): Prospect -> Active at the first project; Active / Reactivated -> Dormant
 * after N months (default 6) with no new or running project (owner told, with a nurture follow-up); Dormant ->
 * Reactivated at a new project; Reactivated -> Active when a project after it is finished; Active -> At risk when
 * an invoice is unpaid more than 60 days past due, and back when it is cleared (only if the system set At risk).
 * Each change is written to the account history with "Automatic:".
 */
class AccountInsights
{
    public const FINISHED = ['finished', 'canceled', 'cancelled'];

    /** @return array{score: int, label: string, parts: array<string, array{0: int, 1: int, 2: string}>} */
    public static function health(int $clientId): array
    {
        $now = now();
        $last = DB::table('crm_activities')->where('client_id', $clientId)->whereNull('deleted_at')->max('happened_at');
        $days = $last ? (int) \Carbon\Carbon::parse($last)->diffInDays($now) : null;
        $recency = $days === null ? 0 : ($days <= 14 ? 30 : ($days <= 30 ? 22 : ($days <= 60 ? 14 : ($days <= 90 ? 6 : 0))));

        $n90 = DB::table('crm_activities')->where('client_id', $clientId)->whereNull('deleted_at')->where('happened_at', '>=', $now->copy()->subDays(90))->count();
        $engagement = $n90 >= 6 ? 20 : ($n90 >= 3 ? 14 : ($n90 >= 1 ? 8 : 0));

        $openLeads = DB::table('crm_leads')->where('client_id', $clientId)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)->count();
        $pipeline = $openLeads >= 2 ? 15 : ($openLeads === 1 ? 10 : 0);

        $met = DB::table('crm_meetings')->where('client_id', $clientId)->where('status', 'done')->where('starts_at', '>=', $now->copy()->subDays(180))->exists();

        [$recent, $any] = self::projects($clientId);
        $business = $recent ? 15 : ($any ? 8 : 0);

        $overdue = self::overdueInvoices($clientId);

        $parts = [
            'recency' => [$recency, 30, $days === null ? __('No activity logged yet') : ($days === 0 ? __('Last activity today') : __('Last activity :v1 day(s) ago', ['v1' => $days]))],
            'engagement' => [$engagement, 20, $n90 === 1 ? __('1 activity in 90 days') : __(':v1 activities in 90 days', ['v1' => $n90])],
            'pipeline' => [$pipeline, 15, __(':v1 open lead(s)', ['v1' => $openLeads])],
            'meetings' => [$met ? 10 : 0, 10, $met ? __('A meeting held in the last 6 months') : __('No meeting in 6 months')],
            'business' => [$business, 15, $recent ? __('A project in the last 12 months') : ($any ? __('Older projects only') : __('No project yet'))],
            'payments' => [$overdue ? 0 : 10, 10, $overdue ? __(':v1 invoice(s) unpaid 60+ days past due', ['v1' => $overdue]) : __('No long-overdue invoice')],
        ];
        $score = array_sum(array_map(fn ($p) => $p[0], $parts));
        // a prospect has no relationship to lose yet: a low score is "Cold", not "At risk" (that is a customer's lifecycle)
        $prospect = DB::table('client_details')->where('user_id', $clientId)->value('lifecycle_status') === 'prospect';

        return ['score' => $score, 'label' => $score >= 70 ? 'Healthy' : ($score >= 40 ? 'Watch' : ($prospect ? 'Cold' : 'At risk')), 'parts' => $parts];
    }

    /** Health of many accounts at once is costly; the list shows it for the page shown only. */
    public static function healthMany(array $clientIds): array
    {
        $out = [];

        foreach ($clientIds as $id) {
            $out[(int) $id] = self::health((int) $id);
        }

        return $out;
    }

    /** @return array{0: bool, 1: bool} a project in the last 12 months or running; any project at all */
    public static function projects(int $clientId): array
    {
        if (!Schema::hasTable('projects')) {
            return [false, false];
        }

        $q = DB::table('projects')->where('client_id', $clientId)->whereNull('deleted_at');
        $any = (clone $q)->exists();
        $recent = $any && (clone $q)->where(fn ($w) => $w->where('created_at', '>=', now()->subMonths(12))
            ->orWhereNotIn(DB::raw('LOWER(status)'), self::FINISHED))->exists();

        return [$recent, $any];
    }

    public static function overdueInvoices(int $clientId): int
    {
        if (!Schema::hasTable('invoices')) {
            return 0;
        }

        $days = (int) CrmSettings::get('lifecycle.at_risk_overdue_days', 60);

        return DB::table('invoices')->where('client_id', $clientId)->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')->where('due_date', '<', now()->subDays($days)->toDateString())->count();
    }

    /** Apply the lifecycle rules to every account of a company. @return int changes made */
    public static function runLifecycle(int $companyId): int
    {
        if (!Schema::hasColumn('client_details', 'lifecycle_status')) {
            return 0;
        }

        $months = max(1, (int) CrmSettings::get('lifecycle.dormant_months', 6, $companyId));
        $changes = 0;
        $hasProjects = Schema::hasTable('projects');

        foreach (DB::table('client_details')->where('company_id', $companyId)->get(['id', 'user_id', 'company_name', 'lifecycle_status', 'customer_since', 'account_owner_id']) as $a) {
            $client = (int) $a->user_id;
            $status = $a->lifecycle_status ?: 'prospect';
            $projects = $hasProjects ? DB::table('projects')->where('client_id', $client)->whereNull('deleted_at') : null;
            $first = $projects ? (clone $projects)->min('created_at') : null;
            $recentOrRunning = $projects && (clone $projects)->where(fn ($w) => $w->where('created_at', '>=', now()->subMonths($months))
                ->orWhereNotIn(DB::raw('LOWER(status)'), self::FINISHED))->exists();
            $lastChange = DB::table('crm_audits')->where('subject_type', 'account')->where('subject_id', $client)->where('field', 'lifecycle_status')
                ->orderByDesc('id')->first(['created_at', 'note']);
            $since = $lastChange ? $lastChange->created_at : null;
            $overdue = self::overdueInvoices($client) > 0;
            $to = null;
            $why = '';

            if ($status === 'prospect' && $first) {
                [$to, $why] = ['active', 'first project'];
            } elseif (in_array($status, ['active', 'reactivated'], true) && $first && !$recentOrRunning) {
                [$to, $why] = ['dormant', "no new or running project for $months months"];
            } elseif ($status === 'dormant' && $projects && $since && (clone $projects)->where('created_at', '>', $since)->exists()) {
                [$to, $why] = ['reactivated', 'a new project'];
            } elseif ($status === 'reactivated' && $projects && $since
                && (clone $projects)->where('created_at', '>', $since)->whereIn(DB::raw('LOWER(status)'), ['finished'])->exists()) {
                [$to, $why] = ['active', 'a project delivered after reactivation'];
            }

            if (!$to && $overdue && in_array($status, ['active', 'reactivated'], true)) {
                [$to, $why] = ['at_risk', 'an invoice unpaid 60+ days past due'];
            } elseif (!$to && !$overdue && $status === 'at_risk' && $lastChange && str_starts_with((string) $lastChange->note, 'Automatic')) {
                [$to, $why] = ['active', 'the overdue invoice is cleared'];
            }

            if (!$to || $to === $status) {
                continue;
            }

            $update = ['lifecycle_status' => $to, 'updated_at' => now()];

            if ($to === 'active' && !$a->customer_since && $first) {
                $update['customer_since'] = substr((string) $first, 0, 10);
            }

            DB::table('client_details')->where('id', $a->id)->update($update);
            DB::table('crm_audits')->insert(['company_id' => $companyId, 'subject_type' => 'account', 'subject_id' => $client, 'field' => 'lifecycle_status',
                'old_value' => $status, 'new_value' => $to, 'note' => 'Automatic: ' . $why, 'user_id' => null, 'created_at' => now()]);
            $changes++;

            if ($a->account_owner_id && in_array($to, ['dormant', 'at_risk'], true)) {
                Notices::send([(int) $a->account_owner_id], 'account_lifecycle', ($to === 'dormant' ? 'Dormant: ' : 'At risk: ') . ($a->company_name ?: 'an account'),
                    $to === 'dormant' ? "No new or running project for $months months - plan a nurture follow-up." : 'An invoice is unpaid 60+ days past due.',
                    route('crm.accounts.show', $client));
            }
        }

        return $changes;
    }
}
