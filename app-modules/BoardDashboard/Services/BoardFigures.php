<?php

namespace AppModules\BoardDashboard\Services;

use App\Services\Dashboard\ExecutiveOverview;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The figures behind the Board Dashboard: revenue (issued GST invoices), sales and the order book (CRM),
 * projects, people and payroll - for one period, with the previous period and the same period last year.
 *
 * Read-only. Money and P&L come from Finance (payments, credit / debit notes, refunds, expenses) when it is installed:
 * a management P&L - net revenue less payroll cost and expenses, without GST, depreciation or tax.
 * HR figures are read through ExecutiveOverview and plain reads; nothing in HR is changed.
 * A module that is not installed answers null, and the page shows "not set up".
 *
 * Investor view: client, person and project names become "Client A", "Person 1", "Project 1".
 */
class BoardFigures
{
    public const PERIODS = ['month' => 'This month', 'last_month' => 'Last month', 'quarter' => 'This quarter', 'last_quarter' => 'Last quarter',
        'fy' => 'This FY', 'last_fy' => 'Last FY', 'custom' => 'Custom'];

    private int $company;
    private string $tz;
    private Carbon $today;
    private ?ExecutiveOverview $overview = null;
    private array $masks = [];

    public function __construct(private Carbon $from, private Carbon $to, private Carbon $prevFrom, private Carbon $prevTo, private bool $investor = false)
    {
        $this->company = (int) company()->id;
        $this->tz = company()->timezone ?: config('app.timezone');
        $this->today = now($this->tz)->startOfDay();
    }

    /**
     * The period asked for: [from, to, label, previous from, previous to].
     *
     * @return array{0: Carbon, 1: Carbon, 2: string, 3: Carbon, 4: Carbon, 5: string}
     */
    public static function period(string $key, ?string $customFrom = null, ?string $customTo = null): array
    {
        $tz = company()->timezone ?: config('app.timezone');
        $now = now($tz);
        $fy = $now->month >= 4 ? $now->year : $now->year - 1;
        $fyLabel = fn (int $y) => 'FY ' . $y . '-' . substr((string) ($y + 1), 2);
        $qStart = fn (int $y, int $n) => Carbon::create($y, 4, 1, 0, 0, 0, $tz)->addMonths(($n - 1) * 3);
        $q = intdiv(($now->month + 8) % 12, 3) + 1;

        switch ($key) {
            case 'month':
                $from = $now->copy()->startOfMonth();
                $to = $now->copy()->endOfMonth();
                $label = $from->translatedFormat('F Y');
                $months = 1;
                break;
            case 'last_month':
                $from = $now->copy()->startOfMonth()->subMonthNoOverflow();
                $to = $from->copy()->endOfMonth();
                $label = $from->translatedFormat('F Y');
                $months = 1;
                break;
            case 'quarter':
            case 'last_quarter':
                [$y, $n] = $key === 'quarter' ? [$fy, $q] : ($q === 1 ? [$fy - 1, 4] : [$fy, $q - 1]);
                $from = $qStart($y, $n);
                $to = $from->copy()->addMonths(2)->endOfMonth();
                $label = 'Q' . $n . ' ' . $fyLabel($y);
                $months = 3;
                break;
            case 'last_fy':
                $from = Carbon::create($fy - 1, 4, 1, 0, 0, 0, $tz);
                $to = $from->copy()->addYear()->subDay()->endOfDay();
                $label = $fyLabel($fy - 1);
                $months = 12;
                break;
            case 'custom':
                try {
                    $from = Carbon::parse((string) $customFrom, $tz)->startOfDay();
                    $to = Carbon::parse((string) $customTo, $tz)->endOfDay();
                    if ($customFrom && $customTo && $to->gte($from) && $from->diffInDays($to) <= 3 * 366) {
                        $days = (int) $from->diffInDays($to) + 1;
                        $prevTo = $from->copy()->subDay()->endOfDay();

                        return [$from, $to, $from->translatedFormat('d M Y') . ' – ' . $to->translatedFormat('d M Y'), $prevTo->copy()->subDays($days - 1)->startOfDay(), $prevTo, 'previous ' . $days . ' days'];
                    }
                } catch (\Throwable) {
                }
                // a bad custom range: this FY
            default:
                $from = Carbon::create($fy, 4, 1, 0, 0, 0, $tz);
                $to = $from->copy()->addYear()->subDay()->endOfDay();
                $label = $fyLabel($fy);
                $months = 12;
        }

        $prevFrom = $from->copy()->subMonthsNoOverflow($months)->startOfMonth();
        $prevTo = $prevFrom->copy()->addMonthsNoOverflow($months - 1)->endOfMonth();
        $prevLabel = $months === 12 ? 'previous FY' : ($months === 3 ? 'previous quarter' : 'previous month');

        return [$from, $to, $label, $prevFrom, $prevTo, $prevLabel];
    }

