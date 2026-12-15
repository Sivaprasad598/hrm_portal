<?php

namespace AppModules\BoardDashboard\Services;

use Carbon\Carbon;

/**
 * Sample data for the Board Dashboard (?sample=1): made-up figures in exactly the shape BoardFigures::all()
 * gives, so the board can be seen filled in before real invoices, deals and payroll are in.
 *
 * Nothing is read from or written to the database. The page shows a "Sample data" banner the whole time.
 * Numbers follow a steady growth with a seasonal lift in March and a few uneven months, and are the same
 * on every load for the same period (fixed seed).
 */
class BoardSample
{
    private array $rows = [];

    public function __construct(private Carbon $from, private Carbon $to, private Carbon $prevFrom, private Carbon $prevTo)
    {
        mt_srand(crc32('board-sample-' . $to->format('Y-m')));
        $this->rows = $this->months();
    }

    /** 36 months ending with the period's last month, in BoardTrends::raw() shape (plus cost lines for the P&L); months after this one stay empty. */
    private function months(): array
    {
        $end = $this->to->copy()->startOfMonth();
        $rows = [];
        $now = BoardTrends::endMonth($this->to);
        for ($i = 35; $i >= 0; $i--) {
            $m = $end->copy()->subMonths($i);
            $age = 35 - $i;                                    // 0 = oldest
            $future = $m->gt($now);
            $season = [4 => 0.85, 5 => 0.9, 6 => 0.95, 7 => 0.95, 8 => 1.0, 9 => 1.05, 10 => 0.95, 11 => 1.0, 12 => 1.1, 1 => 1.05, 2 => 1.1, 3 => 1.4][$m->month];
            $invoiced = round(4200000 * (1 + 0.022 * $age) * $season * (0.88 + mt_rand(0, 24) / 100), -3);
            $collected = round($invoiced * (0.78 + mt_rand(0, 26) / 100), -3);
            $payroll = round(2050000 * (1 + 0.012 * $age), -3);
            $direct = round($invoiced * (0.12 + mt_rand(0, 6) / 100), -3);
            $overhead = round(420000 * (1 + 0.006 * $age) * (0.9 + mt_rand(0, 20) / 100), -3);
            $leads = (int) round((26 + $age * 0.9) * (0.8 + mt_rand(0, 40) / 100));
            $wonCount = max(1, (int) round($leads * (0.12 + mt_rand(0, 8) / 100)));
            $lost = max(1, (int) round($wonCount * (1.2 + mt_rand(0, 10) / 10)) - ($age > 15 ? 1 : 0));
            $rows[] = [
                'ym' => $m->format('Y-m'), 'label' => $m->translatedFormat('M y'), 'date' => $m->copy(),
                'invoiced' => $invoiced, 'collected' => $collected,
                'leads' => $leads, 'won' => round($wonCount * (1150000 + mt_rand(0, 900000)), -4), 'wonCount' => $wonCount, 'lost' => $lost,
                'pos' => round($invoiced * (0.9 + mt_rand(0, 50) / 100), -4),
                'payroll' => $payroll, 'direct' => $direct, 'overhead' => $overhead,
                'headcount' => 150 + (int) round($age * 1.6),
            ];
            if ($future) {
                foreach (['invoiced', 'collected', 'leads', 'won', 'wonCount', 'lost', 'pos', 'payroll', 'direct', 'overhead'] as $k) {
                    $rows[count($rows) - 1][$k] = 0;
                }
            }
        }

        return $rows;
    }

    /** Rows for BoardTrends::build(). */
    public function trendRows(): array
    {
        $end = BoardTrends::endMonth($this->to)->format('Y-m');
        $upto = array_values(array_filter($this->rows, fn ($r) => $r['ym'] <= $end));

        return array_map(fn ($r) => array_intersect_key($r, array_flip(['ym', 'label', 'invoiced', 'collected', 'leads', 'won', 'wonCount', 'lost', 'pos'])), array_slice($upto, -24));
    }

