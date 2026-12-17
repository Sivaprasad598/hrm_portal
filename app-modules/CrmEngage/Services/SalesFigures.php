<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmDelivery\Services\Delivery;
use AppModules\CrmDelivery\Services\DeliveryAccess;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\Finance\Services\ProjectShares;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The other dashboards of SRS 6.3: pipeline, account growth, delivery, finance and vendor registrations. Read-only.
 * Totals are in INR: the rate entered on the record, else the one on the Targets page; what has no rate is left out and counted.
 */
class SalesFigures
{
    /** Which tabs this person gets. @return array<string, bool> */
    public static function tabs(string $scope): array
    {
        return [
            'pipeline' => class_exists(OppAccess::class) && OppAccess::canSee(),
            'accounts' => CrmAccess::accounts('view') !== 'none',
            'delivery' => class_exists(DeliveryAccess::class) && DeliveryAccess::canSee(),
            'vendors' => CrmAccess::accounts('view') !== 'none',
            'finance' => self::finance($scope),
        ];
    }

    public static function finance(string $scope): bool
    {
        return $scope === 'all' && class_exists(Receivables::class) && Receivables::canUse();
    }

    /** INR of an amount; null when the currency has no rate anywhere. */
    protected static function inr(float $amount, ?string $currency, $rate = null): ?float
    {
        if (($currency ?: 'INR') === 'INR') {
            return $amount;
        }

        return (float) $rate > 0 ? $amount * (float) $rate : Targets::inr($amount, $currency);
    }

    /** The company's day range as the app's timestamps. */
    protected static function stamps(Carbon $from, Carbon $to): array
    {
        return [$from->copy()->setTimezone(config('app.timezone')), $to->copy()->setTimezone(config('app.timezone'))];
    }

    protected static function today(): string
    {
        return now(company()->timezone)->toDateString();
    }

    protected static function rows(array $sums): array
    {
        return collect($sums)->sortByDesc(fn ($r) => $r['value'] ?? $r['n'])->values()->all();
    }

    // ------------------------------------------------------------------ pipeline