    // ------------------------------------------------------------------ helpers

    private function o(): ExecutiveOverview
    {
        return $this->overview ??= new ExecutiveOverview();
    }

    /** The same dates a year back. @return array{0: Carbon, 1: Carbon} */
    private function lastYear(): array
    {
        return [$this->from->copy()->subYear(), $this->to->copy()->subYear()];
    }

    /** % change from $before to $now; null when there is nothing to compare with. */
    public static function change(?float $now, ?float $before): ?float
    {
        if ($now === null || $before === null || abs($before) < 0.005) {
            return null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }

    /** A name, or its stand-in in the investor view ("Client A", "Person 1", "Project 1"). */
    public function name(string $kind, ?string $real): string
    {
        $real = trim((string) $real) ?: 'Not set';

        if (!$this->investor || $real === 'Not set') {
            return $real;
        }

        $list = &$this->masks[$kind];
        $list ??= [];

        if (!isset($list[$real])) {
            $n = count($list);
            $list[$real] = $kind === 'client' ? 'Client ' . self::letters($n) : ucfirst($kind) . ' ' . ($n + 1);
        }

        return $list[$real];
    }

    private static function letters(int $n): string
    {
        $s = '';
        do {
            $s = chr(65 + $n % 26) . $s;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);

        return $s;
    }

    private function d(Carbon $c): string
    {
        return $c->toDateString();
    }

    /** Store times (UTC) for a company-time range. */
    private function utc(Carbon $c): Carbon
    {
        return $c->copy()->setTimezone(config('app.timezone'));
    }

    private function has(string $table): bool
    {
        return Schema::hasTable($table);
    }

    // ------------------------------------------------------------------ revenue (issued invoices)

    private function issued()
    {
        // as the Executive Dashboard counts them: issued, not drafts or cancelled
        return DB::table('invoices as i')->where('i.company_id', $this->company)->whereNotIn('i.status', ['draft', 'canceled']);
    }

    private function invoicedBetween(Carbon $from, Carbon $to): float
    {
        return (float) $this->issued()->whereBetween('i.issue_date', [$this->d($from), $this->d($to)])->sum(DB::raw('i.total * COALESCE(NULLIF(i.exchange_rate, 0), 1)'));
    }

    public function revenue(): array
    {
        [$lyFrom, $lyTo] = $this->lastYear();
        $now = $this->invoicedBetween($this->from, $this->to);
        $prev = $this->invoicedBetween($this->prevFrom, $this->prevTo);
        $ly = $this->invoicedBetween($lyFrom, $lyTo);
        $inPeriod = $this->issued()->whereBetween('i.issue_date', [$this->d($this->from), $this->d($this->to)]);

        // twelve months ending with the period's last month, against the same months a year before
        $end = $this->to->copy()->startOfMonth();
        $start = $end->copy()->subMonths(11);
        $byMonth = $this->issued()->whereBetween('i.issue_date', [$this->d($start->copy()->subYear()), $this->d($end->copy()->endOfMonth())])
            ->selectRaw("DATE_FORMAT(i.issue_date, '%Y-%m') as ym, sum(i.total * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as t")->groupBy('ym')->pluck('t', 'ym');
        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $months[] = ['label' => $m->translatedFormat('M y'), 'now' => (float) ($byMonth[$m->format('Y-m')] ?? 0), 'ly' => (float) ($byMonth[$m->copy()->subYear()->format('Y-m')] ?? 0)];
        }

        $clients = (clone $inPeriod)->leftJoin('client_details as c', 'c.user_id', '=', 'i.client_id')->leftJoin('users as u', 'u.id', '=', 'i.client_id')
            ->selectRaw("i.client_id, COALESCE(NULLIF(c.company_name, ''), u.name, 'Not set') as client, sum(i.total * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as total, count(*) as n")
            ->groupBy('i.client_id', 'client')->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['name' => $this->name('client', $r->client), 'total' => (float) $r->total, 'n' => (int) $r->n, 'share' => $now > 0 ? round($r->total / $now * 100, 1) : 0])->all();