    /** Sum of one line over months whose first day falls in [a, b]. */
    private function sum(string $key, Carbon $a, Carbon $b): float
    {
        $from = $a->copy()->startOfMonth();

        return (float) collect($this->rows)->filter(fn ($r) => $r['date']->gte($from) && $r['date']->lte($b))->sum($key);
    }

    /** Same, falling back to an estimate when the range starts before the 24 sample months. */
    private function sumOrEstimate(string $key, Carbon $a, Carbon $b): float
    {
        $first = $this->rows[0]['date'];
        if ($a->copy()->startOfMonth()->gte($first)) {
            return $this->sum($key, $a, $b);
        }
        $months = max(1, $a->copy()->startOfMonth()->diffInMonths($b->copy()->startOfMonth()) + 1);

        return round((float) $this->rows[0][$key] * 0.9 * $months, -3);
    }

    private function pl(Carbon $a, Carbon $b): array
    {
        $sales = round($this->sumOrEstimate('invoiced', $a, $b) / 1.18, -3);
        $debits = round($sales * 0.004, -3);
        $credits = round($sales * 0.011, -3);
        $revenue = $sales + $debits - $credits;
        $payroll = $this->sumOrEstimate('payroll', $a, $b);
        $direct = $this->sumOrEstimate('direct', $a, $b);
        $overhead = $this->sumOrEstimate('overhead', $a, $b);
        $profit = $revenue - $payroll - $direct - $overhead;

        return ['sales' => $sales, 'debits' => $debits, 'credits' => $credits, 'revenue' => $revenue, 'payroll' => $payroll, 'direct' => $direct,
            'overhead' => $overhead, 'expenses' => $direct + $overhead, 'profit' => $profit, 'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : null];
    }

    public function all(): array
    {
        $ly = [$this->from->copy()->subYear(), $this->to->copy()->subYear()];
        $last12 = array_slice($this->rows, -12);
        $prev12 = array_slice($this->rows, -24, 12);
        $nowYm = BoardTrends::endMonth($this->to)->format('Y-m');
        $past = array_values(array_filter($this->rows, fn ($r) => $r['ym'] <= $nowYm));
        $latest = end($past);

        $invoiced = $this->sum('invoiced', $this->from, $this->to);
        $clientNames = ['Sample Client A', 'Sample Client B', 'Sample Client C', 'Sample Client D', 'Sample Client E', 'Sample Client F', 'Sample Client G', 'Sample Client H'];
        $shares = [0.24, 0.17, 0.13, 0.1, 0.08, 0.06, 0.05, 0.04];
        $clients = [];
        foreach ($clientNames as $i => $n) {
            $clients[] = ['name' => $n, 'total' => round($invoiced * $shares[$i], -3), 'n' => 3 + (8 - $i) * 2, 'share' => round($shares[$i] * 100, 1)];
        }
        $divisions = [];
        foreach (['Survey' => 0.34, 'GIS & Mapping' => 0.27, 'Engineering Design' => 0.21, 'Field Services' => 0.12, 'No project' => 0.06] as $n => $s) {
            $divisions[] = ['name' => $n, 'total' => round($invoiced * $s, -3)];
        }
        $ageing = ['Not due' => 6850000.0, '1–30 days' => 3120000.0, '31–60 days' => 1460000.0, '61–90 days' => 720000.0, '90+ days' => 1180000.0];
        $outstanding = array_sum($ageing);
        $overdue = $outstanding - $ageing['Not due'];
        $monthlyRun = round(array_sum(array_column(array_slice($past, -7, 6), 'invoiced')) / 6, 2);

        $revenue = [
            'invoiced' => $invoiced, 'prev' => $this->sumOrEstimate('invoiced', $this->prevFrom, $this->prevTo), 'ly' => $this->sumOrEstimate('invoiced', $ly[0], $ly[1]),
            'count' => (int) max(1, round($invoiced / 310000)), 'gst' => round($invoiced / 1.18 * 0.18, -3),
            'months' => array_map(fn ($r, $p) => ['label' => $r['label'], 'now' => $r['invoiced'], 'ly' => $p['invoiced']], $last12, $prev12),
            'clients' => $clients, 'divisions' => $divisions, 'topShare' => $clients[0]['share'], 'top5Share' => round(array_sum(array_slice($shares, 0, 5)) * 100, 1),
            'outstanding' => $outstanding, 'overdue' => $overdue, 'overdueCount' => 19, 'ageing' => $ageing,
            'overdueClients' => [
                ['name' => 'Sample Client D', 'owed' => 1640000.0, 'n' => 4, 'days' => 104],
                ['name' => 'Sample Client B', 'owed' => 1210000.0, 'n' => 3, 'days' => 58],
                ['name' => 'Sample Client G', 'owed' => 870000.0, 'n' => 5, 'days' => 41],
                ['name' => 'Sample Client E', 'owed' => 640000.0, 'n' => 2, 'days' => 33],
                ['name' => 'Sample Client H', 'owed' => 410000.0, 'n' => 3, 'days' => 19],
                ['name' => 'Sample Client C', 'owed' => 260000.0, 'n' => 2, 'days' => 9],
            ],
            'monthlyRun' => $monthlyRun,
        ];

        $headNow = $latest['headcount'];
        $trend = array_map(fn ($r) => ['label' => $r['label'], 'count' => $r['headcount'], 'joined' => 3 + ($r['date']->month % 4), 'left' => 1 + ($r['date']->month % 3)], array_slice($past, -12));
        $people = [
            'active' => $headNow, 'probation' => 14, 'leaving' => 3,
            'joined' => array_sum(array_column(array_slice($trend, -3), 'joined')), 'left' => array_sum(array_column(array_slice($trend, -3), 'left')),
            'attrition' => round(array_sum(array_column($trend, 'left')) / max(1, $headNow) * 100, 1), 'trend' => $trend,
            'divisions' => [['name' => 'Survey', 'count' => 62], ['name' => 'GIS & Mapping', 'count' => 48], ['name' => 'Engineering Design', 'count' => 37],
                ['name' => 'Field Services', 'count' => 33], ['name' => 'Finance & Admin', 'count' => 14], ['name' => 'Sales', 'count' => 11]],
            'hiring' => ['positions' => 6, 'openings' => 14, 'pipeline' => 58, 'interviews' => 17, 'offers' => 5, 'joined' => 4],
        ];

        $ctc = $this->sum('payroll', $this->from, $this->to);
        $payroll = [
            'ctc' => $ctc, 'runs' => count(array_filter($past, fn ($r) => $r['date']->gte($this->from->copy()->startOfMonth()) && $r['date']->lte($this->to))),
            'prev' => $this->sumOrEstimate('payroll', $this->prevFrom, $this->prevTo), 'ly' => $this->sumOrEstimate('payroll', $ly[0], $ly[1]),
            'perHead' => (int) round($latest['payroll'] / max(1, $headNow)),
            'periods' => array_map(fn ($r) => ['label' => $r['label'], 'ctc' => $r['payroll'], 'slips' => $r['headcount']], array_slice($past, -6)),
        ];

        $leadsNow = (int) $this->sum('leads', $this->from, $this->to);
        $leadsPrev = (int) $this->sumOrEstimate('leads', $this->prevFrom, $this->prevTo);
        $head = fn (int $n) => ['leads' => $n, 'qualified' => (int) round($n * 0.46), 'rate' => 46, 'converted' => (int) round($n * 0.18),
            'converted_value' => round($n * 0.18 * 1400000, -4), 'open' => (int) round($n * 0.31), 'open_value' => round($n * 0.31 * 1100000, -4),
            'overdue' => (int) round($n * 0.05), 'stale' => (int) round($n * 0.07)];
        $won = (int) $this->sum('wonCount', $this->from, $this->to);
        $lost = (int) $this->sum('lost', $this->from, $this->to);
        $stages = [['Discover', '#0ba5ec', 18, 21500000, 10], ['Qualify', '#3d78e3', 13, 17800000, 25], ['Propose', '#7a5af8', 9, 14600000, 50], ['Negotiate', '#f79009', 5, 9200000, 75]];
        $sales = [
            'leads' => $head($leadsNow), 'leadsPrev' => $head($leadsPrev),
            'sources' => [
                ['label' => 'Referral', 'leads' => (int) round($leadsNow * 0.29), 'rate' => 31, 'converted' => (int) round($leadsNow * 0.09), 'value' => round($leadsNow * 0.09 * 1600000, -4)],
                ['label' => 'Tender portal', 'leads' => (int) round($leadsNow * 0.24), 'rate' => 18, 'converted' => (int) round($leadsNow * 0.04), 'value' => round($leadsNow * 0.04 * 2900000, -4)],
                ['label' => 'Website', 'leads' => (int) round($leadsNow * 0.2), 'rate' => 12, 'converted' => (int) round($leadsNow * 0.02), 'value' => round($leadsNow * 0.02 * 800000, -4)],
                ['label' => 'Existing client', 'leads' => (int) round($leadsNow * 0.15), 'rate' => 44, 'converted' => (int) round($leadsNow * 0.07), 'value' => round($leadsNow * 0.07 * 1300000, -4)],
                ['label' => 'WhatsApp', 'leads' => (int) round($leadsNow * 0.12), 'rate' => 21, 'converted' => (int) round($leadsNow * 0.03), 'value' => round($leadsNow * 0.03 * 900000, -4)],
            ],
            'pipeline' => [
                'stages' => array_map(fn ($s) => ['label' => $s[0], 'colour' => $s[1], 'count' => $s[2], 'value' => (float) $s[3], 'weighted' => round($s[3] * $s[4] / 100)], $stages),
                'openCount' => array_sum(array_column($stages, 2)), 'openValue' => (float) array_sum(array_column($stages, 3)),
                'weighted' => (float) array_sum(array_map(fn ($s) => round($s[3] * $s[4] / 100), $stages)),
                'created' => (int) round($leadsNow * 0.3), 'won' => $won, 'wonValue' => $this->sum('won', $this->from, $this->to),
                'wonPrev' => $this->sumOrEstimate('won', $this->prevFrom, $this->prevTo), 'lost' => $lost, 'lostValue' => round($lost * 1300000, -4),
                'winRate' => ($won + $lost) ? (int) round($won / ($won + $lost) * 100) : null,
            ],
            'quotes' => ['sent' => (int) round($leadsNow * 0.22), 'sentValue' => round($leadsNow * 0.22 * 1500000, -4), 'accepted' => $won, 'acceptedValue' => $this->sum('won', $this->from, $this->to)],
            'orders' => ['received' => $won, 'receivedValue' => $this->sum('pos', $this->from, $this->to), 'receivedPrev' => $this->sumOrEstimate('pos', $this->prevFrom, $this->prevTo),
                'openCount' => 23, 'book' => round($monthlyRun * 7.4, -4)],
            'tenders' => ['open' => 11, 'due30' => 4, 'due30Value' => 38500000],
            'targets' => ['quarter' => 'This quarter', 'target' => 52000000, 'achieved' => 41300000, 'people' => [
                ['name' => 'Sample Seller 1', 'target' => 15000000, 'achieved' => 14200000, 'pct' => 95],
                ['name' => 'Sample Seller 2', 'target' => 12000000, 'achieved' => 10100000, 'pct' => 84],
                ['name' => 'Sample Seller 3', 'target' => 10000000, 'achieved' => 7400000, 'pct' => 74],
                ['name' => 'Sample Seller 4', 'target' => 9000000, 'achieved' => 5900000, 'pct' => 66],
                ['name' => 'Sample Seller 5', 'target' => 6000000, 'achieved' => 3700000, 'pct' => 62],
            ]],
        ];

        $projRows = [];
        foreach ([['Sample Project 1', 9800000, 6900000], ['Sample Project 2', 7600000, 5100000], ['Sample Project 3', 6100000, 4900000], ['Sample Project 4', 5200000, 3300000],
            ['Sample Project 5', 4400000, 4700000], ['Sample Project 6', 3900000, 2600000], ['Sample Project 7', 3100000, 2200000], ['Sample Project 8', 2400000, 1500000]] as [$n, $r, $c]) {
            $projRows[] = ['name' => $n, 'revenue' => (float) $r, 'cost' => (float) $c, 'profit' => (float) ($r - $c), 'margin' => round(($r - $c) / $r * 100, 1)];
        }
        $pr = array_sum(array_column($projRows, 'revenue'));
        $pc = array_sum(array_column($projRows, 'cost'));
        $projects = [
            'active' => 34, 'finished' => 12, 'delayed' => 5, 'dueSoon' => 7, 'onTime' => 85,
            'revenue' => (float) $pr, 'cost' => (float) $pc, 'profit' => (float) ($pr - $pc), 'margin' => round(($pr - $pc) / $pr * 100, 1),
            'rows' => $projRows, 'load' => ['people' => 141, 'capacity' => 22560, 'booked' => 19870, 'pct' => 88, 'over' => 9],
        ];

        $pl = $this->pl($this->from, $this->to);
        $collected = $this->sum('collected', $this->from, $this->to);
        $money = [
            'pl' => $pl, 'plPrev' => $this->pl($this->prevFrom, $this->prevTo), 'plLy' => $this->pl($ly[0], $ly[1]),
            'months' => array_map(function ($r) {
                $rev = round($r['invoiced'] / 1.18, -3);
                $cost = $r['payroll'] + $r['direct'] + $r['overhead'];

                return ['label' => $r['label'], 'revenue' => $rev, 'cost' => $cost, 'profit' => $rev - $cost, 'collected' => $r['collected']];
            }, $last12),
            'collected' => $collected, 'collectedPrev' => $this->sumOrEstimate('collected', $this->prevFrom, $this->prevTo), 'collectedLy' => $this->sumOrEstimate('collected', $ly[0], $ly[1]),
            'tds' => round($collected * 0.018, -3), 'receipts' => (int) max(1, round($collected / 280000)), 'refunds' => 85000.0,
            'creditNotes' => $pl['credits'], 'debitNotes' => $pl['debits'], 'collectionRate' => $invoiced > 0 ? round($collected / $invoiced * 100, 1) : null,
            'byCategory' => [['name' => 'Travel & site visits', 'total' => round($pl['direct'] * 0.42, -3)], ['name' => 'Equipment hire', 'total' => round($pl['direct'] * 0.31, -3)],
                ['name' => 'Rent & utilities', 'total' => round($pl['overhead'] * 0.46, -3)], ['name' => 'Software', 'total' => round($pl['overhead'] * 0.22, -3)],
                ['name' => 'Subcontractors', 'total' => round($pl['direct'] * 0.27, -3)], ['name' => 'Office & admin', 'total' => round($pl['overhead'] * 0.32, -3)]],
            'outputGst' => $revenue['gst'], 'inputGst' => round($pl['expenses'] * 0.12, -3),
            'billsToPay' => 1840000.0, 'billsToPayCount' => 12, 'claimsWaiting' => 236000.0, 'claimsWaitingCount' => 9, 'recurringMonthly' => 515000,
        ];

        return [
            'revenue' => $revenue, 'people' => $people, 'payroll' => $payroll, 'sales' => $sales, 'projects' => $projects, 'money' => $money,
            'ratios' => [
                'revenuePerHead' => $people['active'] ? round($revenue['invoiced'] / $people['active']) : null,
                'payrollShare' => $revenue['invoiced'] > 0 ? round($payroll['ctc'] / $revenue['invoiced'] * 100, 1) : null,
                'bookCover' => $revenue['monthlyRun'] > 0 ? round($sales['orders']['book'] / $revenue['monthlyRun'], 1) : null,
            ],
        ];
    }
}