    public static function pipeline(?int $only, Carbon $from, Carbon $to): array
    {
        $today = self::today();
        $all = OppAccess::scope(Opportunities::query())->when($only, fn ($q) => $q->where('o.owner_id', $only))->get()
            ->each(fn ($o) => $o->inr = self::inr((float) $o->estimated_value, $o->currency, $o->exchange_rate));
        $open = $all->whereIn('stage', Opportunities::OPEN)->values();
        $chance = fn ($o) => (float) $o->inr * (float) $o->probability / 100;
        [$s, $e] = self::stamps($from, $to);
        $closed = $all->filter(fn ($o) => $o->closed_at && $o->closed_at >= $s->toDateTimeString() && $o->closed_at <= $e->toDateTimeString());
        $won = $closed->where('stage', 'closed_won');
        $lost = $closed->where('stage', 'closed_lost');

        // open value per stage and service line
        $lines = $open->pluck('service_line')->unique()->sort()->values()->all();
        $stages = [];
        foreach (Opportunities::OPEN as $stage) {
            $in = $open->where('stage', $stage);
            $stages[$stage] = ['label' => Opportunities::STAGES[$stage][0], 'n' => $in->count(), 'value' => $in->sum('inr'), 'weighted' => $in->sum($chance),
                'lines' => collect($lines)->mapWithKeys(fn ($l) => [$l => $in->where('service_line', $l)->sum('inr')])->all()];
        }

        // this quarter: POs received + what should still close, against the target
        [$fy, $q] = Targets::current();
        [$qs, $qe] = Targets::range($fy, $q);
        $people = $only ? [$only] : (OppAccess::view() === 'all' ? Targets::people()->pluck('id')->map(fn ($i) => (int) $i)->all() : [(int) user()->id]);
        $achieved = collect(Targets::achieved($people, $qs, $qe))->sum('value');
        $target = collect(Targets::of($fy, $q))->filter(fn ($t, $id) => in_array((int) $id, $people, true))->sum(fn ($t) => Targets::inr((float) $t->amount, $t->currency) ?? 0);
        $toClose = $open->filter(fn ($o) => $o->expected_close_date && $o->expected_close_date <= $qe->toDateString())->sum($chance);

        $losses = fn ($key, $label) => self::rows($lost->groupBy(fn ($o) => (string) $o->$key)->map(fn ($g, $k) => ['label' => $label($k), 'n' => $g->count(), 'value' => $g->sum('inr')])->all());
        $late = $open->filter(fn ($o) => $o->expected_close_date && $o->expected_close_date < $today);
        $moved = DB::table('crm_audits')->where('subject_type', 'opportunity')->where('field', 'expected_close_date')->whereIn('subject_id', $all->pluck('id')->all() ?: [0])
            ->whereBetween('created_at', [$s, $e])->whereNotNull('old_value')->whereNotNull('new_value')->whereRaw('new_value > old_value')->distinct()->count('subject_id');
        $stale = self::stale($open, $today);

        return [
            'open' => $open->count(), 'value' => $open->sum('inr'), 'weighted' => $open->sum($chance), 'unpriced' => $open->whereNull('inr')->count(),
            'currencies' => $open->groupBy('currency')->map(fn ($g, $c) => ['label' => $c, 'n' => $g->count(), 'sum' => $g->sum('estimated_value'), 'value' => $g->sum('inr')])->sortByDesc('value')->values()->all(),
            'stages' => $stages, 'lines' => $lines, 'steps' => self::steps($all, $s, $e),
            'won' => $won->count(), 'won_value' => $won->sum('inr'), 'lost' => $lost->count(), 'lost_value' => $lost->sum('inr'),
            'win_rate' => $closed->count() ? (int) round($won->count() / $closed->count() * 100) : null,
            'deal' => $won->count() ? $won->sum('inr') / $won->count() : null,
            'cycle' => $won->count() ? (int) round($won->avg(fn ($o) => max(0, Carbon::parse($o->created_at)->diffInDays(Carbon::parse($o->closed_at), false)))) : null,
            'target' => $target, 'achieved' => $achieved, 'to_close' => $toClose, 'forecast' => $achieved + $toClose, 'quarter' => Targets::label($fy, $q),
            'reasons' => $losses('loss_reason', fn ($k) => $k === '' ? 'Not set' : (Options::label('opportunity_loss_reason', $k) ?: $k)),
            'competitors' => $losses('competitor', fn ($k) => $k === '' ? 'Not set' : $k),
            'late' => $late->count(), 'moved' => $moved, 'stale' => $stale->count(),
            'attention' => $late->merge($stale)->unique('id')->sortByDesc('inr')->take(10)->values(),
            'soon' => $open->filter(fn ($o) => $o->expected_close_date && $o->expected_close_date >= $today && $o->expected_close_date <= Carbon::parse($today)->addDays(14)->toDateString())->count(),
            'tenders_soon' => self::tendersSoon($only),
        ];
    }

    /** Open deals whose next step is overdue, or with nothing done for the days set in Settings (the same rule as the daily alert). */
    protected static function stale($open, string $today)
    {
        $cutoff = now()->subDays(max(1, (int) CrmSettings::get('opportunity.stale_days', 14)))->toDateTimeString();
        $touched = DB::table('crm_activities')->where('subject_type', 'opportunity')->whereNull('deleted_at')->whereIn('subject_id', $open->pluck('id')->all() ?: [0])
            ->groupBy('subject_id')->selectRaw('subject_id, max(created_at) as at')->pluck('at', 'subject_id');

        return $open->filter(fn ($o) => ($o->next_step_date && $o->next_step_date < $today) || max((string) ($touched[$o->id] ?? ''), (string) $o->updated_at) < $cutoff);
    }

