<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmOpportunities\Services\Opportunities;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The monthly sales review (phase 3): the month's figures against the month before - leads in and where from,
 * leads converted, deals won and lost (with the reasons), quotes, purchase orders, tenders, activity per person,
 * the open pipeline and the follow-ups overdue now - and a short written review: by AI from those figures only,
 * else plain sentences from the changes. Whole company (owner 0) or one sales person. Kept in crm_ai_reviews,
 * built on the 1st of each month for last month (command) or on demand from the AI desk. Added 2026-12-13.
 */
class MonthlyReview
{
    /** The figures for a month ('2026-11'), the company's or one person's. */
    public static function figures(string $month, int $ownerId = 0): array
    {
        $cid = (int) company()->id;
        $tz = company()->timezone;
        $from = Carbon::createFromFormat('Y-m-d', $month . '-01', $tz)->startOfDay();
        $to = $from->copy()->endOfMonth();
        $range = [$from->copy()->utc(), $to->copy()->utc()];
        $days = [$from->toDateString(), $to->toDateString()];
        $own = fn ($q, $col) => $ownerId ? $q->where($col, $ownerId) : $q;
        $inr = fn ($v, $rate = null) => (float) $v * ((float) $rate ?: 1);

        $leads = $own(DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at'), 'owner_id');
        $f = [];
        $f['leads_in'] = (clone $leads)->whereBetween('created_at', $range)->count();
        $f['leads_by_source'] = (clone $leads)->whereBetween('created_at', $range)->groupBy('source')->selectRaw('source, count(*) as n')
            ->orderByDesc('n')->limit(6)->get()->map(fn ($r) => ['source' => Options::label('lead_source', $r->source) ?: ($r->source ?: '--'), 'n' => (int) $r->n])->all();
        $converted = (clone $leads)->whereBetween('converted_at', $range)->get(['estimated_value', 'currency']);
        $f['leads_converted'] = $converted->count();
        $f['leads_converted_value'] = round($converted->sum(fn ($l) => $l->currency === 'INR' || !$l->currency ? (float) $l->estimated_value : 0));
        $f['leads_disqualified'] = (clone $leads)->where('status', 'disqualified')->whereBetween('updated_at', $range)->count();

        $opps = $own(DB::table('crm_opportunities')->where('company_id', $cid)->whereNull('deleted_at'), 'owner_id');
        $won = (clone $opps)->where('stage', 'closed_won')->whereBetween('closed_at', $range)->get(['name', 'estimated_value', 'exchange_rate']);
        $lost = (clone $opps)->where('stage', 'closed_lost')->whereBetween('closed_at', $range)->get(['loss_reason', 'estimated_value', 'exchange_rate']);
        $f['deals_new'] = (clone $opps)->whereBetween('created_at', $range)->count();
        $f['deals_won'] = $won->count();
        $f['deals_won_value'] = round($won->sum(fn ($o) => $inr($o->estimated_value, $o->exchange_rate)));
        $f['deals_lost'] = $lost->count();
        $f['deals_lost_value'] = round($lost->sum(fn ($o) => $inr($o->estimated_value, $o->exchange_rate)));
        $f['win_rate'] = $won->count() + $lost->count() ? (int) round(100 * $won->count() / ($won->count() + $lost->count())) : null;
        $f['top_wins'] = $won->sortByDesc('estimated_value')->take(5)->map(fn ($o) => $o->name . ' (' . \AppModules\Crm\Support\Money::num($inr($o->estimated_value, $o->exchange_rate)) . ')')->values()->all();
        $f['loss_reasons'] = $lost->groupBy('loss_reason')->map(fn ($g, $k) => ['reason' => Options::label('opportunity_loss_reason', $k) ?: ($k ?: '--'), 'n' => $g->count()])
            ->sortByDesc('n')->values()->take(5)->all();
        $open = (clone $opps)->whereIn('stage', Opportunities::OPEN)->get(['estimated_value', 'exchange_rate', 'probability', 'next_step_date']);
        $f['pipeline_open'] = $open->count();
        $f['pipeline_value'] = round($open->sum(fn ($o) => $inr($o->estimated_value, $o->exchange_rate)));
        $f['pipeline_weighted'] = round($open->sum(fn ($o) => $inr($o->estimated_value, $o->exchange_rate) * (int) $o->probability / 100));

        if (Schema::hasTable('crm_quotes')) {
            $quotes = DB::table('crm_quotes as q')->join('crm_opportunities as o', 'o.id', '=', 'q.opportunity_id')->where('q.company_id', $cid)->whereNull('q.deleted_at')
                ->when($ownerId, fn ($q) => $q->where('o.owner_id', $ownerId));
            $f['quotes_sent'] = (clone $quotes)->whereBetween('q.sent_at', $range)->count();
            $f['quotes_accepted'] = (clone $quotes)->where('q.status', 'accepted')->whereBetween('q.decision_date', $days)->count();
            $f['avg_margin'] = ($m = (clone $quotes)->whereBetween('q.sent_at', $range)->avg('q.margin_pct')) !== null ? round((float) $m, 1) : null;
        }
        if (Schema::hasTable('crm_purchase_orders')) {
            $pos = $own(DB::table('crm_purchase_orders')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '!=', 'cancelled'), 'bd_member_id')
                ->whereBetween('received_date', $days)->get(['value', 'exchange_rate']);
            $f['pos'] = $pos->count();
            $f['pos_value'] = round($pos->sum(fn ($p) => $inr($p->value, $p->exchange_rate)));
        }
        if (Schema::hasTable('crm_tenders')) {
            $tn = $own(DB::table('crm_tenders')->where('company_id', $cid)->whereNull('deleted_at'), 'bid_owner_id');
            $f['tenders_submitted'] = (clone $tn)->whereBetween('submitted_at', $range)->count();
            $f['tenders_won'] = (clone $tn)->where('status', 'awarded')->whereBetween('updated_at', $range)->count();
            $f['tenders_lost'] = (clone $tn)->whereIn('status', ['not_awarded', 'disqualified'])->whereBetween('updated_at', $range)->count();
        }

        $acts = DB::table('crm_activities as a')->leftJoin('users as u', 'u.id', '=', 'a.created_by')->where('a.company_id', $cid)->whereNull('a.deleted_at')
            ->whereBetween('a.happened_at', $range)->when($ownerId, fn ($q) => $q->where('a.created_by', $ownerId));
        $f['activities'] = (clone $acts)->count();
        $f['meetings'] = (clone $acts)->whereIn('a.type', ['meeting', 'site_visit', 'video_call', 'demo'])->count();
        $f['by_person'] = $ownerId ? [] : (clone $acts)->groupBy('u.name')->selectRaw('u.name, count(*) as n')->orderByDesc('n')->limit(10)->get()
            ->map(fn ($r) => ['name' => $r->name ?: '--', 'activities' => (int) $r->n])->all();
        $today = now($tz)->toDateString();
        $f['overdue_now'] = $own(DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', Leads::OPEN), 'owner_id')
            ->where('next_action_date', '<', $today)->count()
            + (clone $opps)->whereIn('stage', Opportunities::OPEN)->where('next_step_date', '<', $today)->count();

        return $f;
    }

    /** Build (or rebuild) and keep the review; returns the row. */
    public static function build(string $month, int $ownerId = 0): object
    {
        $prevMonth = Carbon::createFromFormat('Y-m-d', $month . '-01')->subMonth()->format('Y-m');
        $now = self::figures($month, $ownerId);
        $prev = self::figures($prevMonth, $ownerId);
        $data = ['month' => $month, 'now' => $now, 'prev' => $prev, 'owner' => $ownerId ? DB::table('users')->where('id', $ownerId)->value('name') : null];
        [$summary, $mode] = self::write($data);
        $locale = app()->getLocale();
        DB::table('crm_ai_reviews')->updateOrInsert(['company_id' => company()->id, 'month' => $month, 'owner_id' => $ownerId, 'locale' => $locale],
            ['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'mode' => $mode, 'updated_at' => now(), 'created_at' => now()]);

        return self::find($month, $ownerId);
    }

    public static function find(string $month, int $ownerId = 0): ?object
    {
        $r = DB::table('crm_ai_reviews')->where(['company_id' => company()->id, 'month' => $month, 'owner_id' => $ownerId, 'locale' => app()->getLocale()])->first();
        if ($r) {
            $r->data = json_decode($r->data, true);
            $r->summary = json_decode((string) $r->summary, true) ?: [];
        }

        return $r;
    }

    /** @return array{0: array{headline: string, went_well: string[], watch: string[], actions: string[]}, 1: string} */
    private static function write(array $data): array
    {
        $plain = self::plain($data);
        $ai = Ai::make();
        $why = $ai->why('review');
        if ($why !== null) {
            return [$plain + ['note' => $why], 'basic'];
        }
        try {
            $list = ['type' => 'array', 'items' => ['type' => 'string']];
            $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['headline', 'went_well', 'watch', 'actions'],
                'properties' => ['headline' => ['type' => 'string'], 'went_well' => $list, 'watch' => $list, 'actions' => $list]];
            $lang = ['te' => 'Telugu', 'hi' => 'Hindi'][app()->getLocale()] ?? 'English';
            $d = $ai->json('review', 'You write the monthly sales review for ' . (company()->company_name ?? 'the company') . ($data['owner'] ? ' for the sales person ' . $data['owner'] : ' (whole sales team)')
                . ' from the figures given (this month "now" vs last month "prev"; money in INR). Use only these figures; never invent numbers or causes. Write in ' . $lang
                . ' (numbers and names as they are), short and plain. headline: one sentence. went_well: 2-4 points. watch: 2-4 points (what dropped or is at risk). '
                . 'actions: 2-4 concrete things to do next month.', json_encode($data, JSON_UNESCAPED_UNICODE), $schema, null, 1500);
            $clean = fn ($a) => array_values(array_filter(array_map(fn ($s) => mb_substr(trim((string) $s), 0, 300), (array) $a)));

            return [['headline' => mb_substr(trim((string) ($d['headline'] ?? '')), 0, 300) ?: $plain['headline'], 'went_well' => $clean($d['went_well'] ?? []),
                'watch' => $clean($d['watch'] ?? []), 'actions' => $clean($d['actions'] ?? [])], 'ai'];
        } catch (RuntimeException $e) {
            return [$plain + ['note' => Ai::FAILED], 'basic'];
        }
    }

    /** Sentences from the changes against last month. */
    public static function plain(array $data): array
    {
        $n = $data['now'];
        $p = $data['prev'];
        $good = [];
        $watch = [];
        $actions = [];
        $cmp = function (string $key, string $label) use ($n, $p, &$good, &$watch) {
            $a = (float) ($n[$key] ?? 0);
            $b = (float) ($p[$key] ?? 0);
            if ($a > $b) {
                $good[] = __(':what up from :before to :after.', ['what' => __($label), 'before' => \AppModules\Crm\Support\Money::num($b), 'after' => \AppModules\Crm\Support\Money::num($a)]);
            } elseif ($a < $b) {
                $watch[] = __(':what down from :before to :after.', ['what' => __($label), 'before' => \AppModules\Crm\Support\Money::num($b), 'after' => \AppModules\Crm\Support\Money::num($a)]);
            }
        };
        $cmp('leads_in', 'New leads');
        $cmp('leads_converted', 'Leads converted');
        $cmp('deals_won_value', 'Value won');
        $cmp('quotes_sent', 'Quotes sent');
        $cmp('pos_value', 'Purchase order value');
        $cmp('activities', 'Activities logged');
        if (($n['overdue_now'] ?? 0) > 0) {
            $watch[] = __(':n follow-ups are overdue now.', ['n' => $n['overdue_now']]);
            $actions[] = __('Clear the overdue follow-ups first (AI desk → Next steps).');
        }
        if (($n['deals_lost'] ?? 0) > 0 && !empty($n['loss_reasons'])) {
            $watch[] = __('Most deals lost for: :reason.', ['reason' => $n['loss_reasons'][0]['reason']]);
        }
        if (($n['leads_in'] ?? 0) < ($p['leads_in'] ?? 0)) {
            $actions[] = __('Bring in more leads: follow up the best sources (:source).', ['source' => $n['leads_by_source'][0]['source'] ?? '--']);
        }
        if (($n['pipeline_open'] ?? 0) > 0) {
            $actions[] = __('Review the deals at risk with their owners.');
        }
        $headline = __(':won won (:value) from :leads new leads; :open deals open worth :pipeline.', ['won' => $n['deals_won'] ?? 0,
            'value' => \AppModules\Crm\Support\Money::num((float) ($n['deals_won_value'] ?? 0)), 'leads' => $n['leads_in'] ?? 0, 'open' => $n['pipeline_open'] ?? 0,
            'pipeline' => \AppModules\Crm\Support\Money::num((float) ($n['pipeline_value'] ?? 0))]);

        return ['headline' => $headline, 'went_well' => $good, 'watch' => $watch, 'actions' => $actions];
    }
}
