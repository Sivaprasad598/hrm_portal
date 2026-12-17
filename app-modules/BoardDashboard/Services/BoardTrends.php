<?php

namespace AppModules\BoardDashboard\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Trends section of the Board Dashboard: 24 months of invoicing, collections and sales (CRM),
 * read once, then the trend lines worked out from them (3-month average, growth on a year before,
 * this FY against last FY so far, collection rate, win rate, momentum) and a short list of findings.
 *
 * Read-only. raw() reads the database; build() only works on the numbers, so the sample view
 * (BoardSample) goes through the same build() with made-up months.
 *
 * Findings come back as codes with values; the page turns them into words (so they are translated there).
 */
class BoardTrends
{
    public function __construct(private Carbon $periodEnd)
    {
        $this->periodEnd = self::endMonth($periodEnd);
    }

    /** Trends stop at this month: a period that runs into the future (This FY) has no figures there yet. */
    public static function endMonth(Carbon $periodEnd): Carbon
    {
        $now = now(company()->timezone ?: config('app.timezone'))->startOfMonth();
        $end = $periodEnd->copy()->startOfMonth();

        return $end->gt($now) ? Carbon::create($now->year, $now->month, 1) : $end;
    }

    /** 24 months ending with the period's last month: [ym, label, invoiced, collected, leads, won, wonCount, lost, pos]. */
    public function raw(): array
    {
        $company = (int) company()->id;
        $end = $this->periodEnd->copy()->startOfMonth();
        $start = $end->copy()->subMonths(23);
        $from = $start->toDateString();
        $to = $end->copy()->endOfMonth()->toDateString();
        $ym = fn (string $col) => "DATE_FORMAT($col, '%Y-%m')";

        $invoiced = DB::table('invoices')->where('company_id', $company)->whereNotIn('status', ['draft', 'canceled'])
            ->whereBetween('issue_date', [$from, $to])->selectRaw($ym('issue_date') . ' as ym, sum(total * COALESCE(NULLIF(exchange_rate, 0), 1)) as v')->groupBy('ym')->pluck('v', 'ym');

        $collected = collect();
        if (Schema::hasTable('payments')) {
            $collected = DB::table('payments')->where('company_id', $company)->where('status', 'complete')
                ->whereBetween('paid_on', [$from . ' 00:00:00', $to . ' 23:59:59'])->selectRaw($ym('paid_on') . ' as ym, sum(amount * COALESCE(NULLIF(exchange_rate, 0), 1)) as v')->groupBy('ym')->pluck('v', 'ym');
        }

        $leads = collect();
        if (Schema::hasTable('crm_leads')) {
            $leads = DB::table('crm_leads')->where('company_id', $company)->whereNull('deleted_at')
                ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->selectRaw($ym('created_at') . ' as ym, count(*) as v')->groupBy('ym')->pluck('v', 'ym');
        }

        $won = $wonCount = $lost = collect();
        if (Schema::hasTable('crm_opportunities')) {
            $closed = DB::table('crm_opportunities')->where('company_id', $company)->whereNull('deleted_at')->whereIn('stage', ['closed_won', 'closed_lost'])
                ->whereBetween('closed_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->get(['stage', 'estimated_value', 'currency', 'closed_at']);
            $inr = fn ($r) => (float) (class_exists(\AppModules\CrmEngage\Services\Targets::class)
                ? (\AppModules\CrmEngage\Services\Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0)
                : (float) $r->estimated_value);
            $byMonth = $closed->groupBy(fn ($r) => substr((string) $r->closed_at, 0, 7));
            $won = $byMonth->map(fn ($g) => $g->where('stage', 'closed_won')->sum($inr));
            $wonCount = $byMonth->map(fn ($g) => $g->where('stage', 'closed_won')->count());
            $lost = $byMonth->map(fn ($g) => $g->where('stage', 'closed_lost')->count());
        }

        $pos = collect();
        if (Schema::hasTable('crm_purchase_orders')) {
            $pos = DB::table('crm_purchase_orders')->where('company_id', $company)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
                ->whereRaw('COALESCE(received_date, po_date) BETWEEN ? AND ?', [$from, $to])
                ->selectRaw($ym('COALESCE(received_date, po_date)') . ' as ym, sum(value * COALESCE(NULLIF(exchange_rate, 0), 1)) as v')->groupBy('ym')->pluck('v', 'ym');
        }

        $rows = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $k = $m->format('Y-m');
            $rows[] = [
                'ym' => $k, 'label' => $m->translatedFormat('M y'),
                'invoiced' => (float) ($invoiced[$k] ?? 0), 'collected' => (float) ($collected[$k] ?? 0),
                'leads' => (int) ($leads[$k] ?? 0), 'won' => (float) ($won[$k] ?? 0), 'wonCount' => (int) ($wonCount[$k] ?? 0),
                'lost' => (int) ($lost[$k] ?? 0), 'pos' => (float) ($pos[$k] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Everything the Trends section shows, from 24 monthly rows and the board's figures.
     *
     * @param array $rows 24 rows as raw() gives them (oldest first)
     * @param array $f    BoardFigures::all() (or the sample figures)
     */
    public static function build(array $rows, array $f, Carbon $periodEnd): array
    {
        $periodEnd = self::endMonth($periodEnd);
        $rows = array_values($rows);
        $last12 = array_slice($rows, -12);
        $prev12 = array_slice($rows, 0, 12);
        $col = fn (array $r, string $k) => array_column($r, $k);
        $round = fn ($v, $p = 1) => $v === null ? null : round($v, $p);

        // 3-month average of invoicing (smooths one-off big invoices)
        $avg3 = [];
        foreach ($last12 as $i => $r) {
            $window = array_slice($rows, 12 + $i - 2, 3);
            $avg3[] = round(array_sum($col($window, 'invoiced')) / max(1, count($window)));
        }

        // growth on the same month a year before
        $growth = [];
        foreach ($last12 as $i => $r) {
            $growth[] = BoardFigures::change($r['invoiced'], $prev12[$i]['invoiced'] ?? null);
        }

        // collected as a share of invoiced, month by month (can pass 100% when old invoices are paid)
        $collection = array_map(fn ($r) => $r['invoiced'] > 0 ? round($r['collected'] / $r['invoiced'] * 100) : null, $last12);

        // win rate, 3 months rolling (deals won ÷ deals closed)
        $winRate = [];
        foreach ($last12 as $i => $r) {
            $window = array_slice($rows, 12 + $i - 2, 3);
            $w = array_sum($col($window, 'wonCount'));
            $l = array_sum($col($window, 'lost'));
            $winRate[] = ($w + $l) ? (int) round($w / ($w + $l) * 100) : null;
        }

        // this FY so far against last FY (running total, April first)
        $fyStart = $periodEnd->month >= 4 ? $periodEnd->year : $periodEnd->year - 1;
        $byYm = collect($rows)->keyBy('ym');
        $cum = ['labels' => [], 'now' => [], 'ly' => []];
        $runNow = $runLy = 0;
        for ($m = Carbon::create($fyStart, 4, 1); $m->lte(Carbon::create($fyStart + 1, 3, 1)); $m->addMonth()) {
            $cum['labels'][] = $m->translatedFormat('M');
            $runLy += (float) ($byYm[$m->copy()->subYear()->format('Y-m')]['invoiced'] ?? 0);
            $cum['ly'][] = $runLy;
            if ($m->lte($periodEnd->copy()->startOfMonth())) {
                $runNow += (float) ($byYm[$m->format('Y-m')]['invoiced'] ?? 0);
                $cum['now'][] = $runNow;
            }
        }
        $lyAtSamePoint = $cum['ly'][count($cum['now']) - 1] ?? 0;

        // operating margin by month (from the P&L months, which follow the period: only those up to this month)
        $margin = $marginLabels = [];
        foreach ($f['money']['months'] ?? [] as $m) {
            try {
                $month = Carbon::createFromFormat('!M y', $m['label']);
            } catch (\Throwable $e) {
                continue;
            }
            if ($month->gt($periodEnd)) {
                continue;
            }
            $marginLabels[] = $m['label'];
            $margin[] = $m['revenue'] > 0 ? round($m['profit'] / $m['revenue'] * 100, 1) : null;
        }

        // momentum: the last 3 months against the 3 before
        $sum = fn (string $k, int $from, int $n) => array_sum(array_column(array_slice($rows, $from, $n), $k));
        $metric = function (string $k, string $label, string $kind, bool $goodWhenUp = true) use ($sum, $last12, $col) {
            $now = $sum($k, 21, 3);
            $before = $sum($k, 18, 3);

            return ['label' => $label, 'kind' => $kind, 'now' => $now, 'before' => $before, 'change' => BoardFigures::change((float) $now, (float) $before),
                'good' => $goodWhenUp, 'line' => $col($last12, $k)];
        };
        $momentum = [
            $metric('invoiced', 'Invoiced', 'money'),
            $metric('collected', 'Collected', 'money'),
            $metric('pos', 'POs received', 'money'),
            $metric('won', 'Deals won', 'money'),
            $metric('leads', 'New leads', 'count'),
        ];

        // findings, most telling first
        $insights = [];
        $add = function (string $code, string $tone, array $vars = []) use (&$insights) {
            $insights[] = ['code' => $code, 'tone' => $tone, 'vars' => $vars];
        };
        $inv = $momentum[0];
        if ($inv['change'] !== null && abs($inv['change']) >= 5) {
            $add($inv['change'] > 0 ? 'inv_up' : 'inv_down', $inv['change'] > 0 ? 'good' : 'bad', ['pct' => abs($inv['change'])]);
        }
        if ($cum['now'] && $lyAtSamePoint > 0) {
            $ytd = BoardFigures::change(end($cum['now']), $lyAtSamePoint);
            $add($ytd >= 0 ? 'ytd_ahead' : 'ytd_behind', $ytd >= 0 ? 'good' : 'bad', ['pct' => abs($ytd)]);
        }
        $best = collect($last12)->sortByDesc('invoiced')->first();
        if ($best && $best['invoiced'] > 0 && $best['ym'] === end($last12)['ym']) {
            $add('best_month', 'good', ['month' => $best['label']]);
        }
        $c3 = $sum('invoiced', 21, 3) > 0 ? round($sum('collected', 21, 3) / $sum('invoiced', 21, 3) * 100) : null;
        if ($c3 !== null) {
            $add($c3 >= 90 ? 'collect_good' : 'collect_low', $c3 >= 90 ? 'good' : ($c3 >= 70 ? 'info' : 'bad'), ['pct' => $c3]);
        }
        $old = (float) ($f['revenue']['ageing']['90+ days'] ?? 0);
        if ($old > 0 && ($f['revenue']['outstanding'] ?? 0) > 0) {
            $add('old_dues', 'bad', ['pct' => round($old / $f['revenue']['outstanding'] * 100), 'amount' => $old]);
        }
        if (($f['revenue']['topShare'] ?? 0) >= 30) {
            $add('concentration', 'info', ['pct' => $f['revenue']['topShare']]);
        }
        $wr = array_values(array_filter($winRate, fn ($v) => $v !== null));
        if (count($wr) >= 4) {
            $diff = end($wr) - $wr[count($wr) - 4];
            if (abs($diff) >= 5) {
                $add($diff > 0 ? 'win_up' : 'win_down', $diff > 0 ? 'good' : 'bad', ['from' => $wr[count($wr) - 4], 'to' => end($wr)]);
            }
        }
        $leads = $momentum[4];
        if ($leads['change'] !== null && abs($leads['change']) >= 10) {
            $add($leads['change'] > 0 ? 'leads_up' : 'leads_down', $leads['change'] > 0 ? 'good' : 'bad', ['pct' => abs($leads['change'])]);
        }
        $cover = $f['ratios']['bookCover'] ?? null;
        if ($cover !== null) {
            $add($cover >= 6 ? 'book_strong' : 'book_thin', $cover >= 6 ? 'good' : 'info', ['months' => $cover]);
        }
        $share = $f['ratios']['payrollShare'] ?? null;
        if ($share !== null && $share >= 60) {
            $add('payroll_heavy', 'bad', ['pct' => $share]);
        }
        $margins = array_values(array_filter($margin, fn ($v) => $v !== null));
        if (count($margins) >= 6) {
            $m3 = array_sum(array_slice($margins, -3)) / 3;
            $p3 = array_sum(array_slice($margins, -6, 3)) / 3;
            if (abs($m3 - $p3) >= 2) {
                $add($m3 > $p3 ? 'margin_up' : 'margin_down', $m3 > $p3 ? 'good' : 'bad', ['from' => round($p3, 1), 'to' => round($m3, 1)]);
            }
        }

        return [
            'labels' => $col($last12, 'label'), 'endLabel' => $periodEnd->translatedFormat('M Y'), 'marginLabels' => $marginLabels,
            'invoiced' => $col($last12, 'invoiced'), 'collected' => $col($last12, 'collected'), 'avg3' => $avg3,
            'growth' => $growth, 'collection' => $collection, 'winRate' => $winRate, 'margin' => $margin,
            'leads' => $col($last12, 'leads'), 'wonCount' => $col($last12, 'wonCount'), 'lost' => $col($last12, 'lost'),
            'won' => $col($last12, 'won'), 'pos' => $col($last12, 'pos'),
            'cumulative' => $cum, 'fyLabel' => 'FY ' . $fyStart . '-' . substr((string) ($fyStart + 1), 2),
            'momentum' => $momentum, 'insights' => array_slice($insights, 0, 8),
            'hasData' => array_sum($col($rows, 'invoiced')) + array_sum($col($rows, 'leads')) + array_sum($col($rows, 'won')) > 0,
        ];
    }
}