    /** Stage by stage: how many entered it in the period, how many of them went further, and the days spent in it. */
    protected static function steps($all, Carbon $s, Carbon $e): array
    {
        $order = array_flip(array_merge(Opportunities::OPEN, ['closed_won']));
        $history = DB::table('crm_opportunity_progress')->whereIn('opportunity_id', $all->pluck('id')->all() ?: [0])->whereNotNull('to_stage')->orderBy('created_at')->orderBy('id')
            ->get(['opportunity_id', 'to_stage', 'created_at'])->groupBy('opportunity_id');
        $out = array_fill_keys(Opportunities::OPEN, ['entered' => 0, 'moved' => 0, 'days' => 0.0, 'stays' => 0]);

        foreach ($history as $steps) {
            $steps = $steps->values();
            $seen = [];
            foreach ($steps as $i => $step) {
                $stage = $step->to_stage;
                if (!isset($out[$stage]) || $step->created_at < $s->toDateTimeString() || $step->created_at > $e->toDateTimeString()) {
                    continue;
                }
                $next = $steps->slice($i + 1)->first(fn ($x) => $x->to_stage !== $stage);
                $out[$stage]['days'] += max(0, Carbon::parse($step->created_at)->diffInHours($next ? Carbon::parse($next->created_at) : now(), false) / 24);
                $out[$stage]['stays']++;
                if (isset($seen[$stage])) {
                    continue;
                }
                $seen[$stage] = true;
                $out[$stage]['entered']++;
                $out[$stage]['moved'] += (int) $steps->slice($i + 1)->contains(fn ($x) => ($order[$x->to_stage] ?? -1) > $order[$stage]);
            }
        }

        return collect($out)->map(fn ($r, $k) => ['label' => Opportunities::STAGES[$k][0], 'entered' => $r['entered'], 'moved' => $r['moved'],
            'rate' => $r['entered'] ? (int) round($r['moved'] / $r['entered'] * 100) : null, 'days' => $r['stays'] ? round($r['days'] / $r['stays'], 1) : null])->all();
    }

    protected static function tendersSoon(?int $only): ?int
    {
        if (!class_exists(\AppModules\CrmTenders\Services\Tenders::class) || !\AppModules\CrmTenders\Services\TenderAccess::canSee()) {
            return null;
        }

        return \AppModules\CrmTenders\Services\TenderAccess::scope(\AppModules\CrmTenders\Services\Tenders::query())->when($only, fn ($q) => $q->where('t.bid_owner_id', $only))
            ->whereIn('t.status', \AppModules\CrmTenders\Services\Tenders::PRE_SUBMISSION)->whereBetween('t.deadline_at', [now(), now()->addDays(7)])->count();
    }

    /** Lead source tab: opportunities created, and what was won, from the leads of each source / campaign / procurement type. @return array<string, array> */
    public static function fromLeads(string $by, ?int $only, Carbon $from, Carbon $to): array
    {
        if (!class_exists(OppAccess::class) || !in_array($by, ['source', 'procurement_type', 'service_line', 'campaign', 'utm_source'], true)) {
            return [];
        }
        [$s, $e] = self::stamps($from, $to);
        $out = [];
        $rows = DB::table('crm_opportunities as o')->join('crm_leads as l', 'l.id', '=', 'o.lead_id')->where('o.company_id', company()->id)->whereNull('o.deleted_at')
            ->when($only, fn ($q) => $q->where('o.owner_id', $only))
            ->where(fn ($q) => $q->whereBetween('o.created_at', [$s, $e])->orWhereBetween('o.closed_at', [$s, $e]))
            ->get(['l.' . $by . ' as k', 'o.stage', 'o.created_at', 'o.closed_at', 'o.estimated_value', 'o.currency', 'o.exchange_rate']);

        foreach ($rows as $r) {
            $k = (string) $r->k;
            $out[$k] ??= ['opps' => 0, 'won' => 0, 'won_value' => 0.0];
            $out[$k]['opps'] += (int) ($r->created_at >= $s->toDateTimeString() && $r->created_at <= $e->toDateTimeString());
            if ($r->stage === 'closed_won' && $r->closed_at && $r->closed_at >= $s->toDateTimeString() && $r->closed_at <= $e->toDateTimeString()) {
                $out[$k]['won']++;
                $out[$k]['won_value'] += self::inr((float) $r->estimated_value, $r->currency, $r->exchange_rate) ?? 0;
            }
        }

        return $out;
    }

    /** "My performance": the person's own open work besides their leads. */
    public static function mine(int $userId): array
    {
        $open = class_exists(Opportunities::class)
            ? DB::table('crm_opportunities')->where('company_id', company()->id)->whereNull('deleted_at')->where('owner_id', $userId)->whereIn('stage', Opportunities::OPEN)
                ->get(['estimated_value', 'currency', 'exchange_rate', 'next_step_date']) : collect();
        $tenders = class_exists(\AppModules\CrmTenders\Services\Tenders::class)
            ? DB::table('crm_tenders')->where('company_id', company()->id)->whereNull('deleted_at')->where('bid_owner_id', $userId)->whereIn('status', \AppModules\CrmTenders\Services\Tenders::OPEN)->count() : 0;
        $today = self::today();

        return ['opps' => $open->count(), 'opps_value' => $open->sum(fn ($o) => self::inr((float) $o->estimated_value, $o->currency, $o->exchange_rate) ?? 0), 'tenders' => $tenders,
            'due' => $open->filter(fn ($o) => $o->next_step_date && $o->next_step_date <= $today)->count()
                + DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('status', \AppModules\CrmLeads\Services\Leads::OPEN)
                    ->where('owner_id', $userId)->where('next_action_date', '<=', $today)->count()];
    }