        $divisions = (clone $inPeriod)->leftJoin('projects as p', 'p.id', '=', 'i.project_id')->leftJoin('teams as t', 't.id', '=', 'p.team_id')
            ->selectRaw("COALESCE(t.team_name, CASE WHEN i.project_id IS NULL THEN 'No project' ELSE 'No Division' END) as name, sum(i.total * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as total")
            ->groupBy('name')->orderByDesc('total')->get()->map(fn ($r) => ['name' => $r->name, 'total' => (float) $r->total])->all();

        // what is owed now (not tied to the period)
        $open = DB::table('invoices as i')->where('i.company_id', $this->company)->whereIn('i.status', ['unpaid', 'partial']);
        $owed = 'coalesce(nullif(i.due_amount, 0), i.total) * COALESCE(NULLIF(i.exchange_rate, 0), 1)';
        $todayStr = $this->d($this->today);
        $ageing = ['Not due' => 0.0, '1–30 days' => 0.0, '31–60 days' => 0.0, '61–90 days' => 0.0, '90+ days' => 0.0];
        foreach ((clone $open)->get(['i.due_date', 'i.total', 'i.due_amount', 'i.exchange_rate']) as $inv) {
            $late = $inv->due_date ? (int) Carbon::parse($inv->due_date)->diffInDays($this->today, false) : 0;
            $key = $late <= 0 ? 'Not due' : ($late <= 30 ? '1–30 days' : ($late <= 60 ? '31–60 days' : ($late <= 90 ? '61–90 days' : '90+ days')));
            $ageing[$key] += (float) ($inv->due_amount > 0 ? $inv->due_amount : $inv->total) * ((float) $inv->exchange_rate ?: 1);
        }
        $overdueClients = (clone $open)->where('i.due_date', '<', $todayStr)->leftJoin('client_details as c', 'c.user_id', '=', 'i.client_id')->leftJoin('users as u', 'u.id', '=', 'i.client_id')
            ->selectRaw("COALESCE(NULLIF(c.company_name, ''), u.name, 'Not set') as client, sum($owed) as owed, count(*) as n, min(i.due_date) as oldest")
            ->groupBy('client')->orderByDesc('owed')->limit(6)->get()
            ->map(fn ($r) => ['name' => $this->name('client', $r->client), 'owed' => (float) $r->owed, 'n' => (int) $r->n,
                'days' => (int) Carbon::parse($r->oldest)->diffInDays($this->today)])->all();

