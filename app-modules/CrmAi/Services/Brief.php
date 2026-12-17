<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Activities;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * "Brief me" on a lead, an opportunity or an account: where it stands, what to watch, what to do next, talking points.
 * facts() reads the records (with the person's own access: unpaid invoices only for those who see invoices); signals()
 * are the warnings found by rules (no contact for long, next step overdue, quote validity ending, money overdue...).
 * With AI the brief is written from those facts (kept for 12 hours while the facts stay the same); without, the facts
 * and the rule warnings are the brief.
 */
class Brief
{
    public const TYPES = ['lead', 'opportunity', 'account'];

    /** @return array{title: string, facts: array<string, string>, lists: array<string, string[]>, signals: string[], next: ?string, back: string} */
    public static function facts(string $type, object $r): array
    {
        $tz = company()->timezone;
        $today = now($tz)->startOfDay();
        $fmt = company()->date_format;
        $d = fn ($v) => $v ? Carbon::parse($v)->format($fmt) : null;
        $money = fn ($v, $cur = null) => $v !== null && $v !== '' ? trim(($cur ?: '') . ' ' . number_format((float) $v, 0)) : null;
        $ago = fn ($v) => $v ? (int) Carbon::parse($v)->timezone($tz)->startOfDay()->diffInDays($today) : null;
        $signals = [];
        $lists = [];
        $next = null;

        if ($type === 'lead') {
            $acts = Activities::for('lead', (int) $r->id, 6);
            $last = $acts->first()?->happened_at;
            $facts = [
                'Company' => $r->company_name, 'Contact' => trim(Leads::name($r) . ($r->title ? ', ' . $r->title : '')),
                'Status' => Leads::STATUSES[$r->status][0] ?? $r->status, 'Fit score' => (string) $r->fit_score,
                'Service line' => Leads::lines()[$r->service_line] ?? $r->service_line, 'Source' => Options::label('lead_source', $r->source),
                'Estimated value' => $money($r->estimated_value, $r->currency), 'Budget' => Options::label('budget_status', $r->budget_status),
                'Decision maker' => trim(($r->decision_maker_name ?? '') . ($r->decision_maker_title ? ', ' . $r->decision_maker_title : '')) ?: null,
                'Expected decision' => $d($r->expected_decision_date), 'Competitor' => $r->competitor,
                'Next step' => $r->next_action ? $r->next_action . ($r->next_action_date ? ' (' . $d($r->next_action_date) . ')' : '') : null,
                'Owner' => $r->owner_name, 'Created' => $d($r->created_at), 'Last contact' => $last ? $d($last) . ' (' . $ago($last) . ' days ago)' : 'none yet',
                'Requirement' => mb_substr((string) $r->description, 0, 600) ?: null, 'Why now' => $r->trigger,
            ];
            if (in_array($r->status, Leads::OPEN, true)) {
                if ($r->next_action_date && $r->next_action_date < $today->toDateString()) {
                    $signals[] = __('Next step overdue since :date.', ['date' => $d($r->next_action_date)]);
                }
                if (!$last && $ago($r->created_at) >= 2) {
                    $signals[] = __('No contact logged since it came in :days days ago.', ['days' => $ago($r->created_at)]);
                } elseif ($last && $ago($last) >= 14) {
                    $signals[] = __('No contact for :days days.', ['days' => $ago($last)]);
                }
                if (!$r->decision_maker_name) {
                    $signals[] = __('Decision maker not known yet.');
                }
                if (!$r->budget_status || $r->budget_status === 'not_decided') {
                    $signals[] = __('Budget not confirmed.');
                }
                if ($r->expected_decision_date && $r->expected_decision_date < $today->toDateString()) {
                    $signals[] = __('Expected decision date has passed (:date).', ['date' => $d($r->expected_decision_date)]);
                }
            }
            $next = $r->next_action ?: (!$last ? __('Make the first call and log it.') : null);
            $lists['Recent activity'] = self::acts($acts, $d);
            $back = route('crm.leads.show', $r->id);
            $title = $r->number . ' · ' . $r->company_name;
        } elseif ($type === 'opportunity') {
            $acts = Activities::for('opportunity', (int) $r->id, 6);
            $last = $acts->first()?->happened_at;
            $stages = \AppModules\CrmOpportunities\Services\Opportunities::STAGES;
            $facts = [
                'Opportunity' => $r->name, 'Client' => $r->client_name, 'Stage' => ($stages[$r->stage][0] ?? $r->stage) . ' · ' . $r->probability . '%',
                'Value' => $money($r->estimated_value, $r->currency), 'Expected close' => $d($r->expected_close_date ?? null),
                'Next step' => ($r->next_step ?? null) ? $r->next_step . (($r->next_step_date ?? null) ? ' (' . $d($r->next_step_date) . ')' : '') : null,
                'Owner' => $r->owner_name, 'Service line' => Options::label('service_line', $r->service_line ?? null),
                'Last contact' => $last ? $d($last) . ' (' . $ago($last) . ' days ago)' : 'none yet',
            ];
            $quote = Schema::hasTable('crm_quotes') ? DB::table('crm_quotes')->where('opportunity_id', $r->id)->where('is_latest', 1)->whereNull('deleted_at')->orderByDesc('id')->first() : null;
            if ($quote) {
                $facts['Latest quote'] = $quote->number . ' · ' . ucfirst(str_replace('_', ' ', $quote->status)) . ' · ' . $money($quote->total, $quote->currency)
                    . ($quote->validity_date ? ' · valid to ' . $d($quote->validity_date) : '');
                if (in_array($quote->status, ['approved', 'sent'], true) && $quote->validity_date) {
                    $left = (int) $today->diffInDays(Carbon::parse($quote->validity_date), false);
                    if ($left < 0) {
                        $signals[] = __('Quote :number validity ended on :date.', ['number' => $quote->number, 'date' => $d($quote->validity_date)]);
                    } elseif ($left <= 7) {
                        $signals[] = __('Quote :number validity ends in :days days.', ['number' => $quote->number, 'days' => $left]);
                    }
                }
                if ($quote->status === 'sent' && $quote->sent_at && $ago($quote->sent_at) >= 7) {
                    $signals[] = __('Quote sent :days days ago with no decision yet.', ['days' => $ago($quote->sent_at)]);
                }
            }
            if (in_array($r->stage, \AppModules\CrmOpportunities\Services\Opportunities::OPEN, true)) {
                if (($r->next_step_date ?? null) && $r->next_step_date < $today->toDateString()) {
                    $signals[] = __('Next step overdue since :date.', ['date' => $d($r->next_step_date)]);
                }
                if (($r->expected_close_date ?? null) && $r->expected_close_date < $today->toDateString()) {
                    $signals[] = __('Expected close date has passed (:date).', ['date' => $d($r->expected_close_date)]);
                }
                if ($last && $ago($last) >= 14) {
                    $signals[] = __('No contact for :days days.', ['days' => $ago($last)]);
                }
            }
            $next = $r->next_step ?? null;
            $lists['Recent activity'] = self::acts($acts, $d);
            $back = route('crm.opportunities.show', $r->id);
            $title = $r->number . ' · ' . $r->name;
        } else {
            $cid = (int) $r->user_id;
            $acts = Activities::for('account', $cid, 6);
            $last = $acts->first()?->happened_at;
            $facts = ['Account' => $r->company_name ?: $r->name, 'Client code' => $r->client_code ?? null,
                'Last contact' => $last ? $d($last) . ' (' . $ago($last) . ' days ago)' : 'none yet'];
            $leads = DB::table('crm_leads')->where('client_id', $cid)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)->get(['number', 'company_name', 'status', 'estimated_value', 'currency', 'next_action', 'next_action_date']);
            if ($leads->isNotEmpty()) {
                $lists['Open leads'] = $leads->map(fn ($l) => $l->number . ' · ' . (Leads::STATUSES[$l->status][0] ?? $l->status) . ($l->estimated_value ? ' · ' . $money($l->estimated_value, $l->currency) : '')
                    . ($l->next_action ? ' · next: ' . $l->next_action . ' ' . $d($l->next_action_date) : ''))->all();
            }
            if (Schema::hasTable('crm_opportunities')) {
                $opps = DB::table('crm_opportunities')->where('client_id', $cid)->whereNull('deleted_at')->whereIn('stage', \AppModules\CrmOpportunities\Services\Opportunities::OPEN)
                    ->get(['number', 'name', 'stage', 'probability', 'estimated_value', 'currency', 'next_step', 'next_step_date']);
                if ($opps->isNotEmpty()) {
                    $facts['Open pipeline'] = $money($opps->sum('estimated_value'), $opps->first()->currency) . ' in ' . $opps->count() . ' opportunities';
                    $lists['Open opportunities'] = $opps->map(fn ($o) => $o->number . ' · ' . $o->name . ' · ' . ucfirst($o->stage) . ' ' . $o->probability . '%'
                        . ($o->estimated_value ? ' · ' . $money($o->estimated_value, $o->currency) : '') . ($o->next_step ? ' · next: ' . $o->next_step . ' ' . $d($o->next_step_date) : ''))->all();
                    foreach ($opps as $o) {
                        if ($o->next_step_date && $o->next_step_date < $today->toDateString()) {
                            $signals[] = __(':number: next step overdue since :date.', ['number' => $o->number, 'date' => $d($o->next_step_date)]);
                        }
                    }
                }
            }
            if (Schema::hasTable('crm_purchase_orders')) {
                $pos = DB::table('crm_purchase_orders')->where('client_id', $cid)->whereNull('deleted_at')->whereNotIn('status', ['cancelled', 'closed'])->get(['number', 'value', 'currency', 'status', 'po_date']);
                if ($pos->isNotEmpty()) {
                    $facts['Open purchase orders'] = $pos->count() . ' · ' . $money($pos->sum('value'), $pos->first()->currency);
                }
            }
            if (Schema::hasTable('crm_tenders')) {
                $tenders = DB::table('crm_tenders')->where('client_id', $cid)->whereNull('deleted_at')->where('deadline_at', '>=', now())->orderBy('deadline_at')->limit(5)->get(['number', 'title', 'deadline_at']);
                if ($tenders->isNotEmpty()) {
                    $lists['Upcoming tenders'] = $tenders->map(fn ($t) => $t->number . ' · ' . mb_substr($t->title, 0, 80) . ' · due ' . $d($t->deadline_at))->all();
                }
            }
            // money they owe: only for those who may see invoices
            if (in_array(user()->permission('view_invoices'), ['all', 'added', 'owned', 'both'], true)) {
                $due = DB::table('invoices')->where('client_id', $cid)->whereIn('status', ['unpaid', 'partial'])->where('send_status', 1)
                    ->selectRaw('count(*) as n, sum(due_amount * COALESCE(NULLIF(exchange_rate, 0), 1)) as amount, sum(case when due_date < ? then due_amount * COALESCE(NULLIF(exchange_rate, 0), 1) else 0 end) as overdue, min(due_date) as oldest', [$today->toDateString()])->first();
                if ($due && $due->n) {
                    $facts['Unpaid invoices'] = $due->n . ' · ' . $money($due->amount) . ($due->overdue > 0 ? ' (' . $money($due->overdue) . ' overdue)' : '');
                    if ($due->overdue > 0) {
                        $signals[] = __(':amount overdue on invoices since :date - mention it gently or check with Finance first.', ['amount' => $money($due->overdue), 'date' => $d($due->oldest)]);
                    }
                }
            }
            $projects = DB::table('projects')->where('client_id', $cid)->whereNull('deleted_at')->whereNotIn('status', ['finished', 'canceled'])->limit(6)->get(['project_name', 'completion_percent', 'deadline']);
            if ($projects->isNotEmpty()) {
                $lists['Running projects'] = $projects->map(fn ($p) => $p->project_name . ' · ' . (int) $p->completion_percent . '% done' . ($p->deadline ? ' · deadline ' . $d($p->deadline) : ''))->all();
                foreach ($projects as $p) {
                    if ($p->deadline && $p->deadline < $today->toDateString()) {
                        $signals[] = __('Project ":name" is past its deadline - expect questions about it.', ['name' => $p->project_name]);
                    }
                }
            }
            if ($last && $ago($last) >= 30) {
                $signals[] = __('No contact for :days days.', ['days' => $ago($last)]);
            }
            $lists['Recent activity'] = self::acts($acts, $d);
            $back = Route::has('crm.accounts.360') ? route('crm.accounts.360', $cid) : route('crm.accounts.show', $cid);
            $title = $r->company_name ?: $r->name;
        }

        return ['title' => $title, 'facts' => array_filter($facts, fn ($v) => $v !== null && $v !== ''), 'lists' => array_filter($lists),
            'signals' => array_values(array_unique($signals)), 'next' => $next, 'back' => $back];
    }

    /**
     * The brief: with AI, written from the facts (cached 12 hours per set of facts); else the rules.
     *
     * @return array{headline: string, stands: string[], risks: string[], next: string[], talk: string[], mode: string, note: ?string}
     */
    public static function write(string $type, array $f, bool $fresh = false): array
    {
        $ai = Ai::make();
        $why = $ai->why('brief');
        $plain = ['headline' => $f['title'], 'stands' => [], 'risks' => $f['signals'], 'next' => $f['next'] ? [$f['next']] : [], 'talk' => [], 'mode' => 'basic', 'note' => $why];
        if ($why !== null) {
            return $plain;
        }

        $text = "Type: $type\n" . collect($f['facts'])->map(fn ($v, $k) => $k . ': ' . $v)->implode("\n")
            . collect($f['lists'])->map(fn ($rows, $k) => "\n$k:\n- " . implode("\n- ", $rows))->implode('')
            . ($f['signals'] ? "\nWarnings found:\n- " . implode("\n- ", $f['signals']) : '');
        $key = 'crmai:brief:' . company()->id . ':' . md5($text . app()->getLocale());
        if (!$fresh && ($hit = Cache::get($key))) {
            return $hit + ['mode' => 'ai', 'note' => null, 'cached' => true];
        }

        $list = ['type' => 'array', 'items' => ['type' => 'string']];
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['headline', 'stands', 'risks', 'next', 'talk'],
            'properties' => ['headline' => ['type' => 'string'], 'stands' => $list, 'risks' => $list, 'next' => $list, 'talk' => $list]];
        $lang = ['te' => 'Telugu', 'hi' => 'Hindi'][app()->getLocale()] ?? 'English';
        $instructions = 'You brief a salesperson of ' . (company()->company_name ?? 'our company') . ' before they call or meet a client, from the CRM facts given. '
            . 'Use only those facts - no invented numbers, names or dates. Write in ' . $lang . ' (names, numbers and codes as they are). '
            . 'headline: one line on where it stands. stands: 2-4 short points. risks: 0-4 short points (use the warnings found). '
            . 'next: 1-3 concrete next actions, most important first. talk: 2-4 talking points or questions for the next conversation. Short, plain words.';
        $d = $ai->json('brief', $instructions, $text, $schema, null, 1500);
        $clean = fn ($a) => array_values(array_filter(array_map(fn ($s) => mb_substr(trim((string) $s), 0, 300), (array) $a)));
        $out = ['headline' => mb_substr(trim((string) ($d['headline'] ?? '')), 0, 300) ?: $f['title'], 'stands' => $clean($d['stands'] ?? []),
            'risks' => $clean($d['risks'] ?? []), 'next' => $clean($d['next'] ?? []), 'talk' => $clean($d['talk'] ?? [])];
        Cache::put($key, $out, now()->addHours(12));

        return $out + ['mode' => 'ai', 'note' => null];
    }

    private static function acts($acts, $d): array
    {
        return $acts->map(fn ($a) => $d($a->happened_at) . ' · ' . (Options::label('activity_type', $a->type) ?? $a->type) . ': ' . mb_substr((string) $a->summary, 0, 160)
            . ($a->next_action ? ' (next: ' . $a->next_action . ')' : ''))->all();
    }
}