    // ------------------------------------------------------------------ accounts

    /** Revenue = POs received in the period (and what was invoiced before tax, for people who see the invoices). */
    public static function accounts(?int $only, Carbon $from, Carbon $to, bool $finance): array
    {
        $accounts = Accounts::visible(Accounts::query())->when($only, fn ($q) => $q->where('cd.account_owner_id', $only))
            ->get(['cd.user_id', 'cd.company_name', 'cd.crm_group_id', 'cd.lifecycle_status'])->keyBy('user_id');
        $ids = $accounts->keys()->map(fn ($i) => (int) $i)->all() ?: [0];
        $groups = DB::table('crm_account_groups')->pluck('name', 'id');
        $countries = DB::table('users as u')->join('countries as c', 'c.id', '=', 'u.country_id')->whereIn('u.id', $ids)->pluck('c.nicename', 'u.id');
        $range = [$from->toDateString(), $to->toDateString()];
        $cut = ['account' => [], 'group' => [], 'line' => [], 'country' => []];
        $unpriced = 0;

        $put = function (string $cutBy, string $label, string $what, float $v) use (&$cut) {
            $cut[$cutBy][$label] ??= ['label' => $label, 'value' => 0.0, 'invoiced' => 0.0];
            $cut[$cutBy][$label][$what] += $v;
        };
        $each = function (int $client, ?string $line, string $what, float $v) use ($put, $accounts, $groups, $countries) {
            $a = $accounts[$client];
            $put('account', $a->company_name ?: '#' . $client, $what, $v);
            $put('group', $groups[$a->crm_group_id] ?? 'No parent group', $what, $v);
            $put('country', $countries[$client] ?? 'Not set', $what, $v);
            $put('line', $line ? (Opportunities::lineLabel($line) ?: $line) : 'Not set', $what, $v);
        };

        if (class_exists(\AppModules\CrmPurchaseOrders\Services\PoAccess::class)) {
            $pos = DB::table('crm_purchase_orders as p')->leftJoin('crm_opportunities as o', 'o.id', '=', 'p.opportunity_id')->where('p.company_id', company()->id)->whereNull('p.deleted_at')
                ->where('p.status', '!=', 'cancelled')->where('p.verification', '!=', 'rejected')->whereIn('p.client_id', $ids)->whereBetween('p.po_date', $range)
                ->get(['p.client_id', 'p.value', 'p.currency', 'p.exchange_rate', 'o.service_line']);
            foreach ($pos as $p) {
                $v = self::inr((float) $p->value, $p->currency, $p->exchange_rate);
                $v === null ? $unpriced++ : $each((int) $p->client_id, $p->service_line, 'value', $v);
            }
        }

        if ($finance) {
            $invoices = DB::table('invoices')->where('company_id', company()->id)->whereIn('status', ['unpaid', 'partial', 'paid'])->whereIn('client_id', $ids)->whereBetween('issue_date', $range)
                ->get(['id', 'client_id', 'total', 'cgst', 'sgst', 'igst', 'currency_code', 'exchange_rate']);
            $parts = ProjectShares::parts($invoices->pluck('id')->all());
            $lines = DB::table('crm_project_details')->pluck('service_line', 'project_id');
            foreach ($invoices as $i) {
                $v = self::inr(self::beforeTax($i), $i->currency_code, $i->exchange_rate) ?? 0;
                foreach ($parts[$i->id] ?? [0 => 1] as $project => $part) {
                    $each((int) $i->client_id, $lines[$project] ?? null, 'invoiced', $v * $part);
                }
            }
        }

        // projects: who came back, and how soon
        $starts = DB::table('projects')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('client_id', $ids)->where('status', '!=', 'canceled')->orderBy('start_date')
            ->get(['client_id', 'start_date'])->groupBy('client_id');
        $gaps = $starts->flatMap(function ($g) {
            $d = $g->pluck('start_date')->filter()->values();

            return $d->skip(1)->map(fn ($x, $i) => Carbon::parse($d[$i - 1])->diffInDays(Carbon::parse($x)))->values();
        });

        // a client we already work for, asking for another service line (or an expansion)
        $past = DB::table('crm_project_details as d')->join('projects as p', 'p.id', '=', 'd.project_id')->whereNull('p.deleted_at')->whereIn('p.client_id', $ids)->get(['p.client_id', 'd.service_line'])
            ->groupBy('client_id')->map(fn ($g) => $g->pluck('service_line')->filter()->unique()->all());
        $cross = class_exists(OppAccess::class) ? OppAccess::scope(Opportunities::query())->whereIn('o.stage', Opportunities::OPEN)->whereIn('o.client_id', $ids)->get()
            ->filter(fn ($o) => $o->opp_type === 'expansion' || (isset($past[$o->client_id]) && !in_array($o->service_line, $past[$o->client_id], true)))
            ->each(fn ($o) => $o->inr = self::inr((float) $o->estimated_value, $o->currency, $o->exchange_rate))->sortByDesc('inr')->values() : collect();

        $life = $accounts->countBy('lifecycle_status');

        return [
            'cut' => array_map(fn ($c) => collect($c)->sortByDesc(fn ($r) => [$r['value'], $r['invoiced']])->values()->all(), $cut),
            'value' => collect($cut['account'])->sum('value'), 'invoiced' => collect($cut['account'])->sum('invoiced'), 'unpriced' => $unpriced,
            'clients' => $starts->count(), 'repeat' => $starts->filter(fn ($g) => $g->count() > 1)->count(),
            'repeat_rate' => $starts->count() ? (int) round($starts->filter(fn ($g) => $g->count() > 1)->count() / $starts->count() * 100) : null,
            'gap' => $gaps->count() ? (int) round($gaps->avg()) : null,
            'cross' => $cross->take(10), 'cross_n' => $cross->count(), 'cross_value' => $cross->sum('inr'),
            'lifecycle' => collect(Options::pairs('lifecycle'))->map(fn ($label, $k) => ['key' => $k, 'label' => $label, 'n' => (int) ($life[$k] ?? 0)])->values()->all(),
        ];
    }