        return [
            'invoiced' => $now, 'prev' => $prev, 'ly' => $ly,
            'count' => (clone $inPeriod)->count(),
            'gst' => (float) (clone $inPeriod)->sum(DB::raw('(coalesce(i.cgst, 0) + coalesce(i.sgst, 0) + coalesce(i.igst, 0)) * COALESCE(NULLIF(i.exchange_rate, 0), 1)')),
            'months' => $months, 'clients' => $clients, 'divisions' => $divisions,
            'topShare' => $clients[0]['share'] ?? null,
            'top5Share' => $now > 0 ? round(array_sum(array_column(array_slice($clients, 0, 5), 'total')) / $now * 100, 1) : null,
            'outstanding' => (float) (clone $open)->sum(DB::raw($owed)),
            'overdue' => (float) (clone $open)->where('i.due_date', '<', $todayStr)->sum(DB::raw($owed)),
            'overdueCount' => (clone $open)->where('i.due_date', '<', $todayStr)->count(),
            'ageing' => $ageing, 'overdueClients' => $overdueClients,
            // average billing a month over the last six full months (for the order book cover)
            'monthlyRun' => round($this->invoicedBetween($this->today->copy()->startOfMonth()->subMonths(6), $this->today->copy()->startOfMonth()->subDay()) / 6, 2),
        ];
    }

    // ------------------------------------------------------------------ sales and the order book (CRM)

    public function sales(): ?array
    {
        if (!$this->has('crm_leads') || !class_exists(\AppModules\CrmEngage\Services\Dashboards::class)) {
            return null;
        }

        $dash = \AppModules\CrmEngage\Services\Dashboards::class;
        $head = $dash::headline(null, $this->from, $this->to);
        $headPrev = $dash::headline(null, $this->prevFrom, $this->prevTo);
        $out = ['leads' => $head, 'leadsPrev' => $headPrev, 'sources' => array_slice($dash::quality('source', null, $this->from, $this->to), 0, 8)];

        // opportunities: open pipeline by stage, won / lost in the period
        $out['pipeline'] = null;
        if ($this->has('crm_opportunities') && class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class)) {
            $stages = \AppModules\CrmOpportunities\Services\Opportunities::STAGES;
            $openStages = \AppModules\CrmOpportunities\Services\Opportunities::OPEN;
            $rows = DB::table('crm_opportunities')->where('company_id', $this->company)->whereNull('deleted_at')
                ->get(['stage', 'estimated_value', 'currency', 'probability', 'closed_at', 'created_at'])
                ->map(function ($r) use ($stages) {
                    $r->value = (float) (\AppModules\CrmEngage\Services\Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0);
                    $r->prob = $r->probability !== null ? (int) $r->probability : (int) ($stages[$r->stage][2] ?? 0);

                    return $r;
                });
            $closedIn = fn ($r, $f, $t) => $r->closed_at && Carbon::parse($r->closed_at, config('app.timezone'))->between($this->utc($f), $this->utc($t));
            $open = $rows->whereIn('stage', $openStages);
            $won = $rows->where('stage', 'closed_won')->filter(fn ($r) => $closedIn($r, $this->from, $this->to));
            $lost = $rows->where('stage', 'closed_lost')->filter(fn ($r) => $closedIn($r, $this->from, $this->to));
            $wonPrev = $rows->where('stage', 'closed_won')->filter(fn ($r) => $closedIn($r, $this->prevFrom, $this->prevTo));

            $out['pipeline'] = [
                'stages' => collect($openStages)->map(fn ($s) => ['label' => $stages[$s][0], 'colour' => $stages[$s][1], 'count' => $open->where('stage', $s)->count(),
                    'value' => (float) $open->where('stage', $s)->sum('value'), 'weighted' => (float) $open->where('stage', $s)->sum(fn ($r) => $r->value * $r->prob / 100)])->all(),
                'openCount' => $open->count(), 'openValue' => (float) $open->sum('value'), 'weighted' => (float) $open->sum(fn ($r) => $r->value * $r->prob / 100),
                'created' => $rows->filter(fn ($r) => Carbon::parse($r->created_at, config('app.timezone'))->between($this->utc($this->from), $this->utc($this->to)))->count(),
                'won' => $won->count(), 'wonValue' => (float) $won->sum('value'), 'wonPrev' => (float) $wonPrev->sum('value'),
                'lost' => $lost->count(), 'lostValue' => (float) $lost->sum('value'),
                'winRate' => ($won->count() + $lost->count()) ? (int) round($won->count() / ($won->count() + $lost->count()) * 100) : null,
            ];
        }

        // quotes sent / accepted in the period (latest version of each)
        $out['quotes'] = null;
        if ($this->has('crm_quotes')) {
            $q = DB::table('crm_quotes')->where('company_id', $this->company)->whereNull('deleted_at')->where('is_latest', 1);
            $sent = (clone $q)->whereNotNull('sent_at')->whereBetween('sent_at', [$this->utc($this->from), $this->utc($this->to)])->get(['value', 'currency']);
            $acc = (clone $q)->where('status', 'accepted')->whereBetween('decision_date', [$this->d($this->from), $this->d($this->to)])->get(['value', 'currency']);
            $inr = fn ($rows) => (float) $rows->sum(fn ($r) => \AppModules\CrmEngage\Services\Targets::inr($r->value !== null ? (float) $r->value : null, $r->currency) ?? 0);
            $out['quotes'] = ['sent' => $sent->count(), 'sentValue' => $inr($sent), 'accepted' => $acc->count(), 'acceptedValue' => $inr($acc)];
        }

        // purchase orders: received in the period, and the order book (open POs less what is already invoiced)
        $out['orders'] = null;
        if ($this->has('crm_purchase_orders') && class_exists(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class)) {
            $po = \AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class;
            $rows = DB::table('crm_purchase_orders')->where('company_id', $this->company)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
                ->get(['id', 'value', 'currency', 'exchange_rate', 'status', 'po_date', 'received_date']);
            $day = fn ($r) => $r->received_date ?: $r->po_date;
            $between = fn ($r, $f, $t) => $day($r) && $day($r) >= $this->d($f) && $day($r) <= $this->d($t);
            $invoiced = $this->has('crm_po_projects') ? $po::invoicedAll() : [];
            $open = $rows->whereIn('status', ['received', 'partially_invoiced']);
            $book = (float) $open->sum(fn ($r) => max(0, $po::inr($r) - ($invoiced[$r->id] ?? 0)));
            $inPeriod = $rows->filter(fn ($r) => $between($r, $this->from, $this->to));

            $out['orders'] = [
                'received' => $inPeriod->count(), 'receivedValue' => (float) $inPeriod->sum(fn ($r) => $po::inr($r)),
                'receivedPrev' => (float) $rows->filter(fn ($r) => $between($r, $this->prevFrom, $this->prevTo))->sum(fn ($r) => $po::inr($r)),
                'openCount' => $open->count(), 'book' => $book,
            ];
        }

        // tenders due in the next 30 days
        $out['tenders'] = null;
        if ($this->has('crm_tenders') && class_exists(\AppModules\CrmTenders\Services\Tenders::class)) {
            $due = DB::table('crm_tenders')->where('company_id', $this->company)->whereNull('deleted_at')->whereIn('status', \AppModules\CrmTenders\Services\Tenders::OPEN)
                ->whereBetween('deadline_at', [now()->utc(), now()->addDays(30)->utc()])->get(['estimated_value', 'currency']);
            $open = DB::table('crm_tenders')->where('company_id', $this->company)->whereNull('deleted_at')->whereIn('status', \AppModules\CrmTenders\Services\Tenders::OPEN)->count();
            $out['tenders'] = ['open' => $open, 'due30' => $due->count(),
                'due30Value' => (float) $due->sum(fn ($r) => \AppModules\CrmEngage\Services\Targets::inr($r->estimated_value !== null ? (float) $r->estimated_value : null, $r->currency) ?? 0)];
        }

        // targets of the current quarter
        try {
            $team = $dash::team();
            $out['targets'] = ['quarter' => \AppModules\CrmEngage\Services\Targets::label(...\AppModules\CrmEngage\Services\Targets::current()),
                'target' => (float) collect($team)->sum('target'), 'achieved' => (float) collect($team)->sum('achieved'),
                'people' => collect($team)->filter(fn ($r) => $r['target'] || $r['achieved'])->sortByDesc('achieved')->take(10)
                    ->map(fn ($r) => ['name' => $this->name('person', $r['name']), 'target' => (float) $r['target'], 'achieved' => (float) $r['achieved'], 'pct' => $r['pct']])->values()->all()];
        } catch (\Throwable $e) {
            report($e);
            $out['targets'] = null;
        }

        return $out;
    }

    // ------------------------------------------------------------------ projects

    public function projects(): array
    {
        $work = $this->o()->projects();
        $money = $this->o()->projectMoney();
        $delayed = (int) $work['overdue'];

        // team load for the next four weeks: people on open tasks of active projects
        $load = null;
        try {
            $done = DB::table('taskboard_columns')->where('company_id', $this->company)->where('slug', 'completed')->value('id');
            $ids = DB::table('task_users as tu')->join('tasks as t', 't.id', '=', 'tu.task_id')->join('projects as p', 'p.id', '=', 't.project_id')
                ->where('t.company_id', $this->company)->whereNull('t.deleted_at')->whereNull('p.deleted_at')->whereNotIn('p.status', ['finished', 'canceled'])
                ->when($done, fn ($q) => $q->where('t.board_column_id', '!=', $done))
                ->distinct()->limit(400)->pluck('tu.user_id')->map(fn ($id) => (int) $id)->all();
            if ($ids) {
                $w = (new \App\Services\Tracker\Capacity())->window($ids, $this->today, $this->today->copy()->addDays(27));
                $cap = array_sum(array_column($w, 'capacity'));
                $booked = array_sum(array_column($w, 'booked'));
                $load = ['people' => count($ids), 'capacity' => round($cap), 'booked' => round($booked), 'pct' => $cap > 0 ? (int) round($booked / $cap * 100) : null,
                    'over' => count(array_filter($w, fn ($r) => $r['capacity'] > 0 && $r['booked'] > $r['capacity']))];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'active' => (int) $work['active'], 'finished' => (int) $work['finished'], 'delayed' => $delayed, 'dueSoon' => (int) $work['dueSoon'],
            'onTime' => $work['active'] ? (int) round(($work['active'] - $delayed) / $work['active'] * 100) : null,
            'revenue' => (float) $money['revenue'], 'cost' => (float) $money['cost'], 'profit' => (float) $money['profit'], 'margin' => $money['margin'],
            'rows' => $money['rows']->take(10)->map(fn ($r) => ['name' => $this->name('project', $r->name), 'revenue' => (float) $r->revenue, 'cost' => (float) $r->cost,
                'profit' => (float) $r->profit, 'margin' => $r->margin])->values()->all(),
            'load' => $load,
        ];
    }

    // ------------------------------------------------------------------ people and payroll (read-only)

    public function people(): array
    {
        $h = $this->o()->headcount();
        $trend = $h['trend'];
        $avg = count($trend) ? array_sum(array_column($trend, 'count')) / count($trend) : 0;
        $left12 = array_sum(array_column($trend, 'left'));
        $base = DB::table('employee_details')->where('company_id', $this->company)
            ->whereNotIn('user_id', array_merge(\App\Services\Access\SystemAccounts::ids(), \App\Services\Access\SystemAccounts::testIds()) ?: [0]);
        $joined = (clone $base)->whereBetween('joining_date', [$this->d($this->from), $this->d($this->to)])->count();
        $left = (clone $base)->whereBetween('last_date', [$this->d($this->from), $this->d($this->to)])->count();

        return [
            'active' => (int) $h['active'], 'probation' => (int) $h['probation'], 'leaving' => (int) $h['leaving'],
            'joined' => $joined, 'left' => $left,
            'attrition' => $avg > 0 ? round($left12 / $avg * 100, 1) : null,
            'trend' => $trend,
            'divisions' => collect($h['divisions'])->map(fn ($d) => ['name' => $d->name, 'count' => (int) $d->c])->all(),
            'hiring' => $this->o()->recruitment(),
        ];
    }

    private function payslips()
    {
        return DB::table('payslips')->whereNull('deleted_at')->where('status', '!=', 'revoked')->where('company_id', $this->company)
            ->whereNotIn('user_id', array_merge(\App\Services\Access\SystemAccounts::ids(), \App\Services\Access\SystemAccounts::testIds()) ?: [0]);
    }

    private function payrollBetween(Carbon $from, Carbon $to): array
    {
        $r = $this->payslips()->whereBetween('period_start', [$this->d($from), $this->d($to)])
            ->selectRaw('sum(gross) as gross, sum(coalesce(employer_pf, 0) + coalesce(employer_esi, 0)) as employer, count(*) as slips, count(distinct period_start) as runs')->first();

        return ['ctc' => (float) ($r->gross ?? 0) + (float) ($r->employer ?? 0), 'slips' => (int) ($r->slips ?? 0), 'runs' => (int) ($r->runs ?? 0)];
    }

    public function payroll(): ?array
    {
        if (!$this->has('payslips')) {
            return null;
        }

        [$lyFrom, $lyTo] = $this->lastYear();
        $now = $this->payrollBetween($this->from, $this->to);
        $p = $this->o()->payroll();

        return [
            'ctc' => $now['ctc'], 'runs' => $now['runs'], 'prev' => $this->payrollBetween($this->prevFrom, $this->prevTo)['ctc'], 'ly' => $this->payrollBetween($lyFrom, $lyTo)['ctc'],
            'perHead' => $now['slips'] ? round($now['ctc'] / $now['slips']) : null,   // a month's cost per payslip
            'periods' => array_map(fn ($r) => ['label' => $r->label, 'ctc' => $r->ctc, 'slips' => $r->slips], $p['periods']),
        ];
    }

    // ------------------------------------------------------------------ money: collections, expenses, P&L (Finance)

    private function finance(): bool
    {
        return $this->has('finance_notes') && $this->has('expenses') && Schema::hasColumn('expenses', 'kind') && Schema::hasColumn('payments', 'tds_amount');
    }

    /** One period's P&L lines (without GST). */
    private function pl(Carbon $from, Carbon $to): array
    {
        $f = $this->d($from);
        $t = $this->d($to);
        $sales = (float) $this->issued()->whereBetween('i.issue_date', [$f, $t])->sum(DB::raw('i.sub_total * COALESCE(NULLIF(i.exchange_rate, 0), 1)'));
        $notes = fn ($type) => (float) DB::table('finance_notes')->where('company_id', $this->company)->where('type', $type)->where('status', 'issued')
            ->whereBetween('issue_date', [$f, $t])->sum(DB::raw('sub_total * COALESCE(NULLIF(exchange_rate, 0), 1)'));
        $exp = DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->where('e.company_id', $this->company)
            ->where('e.status', 'approved')->whereBetween('e.purchase_date', [$f, $t]);
        $net = 'e.price - coalesce(e.gst_amount, 0)';
        $debits = $notes('debit');
        $credits = $notes('credit');
        $payroll = $this->has('payslips') ? $this->payrollBetween($from, $to)['ctc'] : 0.0;
        $direct = (float) (clone $exp)->where(fn ($q) => $q->where('c.cost_type', '!=', 'shared')->orWhereNull('c.cost_type'))->sum(DB::raw($net));
        $overhead = (float) (clone $exp)->where('c.cost_type', 'shared')->sum(DB::raw($net));
        $revenue = round($sales + $debits - $credits, 2);
        $profit = round($revenue - $payroll - $direct - $overhead, 2);

        return ['sales' => $sales, 'debits' => $debits, 'credits' => $credits, 'revenue' => $revenue, 'payroll' => $payroll,
            'direct' => $direct, 'overhead' => $overhead, 'expenses' => $direct + $overhead, 'profit' => $profit,
            'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : null];
    }

    public function money(): ?array
    {
        if (!$this->finance()) {
            return null;
        }

        [$lyFrom, $lyTo] = $this->lastYear();
        $f = $this->d($this->from);
        $t = $this->d($this->to);
        $pay = DB::table('payments')->where('company_id', $this->company)->where('status', 'complete')->whereNotNull('receipt_number');
        $collected = fn (Carbon $a, Carbon $b) => (float) (clone $pay)->whereBetween('paid_on', [$this->d($a) . ' 00:00:00', $this->d($b) . ' 23:59:59'])->sum(DB::raw('amount * COALESCE(NULLIF(exchange_rate, 0), 1)'));
        $refunds = (float) DB::table('finance_refunds')->where('company_id', $this->company)->where('status', 'issued')->whereBetween('refund_date', [$f, $t])->sum(DB::raw('amount * COALESCE(NULLIF(exchange_rate, 0), 1)'));
        $notesIn = fn ($type, $col) => (float) DB::table('finance_notes')->where('company_id', $this->company)->where('type', $type)->where('status', 'issued')->whereBetween('issue_date', [$f, $t])->sum(DB::raw('(' . $col . ') * COALESCE(NULLIF(exchange_rate, 0), 1)'));

        // twelve months of P&L to the period's last month
        $end = $this->to->copy()->startOfMonth();
        $start = $end->copy()->subMonths(11);
        $a = $this->d($start);
        $b = $this->d($end->copy()->endOfMonth());
        $ym = fn ($col) => "DATE_FORMAT($col, '%Y-%m')";
        $sales = $this->issued()->whereBetween('i.issue_date', [$a, $b])->selectRaw($ym('i.issue_date') . ' as ym, sum(i.sub_total * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as v')->groupBy('ym')->pluck('v', 'ym');
        $noteRows = DB::table('finance_notes')->where('company_id', $this->company)->where('status', 'issued')->whereBetween('issue_date', [$a, $b])
            ->selectRaw($ym('issue_date') . " as ym, sum(CASE WHEN type = 'credit' THEN -sub_total ELSE sub_total END * COALESCE(NULLIF(exchange_rate, 0), 1)) as v")->groupBy('ym')->pluck('v', 'ym');
        $exp = DB::table('expenses')->where('company_id', $this->company)->where('status', 'approved')->whereBetween('purchase_date', [$a, $b])
            ->selectRaw($ym('purchase_date') . ' as ym, sum(price - coalesce(gst_amount, 0)) as v')->groupBy('ym')->pluck('v', 'ym');
        $wages = $this->has('payslips') ? $this->payslips()->whereBetween('period_start', [$a, $b])
            ->selectRaw($ym('period_start') . ' as ym, sum(gross + coalesce(employer_pf, 0) + coalesce(employer_esi, 0)) as v')->groupBy('ym')->pluck('v', 'ym') : collect();
        $cash = (clone $pay)->whereBetween('paid_on', [$a . ' 00:00:00', $b . ' 23:59:59'])->selectRaw($ym('paid_on') . ' as ym, sum(amount * COALESCE(NULLIF(exchange_rate, 0), 1)) as v')->groupBy('ym')->pluck('v', 'ym');
        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $k = $m->format('Y-m');
            $rev = (float) ($sales[$k] ?? 0) + (float) ($noteRows[$k] ?? 0);
            $cost = (float) ($exp[$k] ?? 0) + (float) ($wages[$k] ?? 0);
            $months[] = ['label' => $m->translatedFormat('M y'), 'revenue' => round($rev), 'cost' => round($cost), 'profit' => round($rev - $cost), 'collected' => round((float) ($cash[$k] ?? 0))];
        }

        $inPeriod = DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->where('e.company_id', $this->company)
            ->where('e.status', 'approved')->whereBetween('e.purchase_date', [$f, $t]);
        $byCategory = (clone $inPeriod)->selectRaw("COALESCE(c.category_name, 'No category') as name, sum(e.price - coalesce(e.gst_amount, 0)) as total")
            ->groupBy('name')->orderByDesc('total')->limit(8)->get()->map(fn ($r) => ['name' => $r->name, 'total' => (float) $r->total])->all();

        $outputGst = (float) $this->issued()->whereBetween('i.issue_date', [$f, $t])->sum(DB::raw('(coalesce(i.cgst, 0) + coalesce(i.sgst, 0) + coalesce(i.igst, 0)) * COALESCE(NULLIF(i.exchange_rate, 0), 1)'))
            + $notesIn('debit', 'cgst + sgst + igst') - $notesIn('credit', 'cgst + sgst + igst');
        $inputGst = (float) (clone $inPeriod)->whereNotNull('e.vendor_gstin')->sum('e.gst_amount');
        $invoiced = (float) $this->issued()->whereBetween('i.issue_date', [$f, $t])->sum(DB::raw('i.total * COALESCE(NULLIF(i.exchange_rate, 0), 1)'));
        $collectedNow = $collected($this->from, $this->to);
        $recurring = DB::table('expenses_recurring')->where('company_id', $this->company)->where('status', 'active')->get(['price', 'rotation'])
            ->sum(fn ($r) => (float) $r->price * (['monthly' => 1, 'quarterly' => 1 / 3, 'half-yearly' => 1 / 6, 'annually' => 1 / 12, 'weekly' => 52 / 12, 'bi-weekly' => 26 / 12, 'daily' => 365 / 12][$r->rotation] ?? 1));
        $toPay = DB::table('expenses')->where('company_id', $this->company)->where('status', 'approved')->whereNull('paid_at');

        return [
            'pl' => $this->pl($this->from, $this->to), 'plPrev' => $this->pl($this->prevFrom, $this->prevTo), 'plLy' => $this->pl($lyFrom, $lyTo),
            'months' => $months,
            'collected' => $collectedNow, 'collectedPrev' => $collected($this->prevFrom, $this->prevTo), 'collectedLy' => $collected($lyFrom, $lyTo),
            'tds' => (float) (clone $pay)->whereBetween('paid_on', [$f . ' 00:00:00', $t . ' 23:59:59'])->sum('tds_amount'),
            'receipts' => (clone $pay)->whereBetween('paid_on', [$f . ' 00:00:00', $t . ' 23:59:59'])->count(),
            'refunds' => $refunds,
            'creditNotes' => $notesIn('credit', 'total'), 'debitNotes' => $notesIn('debit', 'total'),
            'collectionRate' => $invoiced > 0 ? (int) round($collectedNow / $invoiced * 100) : null,
            'byCategory' => $byCategory,
            'outputGst' => round($outputGst, 2), 'inputGst' => round($inputGst, 2),
            'billsToPay' => (float) (clone $toPay)->sum('price'), 'billsToPayCount' => (clone $toPay)->count(),
            'claimsWaiting' => (float) DB::table('expenses')->where('company_id', $this->company)->where('kind', 'claim')->where('status', 'pending')->sum('price'),
            'claimsWaitingCount' => DB::table('expenses')->where('company_id', $this->company)->where('kind', 'claim')->where('status', 'pending')->count(),
            'recurringMonthly' => round($recurring),
        ];
    }

    // ------------------------------------------------------------------ everything

    public function all(): array
    {
        $revenue = $this->revenue();
        $people = $this->people();
        $payroll = $this->payroll();
        $sales = $this->sales();
        $projects = $this->projects();
        $money = $this->money();

        return [
            'revenue' => $revenue, 'people' => $people, 'payroll' => $payroll, 'sales' => $sales, 'projects' => $projects, 'money' => $money,
            'ratios' => [
                'revenuePerHead' => $people['active'] ? round($revenue['invoiced'] / $people['active']) : null,
                'payrollShare' => $payroll && $revenue['invoiced'] > 0 ? round($payroll['ctc'] / $revenue['invoiced'] * 100, 1) : null,
                'bookCover' => $sales && $sales['orders'] && $revenue['monthlyRun'] > 0 ? round($sales['orders']['book'] / $revenue['monthlyRun'], 1) : null,
            ],
        ];
    }
}