    protected static function beforeTax(object $i): float
    {
        return (float) $i->total - (float) $i->cgst - (float) $i->sgst - (float) $i->igst;
    }

    // ------------------------------------------------------------------ delivery

    public static function delivery(Carbon $from, Carbon $to): array
    {
        $projects = DeliveryAccess::scope(Delivery::query())->get();
        $live = $projects->filter(fn ($p) => !in_array(Delivery::status($p), ['completed', 'closed', 'cancelled'], true));
        $count = fn ($key, $label) => $live->groupBy(fn ($p) => (string) $p->$key)->map(fn ($g, $k) => ['key' => $k, 'label' => $label($k, $g), 'n' => $g->count(),
            'progress' => (int) round($g->avg('completion_percent')), 'delayed' => $g->filter(fn ($p) => Delivery::delayed($p))->count()])->sortByDesc('n')->values()->all();
        $by = $projects->countBy(fn ($p) => Delivery::status($p));
        $done = $projects->filter(fn ($p) => $p->status === 'finished' && $p->completion_date && $p->completion_date >= $from->toDateString() && $p->completion_date <= $to->toDateString() && $p->deadline);
        $onTime = $done->filter(fn ($p) => substr((string) $p->completion_date, 0, 10) <= substr((string) $p->deadline, 0, 10))->count();

        // the cost of a project is worked out at most every 6 hours; the 40 newest with a budget
        $costs = $projects->filter(fn ($p) => (float) $p->budget_cost > 0 && Delivery::status($p) !== 'cancelled' && DeliveryAccess::canSeeCost($p))->sortByDesc('id')->take(40)
            ->map(function ($p) {
                $cost = Delivery::cost($p)['total'];

                return ['id' => $p->id, 'code' => $p->project_short_code, 'label' => $p->project_name, 'budget' => (float) $p->budget_cost, 'cost' => $cost, 'pct' => (int) round($cost / (float) $p->budget_cost * 100),
                    'progress' => (int) $p->completion_percent];
            })->sortByDesc('pct')->values();

        return [
            'total' => $projects->count(), 'live' => $live->count(), 'progress' => $live->count() ? (int) round($live->avg('completion_percent')) : null,
            'status' => collect(Delivery::STATUSES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0], 'colour' => $s[1], 'n' => (int) ($by[$k] ?? 0)])->values()->all(),
            'priority' => $count('priority', fn ($k) => $k === '' ? 'Not set' : (Options::label('project_priority', $k) ?: $k)),
            'pe' => $count('pe_id', fn ($k, $g) => $g->first()->pe_name ?: 'Not set'),
            'delayed' => $live->filter(fn ($p) => Delivery::delayed($p))->each(fn ($p) => $p->late = (int) Carbon::parse($p->deadline)->diffInDays(Carbon::parse(Delivery::today())))->sortByDesc('late')->values(),
            'done' => $done->count(), 'on_time' => $onTime, 'on_time_rate' => $done->count() ? (int) round($onTime / $done->count() * 100) : null,
            'costs' => $costs, 'budget' => $costs->sum('budget'), 'cost' => $costs->sum('cost'), 'over' => $costs->where('pct', '>', 100)->count(),
        ];
    }

    // ------------------------------------------------------------------ finance

    public const AGES = ['Not due', '0-30 days', '31-60 days', '61-90 days', '90+ days'];

    public static function money(Carbon $from, Carbon $to): array
    {
        $today = self::today();
        $range = [$from->toDateString(), $to->toDateString()];
        $inr = fn ($v, $r) => self::inr((float) $v, $r->currency_code, $r->exchange_rate) ?? 0;
        $issued = DB::table('invoices as i')->where('i.company_id', company()->id)->whereIn('i.status', ['unpaid', 'partial', 'paid']);
        $name = DB::raw("COALESCE(NULLIF(c.company_name, ''), u.name, '') as client");
        $with = fn ($q) => $q->leftJoin('client_details as c', 'c.user_id', '=', 'i.client_id')->leftJoin('users as u', 'u.id', '=', 'i.client_id');
        $columns = ['i.id', 'i.client_id', 'i.invoice_number', 'i.total', 'i.due_amount', 'i.due_date', 'i.cgst', 'i.sgst', 'i.igst', 'i.currency_code', 'i.exchange_rate', $name];
        $invoices = $with((clone $issued))->whereBetween('i.issue_date', $range)->get($columns);
        $open = $with((clone $issued))->whereIn('i.status', ['unpaid', 'partial'])->get($columns)->each(function ($i) use ($today) {
            $i->due = (float) $i->due_amount > 0 ? (float) $i->due_amount : (float) $i->total;
            $i->late = $i->due_date && substr((string) $i->due_date, 0, 10) < $today ? (int) Carbon::parse(substr((string) $i->due_date, 0, 10))->diffInDays(Carbon::parse($today)) : 0;
        });
        $paid = $with(DB::table('payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id'))->where('i.company_id', company()->id)->where('p.status', 'complete')
            ->whereBetween('p.paid_on', [$range[0], $range[1] . ' 23:59:59'])
            ->get(['i.client_id', 'i.currency_code', 'i.exchange_rate', 'p.amount', 'p.inr_received', $name]);
        $notes = DB::table('finance_notes as n')->leftJoin('client_details as c', 'c.user_id', '=', 'n.client_id')->leftJoin('users as u', 'u.id', '=', 'n.client_id')
            ->where('n.company_id', company()->id)->where('n.status', 'issued')->whereBetween('n.issue_date', $range)
            ->get(['n.type', 'n.client_id', 'n.total', 'n.cgst', 'n.sgst', 'n.igst', 'n.currency_code', 'n.exchange_rate', $name]);

        $blank = ['invoiced' => 0.0, 'received' => 0.0, 'due' => 0.0, 'overdue' => 0.0, 'inr' => 0.0];
        $clients = $currencies = [];
        // clients in INR, currencies in their own money
        $add = function (object $r, string $what, float $own, float $rupees) use (&$clients, &$currencies, $blank) {
            $c = $r->currency_code ?: 'INR';
            $clients[$r->client_id] ??= ['label' => $r->client ?: '#' . $r->client_id] + $blank;
            $currencies[$c] ??= ['label' => $c] + $blank;
            $clients[$r->client_id][$what] += $rupees;
            $currencies[$c][$what] += $own;
            $currencies[$c]['inr'] += $what === 'due' ? $rupees : 0;
        };
        $gst = ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0];
        $sums = ['invoiced' => 0.0, 'received' => 0.0, 'due' => 0.0, 'overdue' => 0.0];
        $ages = array_fill_keys(self::AGES, ['value' => 0.0, 'n' => 0]);

        foreach ($invoices->merge($notes->each(fn ($n) => $n->sign = $n->type === 'credit' ? -1 : 1)) as $r) {
            $sign = $r->sign ?? 1;
            $add($r, 'invoiced', $sign * (float) $r->total, $v = $sign * $inr($r->total, $r));
            $sums['invoiced'] += $v;
            foreach ($gst as $k => $x) {
                $gst[$k] += $sign * $inr($r->$k, $r);
            }
        }
        foreach ($paid as $p) {
            $v = (float) $p->inr_received > 0 ? (float) $p->inr_received : $inr($p->amount, $p);
            $add($p, 'received', (float) $p->amount, $v);
            $sums['received'] += $v;
        }
        foreach ($open as $i) {
            $v = $inr($i->due, $i);
            $age = self::AGES[$i->late <= 0 ? 0 : ($i->late <= 30 ? 1 : ($i->late <= 60 ? 2 : ($i->late <= 90 ? 3 : 4)))];
            $ages[$age]['value'] += $v;
            $ages[$age]['n']++;
            $add($i, 'due', $i->due, $v);
            $sums['due'] += $v;
            if ($i->late > 0) {
                $add($i, 'overdue', $i->due, $v);
                $sums['overdue'] += $v;
            }
        }

        return $sums + ['gst' => $gst, 'ages' => $ages, 'late' => $open->where('late', '>', 0)->sortByDesc('late')->take(10)->values(),
            'clients' => collect($clients)->sortByDesc(fn ($c) => [$c['due'], $c['invoiced']])->values()->all(), 'currencies' => collect($currencies)->sortByDesc('inr')->values()->all()];
    }

    /** What clients still owe, per currency (for the pipeline tab). */
    public static function owed(): array
    {
        return DB::table('invoices')->where('company_id', company()->id)->whereIn('status', ['unpaid', 'partial'])
            ->selectRaw("COALESCE(NULLIF(currency_code, ''), 'INR') as c, sum(COALESCE(NULLIF(due_amount, 0), total)) as v")->groupBy('c')->orderByDesc('v')->pluck('v', 'c')->all();
    }

    // ------------------------------------------------------------------ vendor registrations

    public static function vendors(?int $only): array
    {
        $today = self::today();
        $me = (int) user()->id;
        $rows = Empanelments::query()->when(CrmAccess::accounts('view') !== 'all', fn ($q) => $q->where(fn ($w) => $w->where('cd.account_owner_id', $me)->orWhere('e.bd_owner_id', $me)))
            ->when($only, fn ($q) => $q->where('e.bd_owner_id', $only))->get();
        $by = $rows->countBy('status');
        $cats = [];
        foreach ($rows as $r) {
            foreach (array_filter(array_map('trim', explode(',', (string) $r->vendor_categories))) ?: ['Not set'] as $c) {
                $cats[$c] ??= ['label' => $c, 'n' => 0, 'open' => 0, 'ids' => 0];
                $cats[$c]['n']++;
                $cats[$c]['open'] += (int) in_array($r->status, Empanelments::OPEN, true);
                $cats[$c]['ids'] += (int) ((string) $r->vendor_code !== '');
            }
        }
        $within = fn (int $d) => $rows->filter(fn ($r) => $r->certificate_expiry && $r->certificate_expiry >= $today && $r->certificate_expiry <= Carbon::parse($today)->addDays($d)->toDateString());
        $due = $rows->filter(fn ($r) => in_array($r->renewal_status, ['due', 'in_progress'], true) || ($r->renewal_reminder && $r->renewal_reminder <= $today && $r->renewal_status === 'not_due'));

        return ['total' => $rows->count(), 'open' => $rows->whereIn('status', Empanelments::OPEN)->count(),
            'status' => collect(Empanelments::STATUSES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0], 'colour' => $s[1], 'n' => (int) ($by[$k] ?? 0)])->values()->all(),
            'categories' => self::rows($cats), 'expiring' => [30 => $within(30)->count(), 60 => $within(60)->count(), 90 => $within(90)->count()],
            'expired' => $rows->filter(fn ($r) => $r->certificate_expiry && $r->certificate_expiry < $today)->count(), 'due' => $due->count(),
            'next' => $within(90)->merge($due)->unique('id')->sortBy('certificate_expiry')->take(10)->values()];
    }
}
