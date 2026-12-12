@extends('layouts.app')

{{-- Dashboard -> Board Dashboard (BoardDashboardController, figures from BoardFigures): the period's numbers
     for the CEO, the CFO and investors, against the previous period and the same period last year.
     Investor view = names hidden. Print = a clean board pack. --}}
@section('content')
@php
    $t = fn ($s) => function_exists('__t') ? __t($s) : $s;
    $inr = fn ($v) => ((float) $v < 0 ? '-' : '') . '₹' . \App\Services\Payroll\SalaryRevisionLetter::inr(abs(round((float) $v)));
    // ₹ in lakh / crore for the big numbers
    $short = function ($v) use ($inr) {
        if ($v === null) { return '—'; }
        $v = (float) $v;
        $sign = $v < 0 ? '-' : '';
        if (abs($v) >= 10000000) { return $sign . '₹' . rtrim(rtrim(number_format(abs($v) / 10000000, 2), '0'), '.') . ' Cr'; }
        if (abs($v) >= 100000) { return $sign . '₹' . rtrim(rtrim(number_format(abs($v) / 100000, 2), '0'), '.') . ' L'; }
        return $inr($v);
    };
    $pct = fn ($now, $before) => \AppModules\BoardDashboard\Services\BoardFigures::change($now === null ? null : (float) $now, $before === null ? null : (float) $before);
    // a change chip: ▲ 12.5% vs last year (green up, red down; $goodWhenUp false for costs)
    $chip = function ($change, string $vs, bool $goodWhenUp = true) use ($t) {
        if ($change === null) { return '<span class="bd-chg is-flat">— ' . e($t($vs)) . '</span>'; }
        $up = $change >= 0;
        $tone = $change == 0 ? 'is-flat' : (($up === $goodWhenUp) ? 'is-good' : 'is-bad');
        return '<span class="bd-chg ' . $tone . '">' . ($up ? '▲' : '▼') . ' ' . abs($change) . '% ' . e($t($vs)) . '</span>';
    };
    // a small line of values (inline SVG)
    $spark = function (array $values, string $colour) {
        $values = array_values(array_map('floatval', $values));
        if (count($values) < 2 || max($values) <= 0) { return ''; }
        $max = max($values); $min = min(0, min($values)); $w = 120; $h = 30; $n = count($values) - 1;
        $pts = collect($values)->map(fn ($v, $i) => round($i / $n * $w, 1) . ',' . round($h - 2 - ($v - $min) / max(1, $max - $min) * ($h - 4), 1))->implode(' ');
        return '<svg class="bd-spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true"><polyline fill="none" stroke="' . $colour . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="' . $pts . '"/></svg>';
    };
    $link = fn (array $change) => route('board-dashboard.index', array_filter(array_merge($params, $change), fn ($v) => $v !== null && $v !== ''));

    $rev = $f['revenue'];
    $sales = $f['sales'];
    $proj = $f['projects'];
    $ppl = $f['people'];
    $pay = $f['payroll'];
    $ratio = $f['ratios'];
    $pipe = $sales['pipeline'] ?? null;
    $orders = $sales['orders'] ?? null;
    $vsPrev = 'vs ' . $prevLabel;
    $money = $f['money'] ?? null;
    $pl = $money['pl'] ?? null;

    $kpis = [
        ['Invoiced', $short($rev['invoiced']), $rev['count'] . ' ' . $t('invoices') . ' · GST ' . $short($rev['gst']), '#3d78e3', 'bi-receipt',
            [$chip($pct($rev['invoiced'], $rev['prev']), $vsPrev), $chip($pct($rev['invoiced'], $rev['ly']), 'vs last year')], $spark(array_column($rev['months'], 'now'), '#3d78e3')],
        ['Collected', $money ? $short($money['collected']) : '—', $money ? ($money['collectionRate'] !== null ? $money['collectionRate'] . '% ' . $t('of invoiced') : $money['receipts'] . ' ' . $t('receipts')) . ($money['tds'] > 0 ? ' · TDS ' . $short($money['tds']) : '') : $t('not set up'), '#039855', 'bi-cash-coin',
            $money ? [$chip($pct($money['collected'], $money['collectedPrev']), $vsPrev), $chip($pct($money['collected'], $money['collectedLy']), 'vs last year')] : [], $money ? $spark(array_column($money['months'], 'collected'), '#039855') : ''],
        ['Operating profit', $pl ? $short($pl['profit']) : '—', $pl ? ($pl['margin'] !== null ? $pl['margin'] . '% ' . $t('margin') . ' · ' : '') . $t('revenue less payroll and expenses') : $t('not set up'), $pl && $pl['profit'] < 0 ? '#f04438' : '#067647', 'bi-graph-up-arrow',
            $pl ? [$chip($pct($pl['profit'], $money['plPrev']['profit']), $vsPrev), $chip($pct($pl['profit'], $money['plLy']['profit']), 'vs last year')] : [], $money ? $spark(array_column($money['months'], 'profit'), '#067647') : ''],
        ['Unpaid invoices', $short($rev['outstanding']), $short($rev['overdue']) . ' ' . $t('overdue') . ' · ' . $rev['overdueCount'] . ' ' . $t('invoices'), '#f79009', 'bi-hourglass-split', [], ''],
        ['Order book', $orders ? $short($orders['book']) : '—', $orders ? $orders['openCount'] . ' ' . $t('open POs') . ($ratio['bookCover'] !== null ? ' · ' . $ratio['bookCover'] . ' ' . $t('months of billing') : '') : $t('not set up'), '#12a26a', 'bi-journal-check', [], ''],
        ['Weighted pipeline', $pipe ? $short($pipe['weighted']) : '—', $pipe ? $pipe['openCount'] . ' ' . $t('open opportunities') . ' · ' . $short($pipe['openValue']) : $t('not set up'), '#7a5af8', 'bi-funnel', [], ''],
        ['Deals won', $pipe ? $short($pipe['wonValue']) : '—', $pipe ? $pipe['won'] . ' ' . $t('won') . ' · ' . ($pipe['winRate'] !== null ? $pipe['winRate'] . '% ' . $t('win rate') : $t('no deals closed')) : $t('not set up'), '#039855', 'bi-trophy',
            $pipe ? [$chip($pct($pipe['wonValue'], $pipe['wonPrev']), $vsPrev)] : [], ''],
        ['POs received', $orders ? $short($orders['receivedValue']) : '—', $orders ? $orders['received'] . ' ' . $t('purchase orders') : $t('not set up'), '#0b8ec9', 'bi-file-earmark-check',
            $orders ? [$chip($pct($orders['receivedValue'], $orders['receivedPrev']), $vsPrev)] : [], ''],
        ['Headcount', number_format($ppl['active']), '+' . $ppl['joined'] . ' ' . $t('joined') . ' · ' . $ppl['left'] . ' ' . $t('left') . ' ' . $t('in the period'), '#cb6b4f', 'bi-people',
            [$chip($pct($ppl['active'], $ppl['trend'][0]['count'] ?? null), 'vs 12 months ago')], $spark(array_column($ppl['trend'], 'count'), '#cb6b4f')],
        ['Attrition', $ppl['attrition'] !== null ? $ppl['attrition'] . '%' : '—', $t('people who left, last 12 months'), '#f04438', 'bi-box-arrow-right', [], ''],
        ['Payroll cost', $pay ? $short($pay['ctc']) : '—', $pay ? ($ratio['payrollShare'] !== null ? $ratio['payrollShare'] . '% ' . $t('of invoiced') : $pay['runs'] . ' ' . $t('pay runs')) : $t('not set up'), '#475467', 'bi-wallet2',
            $pay ? [$chip($pct($pay['ctc'], $pay['prev']), $vsPrev, false), $chip($pct($pay['ctc'], $pay['ly']), 'vs last year', false)] : [], $pay ? $spark(array_column($pay['periods'], 'ctc'), '#475467') : ''],
        ['Expenses', $pl ? $short($pl['expenses']) : '—', $pl ? $short($pl['direct']) . ' ' . $t('direct') . ' · ' . $short($pl['overhead']) . ' ' . $t('overheads') : $t('not set up'), '#b54708', 'bi-receipt-cutoff',
            $pl ? [$chip($pct($pl['expenses'], $money['plPrev']['expenses']), $vsPrev, false), $chip($pct($pl['expenses'], $money['plLy']['expenses']), 'vs last year', false)] : [], ''],
        ['GST payable (estimate)', $money ? $short($money['outputGst'] - $money['inputGst']) : '—', $money ? $t('output') . ' ' . $short($money['outputGst']) . ' − ' . $t('input') . ' ' . $short($money['inputGst']) : $t('not set up'), '#6172f3', 'bi-bank', [], ''],
        ['Revenue per employee', $short($ratio['revenuePerHead']), $t('invoiced in the period ÷ headcount'), '#0e9384', 'bi-person-badge', [], ''],
        ['Project margin', $proj['margin'] !== null ? $proj['margin'] . '%' : '—', $short($proj['profit']) . ' ' . $t('profit on') . ' ' . $short($proj['revenue']), $proj['profit'] < 0 ? '#f04438' : '#067647', 'bi-pie-chart', [], ''],
        ['Projects on time', $proj['onTime'] !== null ? $proj['onTime'] . '%' : '—', $proj['active'] . ' ' . $t('active') . ' · ' . $proj['delayed'] . ' ' . $t('past deadline'), '#e07b0a', 'bi-kanban', [], ''],
    ];
    $palette = ['#cb6b4f', '#3d78e3', '#12b76a', '#f79009', '#7a5af8', '#0ba5ec', '#ee46bc', '#98a2b3'];
    $empty = fn ($text) => '<div class="ex-empty"><div class="ex-empty-ic"><i class="bi bi-bar-chart"></i></div>' . e($t($text)) . '</div>';
@endphp
@include('project-tracker.partials.dash-styles')

<div class="content-wrapper bd {{ $investor ? 'bd-investor' : '' }}" data-swap-links>

    {{-- Title, the period, the view, and the page's buttons --}}
    <div class="bd-top">
        <div class="bd-title">
            <h2>{{ $t('Board Dashboard') }} @if ($investor)<span class="bd-badge"><i class="bi bi-eye-slash"></i>{{ $t('Investor view') }}</span>@endif</h2>
            <p>{{ company()->company_name }} · <b>{{ $periodLabel }}</b> ({{ $range[0]->format('d M Y') }} – {{ $range[1]->format('d M Y') }}) · {{ $t('compared with the') }} {{ $t($prevLabel) }} {{ $t('and the same period last year') }}</p>
        </div>
        <div class="bd-actions">
            <a href="{{ $link(['view' => $investor ? null : 'investor']) }}" class="btn btn-secondary rounded f-14 bd-btn"><i class="bi {{ $investor ? 'bi-eye' : 'bi-eye-slash' }} mr-1"></i>{{ $investor ? $t('Full view') : $t('Investor view') }}</a>
            <a href="{{ $link(['refresh' => 1]) }}" class="btn btn-secondary rounded f-14 bd-btn" title="{{ $t('Figures are kept for 10 minutes') }}"><i class="bi bi-arrow-clockwise mr-1"></i>{{ $t('Refresh') }}</a>
            <button type="button" class="btn btn-secondary rounded f-14 bd-btn" data-bd-print><i class="bi bi-printer mr-1"></i>{{ $t('Print / PDF') }}</button>
            @includeIf('arowanaassist::launcher')
        </div>
    </div>

    <div class="bd-periods">
        <div class="ex-switch" role="tablist">
            @foreach (\AppModules\BoardDashboard\Services\BoardFigures::PERIODS as $key => $name)
                @continue($key === 'custom')
                <a href="{{ $link(['period' => $key, 'from' => null, 'to' => null]) }}" class="{{ $periodKey === $key ? 'is-on' : '' }}">{{ $t($name) }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('board-dashboard.index') }}" class="bd-custom {{ $periodKey === 'custom' ? 'is-on' : '' }}" data-bd-custom>
            <input type="hidden" name="period" value="custom">
            @if ($investor)<input type="hidden" name="view" value="investor">@endif
            <label>{{ $t('From') }} <input type="date" name="from" class="form-control" value="{{ $periodKey === 'custom' ? $range[0]->toDateString() : '' }}" required></label>
            <label>{{ $t('To') }} <input type="date" name="to" class="form-control" value="{{ $periodKey === 'custom' ? $range[1]->toDateString() : '' }}" required></label>
        </form>
        <span class="bd-asof">{{ $t('Figures as of') }} {{ $asOf->format('d M Y, h:i a') }}</span>
    </div>

    {{-- Headline numbers --}}
    <div class="bd-kpis">
        @foreach ($kpis as [$label, $value, $sub, $colour, $icon, $chips, $line])
            <div class="bd-kpi" style="--k: {{ $colour }}">
                <div class="bd-kpi-head"><span class="bd-kpi-ic"><i class="bi {{ $icon }}"></i></span><p>{{ $t($label) }}</p></div>
                <h3>{{ $value }}</h3>
                <div class="bd-kpi-sub">{{ $sub }}</div>
                @if ($chips)<div class="bd-kpi-chips">{!! implode('', $chips) !!}</div>@endif
                {!! $line !!}
            </div>
        @endforeach
    </div>

    {{-- ========================= Profit and loss ========================= --}}
    @if ($money)
        @php
            $lines = [
                ['Sales invoiced', 'sales', false, false], ['+ Debit notes', 'debits', false, false], ['− Credit notes', 'credits', false, false],
                ['Net revenue', 'revenue', true, false], ['− Payroll cost', 'payroll', false, true], ['− Direct expenses', 'direct', false, true],
                ['− Overheads', 'overhead', false, true], ['Operating profit', 'profit', true, false],
            ];
        @endphp
        <h4 class="bd-section"><span style="--s: #067647"></span>{{ $t('Profit and loss') }} <small>{{ $t('management view, without GST') }}</small></h4>
        <div class="row">
            <div class="col-xl-5 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-journal-text mr-1"></i>{{ $t('Statement') }}</h5><span class="text-dark-grey f-12">{{ $periodLabel }}</span></div>
                    <div class="table-responsive"><table class="pd-money bd-table bd-pl">
                        <thead><tr><th></th><th>{{ $t('This period') }}</th><th>{{ $t(ucfirst($prevLabel)) }}</th><th>{{ $t('Last year') }}</th></tr></thead>
                        <tbody>
                            @foreach ($lines as [$name, $key, $total, $cost])
                                <tr class="{{ $total ? 'is-total' : '' }}"><td>{{ $t($name) }}</td>
                                    @foreach ([$money['pl'], $money['plPrev'], $money['plLy']] as $col)
                                        <td class="{{ $key === 'profit' && $col['profit'] < 0 ? 'text-danger' : '' }}">{{ $short($col[$key]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr><td>{{ $t('Margin') }}</td>@foreach ([$money['pl'], $money['plPrev'], $money['plLy']] as $col)<td>{{ $col['margin'] !== null ? $col['margin'] . '%' : '—' }}</td>@endforeach</tr>
                        </tbody>
                    </table></div>
                    <div class="bd-note"><i class="bi bi-info-circle"></i>{{ $t('Before depreciation, interest and tax. Payroll is gross pay plus employer PF / ESI; expenses are the approved ones.') }}</div>
                </div>
            </div>
            <div class="col-xl-7 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-bar-chart-line mr-1"></i>{{ $t('Revenue, costs and profit by month') }}</h5><span class="text-dark-grey f-12">{{ $t('12 months to') }} {{ $range[1]->format('M Y') }}</span></div>
                    @if (array_sum(array_map('abs', array_column($money['months'], 'revenue'))) + array_sum(array_column($money['months'], 'cost')) > 0)
                        @include('project-tracker.partials.chart', ['id' => 'bd-pl', 'type' => 'bar', 'labels' => array_column($money['months'], 'label'),
                            'datasets' => [[$t('Net revenue'), array_column($money['months'], 'revenue')], [$t('Costs'), array_column($money['months'], 'cost')], [$t('Profit'), array_column($money['months'], 'profit')], [$t('Collected'), array_column($money['months'], 'collected')]],
                            'colors' => ['#3d78e3', '#f79009', '#12b76a', '#98a2b3'], 'height' => 280, 'format' => 'money'])
                    @else
                        {!! $empty('No invoices, payroll or expenses in these months yet.') !!}
                    @endif
                </div>
            </div>
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-cash-coin mr-1"></i>{{ $t('Collections') }}</h5><span class="text-dark-grey f-12">{{ $t('in the period') }}</span></div>
                    <div class="bd-stats">
                        <div><span>{{ $t('Collected') }}</span><b>{{ $short($money['collected']) }}</b><small>{{ $money['receipts'] }} {{ $t('receipts') }}</small></div>
                        <div><span>{{ $t('Collection rate') }}</span><b>{{ $money['collectionRate'] !== null ? $money['collectionRate'] . '%' : '—' }}</b><small>{{ $t('of invoiced') }}</small></div>
                        <div><span>{{ $t('TDS kept by clients') }}</span><b>{{ $short($money['tds']) }}</b></div>
                        <div><span>{{ $t('Refunded') }}</span><b>{{ $short($money['refunds']) }}</b></div>
                        <div><span>{{ $t('Credit notes') }}</span><b>{{ $short($money['creditNotes']) }}</b></div>
                        <div><span>{{ $t('Debit notes') }}</span><b>{{ $short($money['debitNotes']) }}</b></div>
                    </div>
                </div>
            </div>
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-receipt-cutoff mr-1"></i>{{ $t('Expenses by category') }}</h5><span class="text-dark-grey f-12">{{ $short($pl['expenses']) }} · {{ $t('without GST') }}</span></div>
                    @php $maxC = max(1, collect($money['byCategory'])->max('total')); @endphp
                    @forelse ($money['byCategory'] as $i => $c)
                        <div class="ex-age bd-bar-row"><span title="{{ $c['name'] }}">{{ $c['name'] }}</span>
                            <div class="pd-bar"><span style="width: {{ $c['total'] / $maxC * 100 }}%; background: {{ $palette[$i % 8] }}"></span></div><b>{{ $short($c['total']) }}</b></div>
                    @empty
                        {!! $empty('No expenses in the period.') !!}
                    @endforelse
                </div>
            </div>
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-wallet mr-1"></i>{{ $t('To pay and GST') }}</h5><span class="text-dark-grey f-12">{{ $t('today') }}</span></div>
                    <div class="bd-stats">
                        <div><span>{{ $t('Bills to pay') }}</span><b>{{ $short($money['billsToPay']) }}</b><small>{{ $money['billsToPayCount'] }} {{ $t('approved, not paid') }}</small></div>
                        <div><span>{{ $t('Claims waiting') }}</span><b>{{ $short($money['claimsWaiting']) }}</b><small>{{ $money['claimsWaitingCount'] }} {{ $t('to approve') }}</small></div>
                        <div><span>{{ $t('Recurring a month') }}</span><b>{{ $short($money['recurringMonthly']) }}</b><small>{{ $t('rent, internet ...') }}</small></div>
                        <div><span>{{ $t('Output GST') }}</span><b>{{ $short($money['outputGst']) }}</b><small>{{ $t('in the period') }}</small></div>
                        <div><span>{{ $t('Input GST') }}</span><b>{{ $short($money['inputGst']) }}</b><small>{{ $t('bills with a vendor GSTIN') }}</small></div>
                        <div><span>{{ $t('GST payable (estimate)') }}</span><b>{{ $short($money['outputGst'] - $money['inputGst']) }}</b></div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ========================= Revenue ========================= --}}
    <h4 class="bd-section"><span style="--s: #3d78e3"></span>{{ $t('Revenue') }} <small>{{ $t('issued GST invoices') }}</small></h4>
    <div class="row">
        <div class="col-xl-8 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-bar-chart mr-1"></i>{{ $t('Invoiced by month') }}</h5><span class="text-dark-grey f-12">{{ $t('12 months to') }} {{ $range[1]->format('M Y') }} · {{ $t('against a year before') }}</span></div>
                @if (array_sum(array_column($rev['months'], 'now')) + array_sum(array_column($rev['months'], 'ly')) > 0)
                    @include('project-tracker.partials.chart', ['id' => 'bd-rev', 'type' => 'bar', 'labels' => array_column($rev['months'], 'label'),
                        'datasets' => [[$t('This year'), array_column($rev['months'], 'now')], [$t('Year before'), array_column($rev['months'], 'ly')]],
                        'colors' => ['#3d78e3', '#d0d5dd'], 'height' => 250, 'format' => 'money'])
                @else
                    {!! $empty('No invoices issued in these months yet.') !!}
                @endif
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-buildings mr-1"></i>{{ $t('Top clients') }}</h5><span class="text-dark-grey f-12">{{ $t('invoiced in the period') }}</span></div>
                @forelse (array_slice($rev['clients'], 0, 8) as $i => $c)
                    <div class="ex-age bd-bar-row"><span title="{{ $c['name'] }}">{{ $c['name'] }}</span>
                        <div class="pd-bar"><span style="width: {{ max(2, $c['share']) }}%; background: {{ $palette[$i % 8] }}"></span></div><b>{{ $short($c['total']) }}</b></div>
                @empty
                    {!! $empty('Nothing invoiced in the period.') !!}
                @endforelse
                @if ($rev['topShare'] !== null)
                    <div class="bd-note"><i class="bi bi-info-circle"></i>{{ $t('Biggest client') }}: <b>{{ $rev['topShare'] }}%</b> · {{ $t('top 5') }}: <b>{{ $rev['top5Share'] }}%</b> {{ $t('of invoiced') }}</div>
                @endif
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-diagram-3 mr-1"></i>{{ $t('By Division') }}</h5><span class="text-dark-grey f-12">{{ $t('the invoice\'s project') }}</span></div>
                @php $maxDiv = max(1, collect($rev['divisions'])->max('total')); @endphp
                @forelse (array_slice($rev['divisions'], 0, 8) as $i => $d)
                    <div class="ex-age bd-bar-row"><span title="{{ $d['name'] }}">{{ $t($d['name']) }}</span>
                        <div class="pd-bar"><span style="width: {{ $d['total'] / $maxDiv * 100 }}%; background: {{ $palette[$i % 8] }}"></span></div><b>{{ $short($d['total']) }}</b></div>
                @empty
                    {!! $empty('Nothing invoiced in the period.') !!}
                @endforelse
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-hourglass-split mr-1"></i>{{ $t('Unpaid by age') }}</h5><span class="text-dark-grey f-12">{{ $t('today') }} · {{ $short($rev['outstanding']) }}</span></div>
                @php $maxAge = max(1, max($rev['ageing'])); $ageCol = ['#12b76a', '#fdb022', '#f79009', '#f04438', '#b42318']; @endphp
                @foreach (array_values(array_keys($rev['ageing'])) as $i => $bucket)
                    <div class="ex-age bd-bar-row"><span>{{ $t($bucket) }}</span>
                        <div class="pd-bar"><span style="width: {{ $rev['ageing'][$bucket] / $maxAge * 100 }}%; background: {{ $ageCol[$i] }}"></span></div><b>{{ $short($rev['ageing'][$bucket]) }}</b></div>
                @endforeach
                @unless ($money)<div class="bd-note"><i class="bi bi-info-circle"></i>{{ $t('Payments are not recorded in the portal yet: "unpaid" is every issued invoice not marked paid.') }}</div>@endunless
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-exclamation-triangle mr-1"></i>{{ $t('Overdue clients') }}</h5><span class="text-dark-grey f-12">{{ $short($rev['overdue']) }} · {{ $rev['overdueCount'] }} {{ $t('invoices') }}</span></div>
                @forelse ($rev['overdueClients'] as $c)
                    <div class="ex-row"><div class="ex-row-main"><b class="f-13">{{ $c['name'] }}</b><span class="f-12 text-dark-grey">{{ $c['n'] }} {{ $t('invoices') }} · {{ $t('oldest') }} {{ $c['days'] }} {{ $t('days late') }}</span></div><b class="f-13">{{ $short($c['owed']) }}</b></div>
                @empty
                    {!! $empty('No invoice is past its due date.') !!}
                @endforelse
            </div>
        </div>
    </div>

    {{-- ========================= Sales and order book ========================= --}}
    <h4 class="bd-section"><span style="--s: #12a26a"></span>{{ $t('Sales and order book') }} <small>CRM</small></h4>
    @if (!$sales)
        <div class="pd-card mb-3">{!! $empty('Sales (CRM) is not set up in this portal.') !!}</div>
    @else
        @php
            $funnel = array_values(array_filter([
                ['Leads added', $sales['leads']['leads'], '#0ba5ec'],
                ['Qualified', $sales['leads']['qualified'], '#3d78e3'],
                $pipe ? ['Opportunities', $pipe['created'], '#7a5af8'] : null,
                $sales['quotes'] ? ['Quotes sent', $sales['quotes']['sent'], '#f79009'] : null,
                $orders ? ['POs received', $orders['received'], '#0b8ec9'] : null,
                $pipe ? ['Deals won', $pipe['won'], '#039855'] : null,
            ]));
            $maxF = max(1, max(array_column($funnel, 1)));
        @endphp
        <div class="row">
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-funnel mr-1"></i>{{ $t('Sales funnel') }}</h5><span class="text-dark-grey f-12">{{ $t('in the period') }}</span></div>
                    @foreach ($funnel as [$name, $n, $colour])
                        <div class="bd-funnel"><span>{{ $t($name) }}</span><div class="bd-funnel-bar"><i style="width: {{ max(3, $n / $maxF * 100) }}%; background: {{ $colour }}"></i></div><b>{{ number_format($n) }}</b></div>
                    @endforeach
                    <div class="bd-note"><i class="bi bi-info-circle"></i>{{ $t('Lead to qualified') }}: <b>{{ $sales['leads']['rate'] }}%</b>@if ($pipe && $pipe['winRate'] !== null) · {{ $t('win rate') }}: <b>{{ $pipe['winRate'] }}%</b>@endif</div>
                </div>
            </div>
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-layers mr-1"></i>{{ $t('Pipeline by stage') }}</h5><span class="text-dark-grey f-12">{{ $t('open, today') }}</span></div>
                    @if ($pipe && $pipe['openValue'] > 0)
                        @include('project-tracker.partials.chart', ['id' => 'bd-pipe', 'type' => 'bar', 'labels' => array_map(fn ($s) => $t($s['label']), $pipe['stages']),
                            'datasets' => [[$t('Value'), array_column($pipe['stages'], 'value')], [$t('Weighted'), array_column($pipe['stages'], 'weighted')]],
                            'colors' => ['#c4b5fd', '#7a5af8'], 'height' => 230, 'format' => 'money'])
                    @else
                        {!! $empty('No open opportunities.') !!}
                    @endif
                </div>
            </div>
            <div class="col-xl-4 mb-3">
                <div class="pd-card h-100">
                    @php $tg = $sales['targets'] ?? null; @endphp
                    <div class="pd-head"><h5><i class="bi bi-bullseye mr-1"></i>{{ $t('Target vs achieved') }}</h5><span class="text-dark-grey f-12">{{ $tg['quarter'] ?? '' }}</span></div>
                    @if ($tg && ($tg['target'] > 0 || $tg['achieved'] > 0))
                        @php $tp = $tg['target'] > 0 ? (int) round($tg['achieved'] / $tg['target'] * 100) : null; @endphp
                        <div class="bd-target"><b>{{ $short($tg['achieved']) }}</b> {{ $t('of') }} {{ $short($tg['target']) }}@if ($tp !== null)<span class="bd-chg {{ $tp >= 100 ? 'is-good' : ($tp >= 60 ? 'is-flat' : 'is-bad') }}">{{ $tp }}%</span>@endif</div>
                        <div class="pd-bar mb-3"><span style="width: {{ min(100, $tp ?? 0) }}%; background: #12a26a"></span></div>
                        @foreach ($tg['people'] as $p)
                            <div class="ex-age bd-bar-row"><span title="{{ $p['name'] }}">{{ $p['name'] }}</span>
                                <div class="pd-bar"><span style="width: {{ min(100, $p['pct'] ?? 0) }}%; background: {{ ($p['pct'] ?? 0) >= 100 ? '#12b76a' : '#3d78e3' }}"></span></div><b>{{ $p['pct'] !== null ? $p['pct'] . '%' : $short($p['achieved']) }}</b></div>
                        @endforeach
                    @else
                        {!! $empty('No sales targets set for this quarter.') !!}
                    @endif
                </div>
            </div>
            <div class="col-xl-7 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-signpost-split mr-1"></i>{{ $t('Lead sources') }}</h5><span class="text-dark-grey f-12">{{ $t('leads added in the period') }}</span></div>
                    @if ($sales['sources'])
                        <div class="table-responsive"><table class="pd-money bd-table">
                            <thead><tr><th>{{ $t('Source') }}</th><th>{{ $t('Leads') }}</th><th>{{ $t('Qualified') }}</th><th>{{ $t('Converted') }}</th><th>{{ $t('Converted value') }}</th></tr></thead>
                            <tbody>
                                @foreach ($sales['sources'] as $s)
                                    <tr><td>{{ $s['label'] }}</td><td>{{ $s['leads'] }}</td><td>{{ $s['rate'] }}%</td><td>{{ $s['converted'] }}</td><td>{{ $short($s['value']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @else
                        {!! $empty('No leads added in the period.') !!}
                    @endif
                </div>
            </div>
            <div class="col-xl-5 mb-3">
                <div class="pd-card h-100">
                    <div class="pd-head"><h5><i class="bi bi-clipboard-data mr-1"></i>{{ $t('Bids and quotes') }}</h5></div>
                    <div class="bd-stats">
                        <div><span>{{ $t('Open tenders') }}</span><b>{{ $sales['tenders']['open'] ?? '—' }}</b></div>
                        <div><span>{{ $t('Tenders due in 30 days') }}</span><b>{{ $sales['tenders']['due30'] ?? '—' }}</b><small>{{ $sales['tenders'] ? $short($sales['tenders']['due30Value']) : '' }}</small></div>
                        <div><span>{{ $t('Quotes sent') }}</span><b>{{ $sales['quotes']['sent'] ?? '—' }}</b><small>{{ $sales['quotes'] ? $short($sales['quotes']['sentValue']) : '' }}</small></div>
                        <div><span>{{ $t('Quotes accepted') }}</span><b>{{ $sales['quotes']['accepted'] ?? '—' }}</b><small>{{ $sales['quotes'] ? $short($sales['quotes']['acceptedValue']) : '' }}</small></div>
                        <div><span>{{ $t('Open leads') }}</span><b>{{ number_format($sales['leads']['open']) }}</b><small>{{ $short($sales['leads']['open_value']) }}</small></div>
                        <div><span>{{ $t('Deals lost') }}</span><b>{{ $pipe['lost'] ?? '—' }}</b><small>{{ $pipe ? $short($pipe['lostValue']) : '' }}</small></div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ========================= Projects ========================= --}}
    <h4 class="bd-section"><span style="--s: #e07b0a"></span>{{ $t('Projects') }} <small>{{ $t('project figures only, not company P&L') }}</small></h4>
    <div class="row">
        <div class="col-xl-8 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-graph-up mr-1"></i>{{ $t('Revenue, cost and profit') }}</h5><span class="text-dark-grey f-12">{{ $t('biggest open projects, to date') }}</span></div>
                @if ($proj['rows'])
                    @include('project-tracker.partials.chart', ['id' => 'bd-proj', 'type' => 'bar', 'labels' => array_column($proj['rows'], 'name'),
                        'datasets' => [[$t('Revenue'), array_column($proj['rows'], 'revenue')], [$t('Cost'), array_column($proj['rows'], 'cost')], [$t('Profit'), array_column($proj['rows'], 'profit')]],
                        'colors' => ['#3d78e3', '#f79009', '#12b76a'], 'height' => 250, 'format' => 'money'])
                @else
                    {!! $empty('No open projects yet.') !!}
                @endif
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-kanban mr-1"></i>{{ $t('Delivery') }}</h5><span class="text-dark-grey f-12">{{ $t('today') }}</span></div>
                <div class="bd-stats">
                    <div><span>{{ $t('Active projects') }}</span><b>{{ $proj['active'] }}</b></div>
                    <div><span>{{ $t('Past deadline') }}</span><b class="{{ $proj['delayed'] ? 'text-danger' : '' }}">{{ $proj['delayed'] }}</b></div>
                    <div><span>{{ $t('Due in 14 days') }}</span><b>{{ $proj['dueSoon'] }}</b></div>
                    <div><span>{{ $t('Finished') }}</span><b>{{ $proj['finished'] }}</b></div>
                </div>
                @if ($proj['load'])
                    <div class="bd-load">
                        <div class="d-flex justify-content-between f-13"><span>{{ $t('Team load, next 4 weeks') }}</span><b>{{ $proj['load']['pct'] ?? '—' }}%</b></div>
                        <div class="pd-bar"><span style="width: {{ min(100, $proj['load']['pct'] ?? 0) }}%; background: {{ ($proj['load']['pct'] ?? 0) > 100 ? '#f04438' : (($proj['load']['pct'] ?? 0) > 85 ? '#f79009' : '#12b76a') }}"></span></div>
                        <span class="f-12 text-dark-grey">{{ number_format($proj['load']['booked']) }} h {{ $t('booked of') }} {{ number_format($proj['load']['capacity']) }} h · {{ $proj['load']['people'] }} {{ $t('people') }} · {{ $proj['load']['over'] }} {{ $t('over capacity') }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ========================= People and payroll ========================= --}}
    <h4 class="bd-section"><span style="--s: #cb6b4f"></span>{{ $t('People and payroll') }}</h4>
    <div class="row">
        <div class="col-xl-8 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-people mr-1"></i>{{ $t('Headcount') }}</h5><span class="text-dark-grey f-12">{{ $t('last 12 months') }} · {{ $ppl['trend'][0]['count'] ?? 0 }} → {{ end($ppl['trend'])['count'] ?? 0 }}</span></div>
                @include('project-tracker.partials.chart', ['id' => 'bd-people', 'type' => 'bar', 'labels' => array_column($ppl['trend'], 'label'),
                    'datasets' => [[$t('Joined'), array_column($ppl['trend'], 'joined')], [$t('Left'), array_column($ppl['trend'], 'left')]],
                    'colors' => ['#12b76a', '#f04438'], 'height' => 240])
            </div>
        </div>
        <div class="col-xl-4 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-diagram-3 mr-1"></i>{{ $t('People by Division') }}</h5><span class="text-dark-grey f-12">{{ $ppl['active'] }} {{ $t('people') }}</span></div>
                @php $maxP = max(1, collect($ppl['divisions'])->max('count')); $restP = collect($ppl['divisions'])->slice(8)->sum('count'); @endphp
                @foreach (array_slice($ppl['divisions'], 0, 8) as $i => $d)
                    <div class="ex-age bd-bar-row"><span title="{{ $d['name'] }}">{{ $d['name'] }}</span>
                        <div class="pd-bar"><span style="width: {{ $d['count'] / $maxP * 100 }}%; background: {{ $palette[$i % 8] }}"></span></div><b>{{ $d['count'] }}</b></div>
                @endforeach
                @if ($restP > 0)<div class="ex-age bd-bar-row"><span>{{ $t('Others') }}</span><div class="pd-bar"><span style="width: {{ $restP / $maxP * 100 }}%; background: #d0d5dd"></span></div><b>{{ $restP }}</b></div>@endif
            </div>
        </div>
        <div class="col-xl-7 mb-3">
            <div class="pd-card h-100">
                <div class="pd-head"><h5><i class="bi bi-wallet2 mr-1"></i>{{ $t('Payroll cost by pay run') }}</h5><span class="text-dark-grey f-12">{{ $t('gross + employer PF / ESI') }}@if ($pay && $pay['perHead']) · {{ $short($pay['perHead']) }} {{ $t('a head a month') }}@endif</span></div>
                @if ($pay && $pay['periods'])
                    @include('project-tracker.partials.chart', ['id' => 'bd-pay', 'type' => 'bar', 'labels' => array_column($pay['periods'], 'label'),
                        'datasets' => [[$t('Payroll cost'), array_column($pay['periods'], 'ctc')]], 'colors' => ['#7a5af8'], 'height' => 220, 'format' => 'money'])
                @else
                    {!! $empty('No payroll run yet.') !!}
                @endif
            </div>
        </div>
        <div class="col-xl-5 mb-3">
            <div class="pd-card h-100">
                @php $h = $ppl['hiring']; @endphp
                <div class="pd-head"><h5><i class="bi bi-person-plus mr-1"></i>{{ $t('Hiring and exits') }}</h5></div>
                <div class="bd-stats">
                    <div><span>{{ $t('Open positions') }}</span><b>{{ $h['positions'] }}</b><small>{{ $h['openings'] }} {{ $t('openings') }}</small></div>
                    <div><span>{{ $t('Candidates in process') }}</span><b>{{ $h['pipeline'] }}</b></div>
                    <div><span>{{ $t('Offers out') }}</span><b>{{ $h['offers'] }}</b></div>
                    <div><span>{{ $t('Joined in the period') }}</span><b>{{ $ppl['joined'] }}</b></div>
                    <div><span>{{ $t('Left in the period') }}</span><b>{{ $ppl['left'] }}</b></div>
                    <div><span>{{ $t('Serving notice') }}</span><b>{{ $ppl['leaving'] }}</b></div>
                </div>
            </div>
        </div>
    </div>

    @unless ($money)
        <div class="bd-later"><b><i class="bi bi-info-circle mr-1"></i>{{ $t('Profit and loss') }}</b><em>{{ $t('Appears here once Finance (payments, notes, expenses) is set up.') }}</em></div>
    @endunless
</div>

<style>
    .bd-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
    .bd-title h2 { font-size: 22px; font-weight: 700; color: #101828; margin: 0 0 4px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .bd-title p { margin: 0; font-size: 13px; color: #667085; }
    .bd-title p b { color: #344054; }
    .bd-badge { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 999px; background: #f4f3ff; color: #5925dc; }
    .bd-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    html body .bd .bd-btn { height: 38px; display: inline-flex; align-items: center; }
    .bd-periods { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
    .bd .ex-switch { display: inline-flex; flex-wrap: wrap; background: #fff; border-radius: 10px; padding: 4px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .bd .ex-switch a { padding: 6px 12px; border-radius: 7px; font-size: 13px; font-weight: 500; color: #475467; white-space: nowrap; }
    .bd .ex-switch a.is-on { background: var(--epic-blue, #cb6b4f); color: #fff; }
    .bd-custom { display: flex; gap: 8px; align-items: center; background: #fff; border-radius: 10px; padding: 4px 10px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .bd-custom.is-on { outline: 2px solid var(--epic-blue, #cb6b4f); }
    .bd-custom label { display: flex; align-items: center; gap: 6px; margin: 0; font-size: 12.5px; color: #667085; }
    .bd-custom .form-control { height: 32px; padding: 2px 8px; font-size: 13px; width: 145px; }
    .bd-asof { margin-left: auto; font-size: 12.5px; color: #98a2b3; }

    .bd-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 22px; }
    @media (min-width: 1700px) { .bd-kpis { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
    @media (max-width: 1199px) { .bd-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 767px) { .bd-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; } .bd-asof { margin-left: 0; }
        .bd-custom { flex-wrap: wrap; width: 100%; } .bd-custom label { flex: 1 1 140px; } .bd-custom .form-control { width: 100%; }
        .bd .bd-spark { display: none; } .bd .bd-kpi:has(.bd-spark) .bd-kpi-head p { padding-right: 0; } }
    .bd-kpi { position: relative; overflow: hidden; background: #fff; border-radius: 14px; padding: 14px 16px 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); border-top: 3px solid var(--k); min-width: 0; }
    .bd-kpi-head { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
    .bd-kpi-head p { margin: 0; font-size: 12.5px; font-weight: 600; color: #475467; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-kpi-ic { flex: 0 0 28px; width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; font-size: 14px; color: var(--k); background: color-mix(in srgb, var(--k) 11%, #fff); }
    .bd-kpi h3 { font-size: 22px; font-weight: 700; color: #101828; margin: 0 0 2px; white-space: nowrap; }
    .bd-kpi-sub { font-size: 12px; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-kpi-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; position: relative; z-index: 1; }
    .bd-chg { display: inline-flex; align-items: center; gap: 3px; font-size: 11px; font-weight: 600; padding: 2px 7px; border-radius: 999px; white-space: nowrap; }
    .bd-chg.is-good { background: #ecfdf3; color: #067647; }
    .bd-chg.is-bad { background: #fef3f2; color: #b42318; }
    .bd-chg.is-flat { background: #f2f4f7; color: #667085; }
    .bd-spark { position: absolute; right: 14px; top: 16px; width: 64px; height: 22px; opacity: .6; }
    .bd-kpi:has(.bd-spark) .bd-kpi-head p { padding-right: 66px; }

    .bd-section { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 700; color: #101828; margin: 6px 0 12px; }
    .bd-section > span { width: 4px; height: 18px; border-radius: 2px; background: var(--s); }
    .bd-section small { font-size: 12px; font-weight: 500; color: #98a2b3; }
    .bd .ex-age { display: grid; grid-template-columns: 120px 1fr auto; align-items: center; gap: 10px; padding: 7px 0; font-size: 13px; border-bottom: 1px solid #f2f4f7; }
    .bd .ex-age:last-of-type { border-bottom: 0; }
    .bd .bd-bar-row { grid-template-columns: 120px 1fr minmax(48px, auto); }
    .bd .bd-bar-row b { text-align: right; }
    .bd .bd-bar-row > span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd .bd-bar-row b { font-size: 12.5px; }
    .bd-note { display: flex; gap: 6px; align-items: baseline; margin-top: 10px; font-size: 12px; color: #667085; }
    .bd-note i { color: #98a2b3; }
    .bd-funnel { display: grid; grid-template-columns: 110px 1fr 48px; align-items: center; gap: 10px; padding: 6px 0; font-size: 13px; }
    .bd-funnel b { text-align: right; }
    .bd-funnel-bar { height: 22px; background: #f2f4f7; border-radius: 6px; overflow: hidden; }
    .bd-funnel-bar i { display: block; height: 100%; border-radius: 6px; }
    .bd-target { font-size: 13px; color: #667085; margin-bottom: 8px; display: flex; align-items: center; gap: 8px; }
    .bd-target b { font-size: 20px; color: #101828; }
    .bd-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .bd-stats > div { background: #f9fafb; border-radius: 10px; padding: 10px 12px; display: flex; flex-direction: column; min-width: 0; }
    .bd-stats span { font-size: 12px; color: #667085; }
    .bd-stats b { font-size: 18px; color: #101828; }
    .bd-stats small { font-size: 11.5px; color: #98a2b3; }
    .bd-load { margin-top: 14px; display: flex; flex-direction: column; gap: 6px; }
    .bd-table { width: 100%; font-size: 13px; }
    .bd-table td:not(:first-child), .bd-table th:not(:first-child) { text-align: right; }
    .bd-pl td, .bd-pl th { padding: 7px 6px; white-space: nowrap; }
    .bd-pl tr.is-total td { font-weight: 700; color: #101828; border-top: 1px solid #d0d5dd; }
    @media (max-width: 767px) { .bd-pl th:nth-child(4), .bd-pl td:nth-child(4) { display: none; } .bd-pl td, .bd-pl th { font-size: 12.5px; padding: 7px 4px; } }
    .bd-later { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 12px 16px; margin: 6px 0 20px; border: 1px dashed #d0d5dd; border-radius: 12px; font-size: 12.5px; color: #667085; }
    .bd-later b { color: #344054; }
    .bd-later span { background: #f2f4f7; border-radius: 999px; padding: 2px 10px; }
    .bd-later em { font-style: normal; color: #98a2b3; }
    .bd .ex-empty { padding: 30px 12px; text-align: center; color: #98a2b3; font-size: 13px; }
    .bd .ex-empty-ic { font-size: 22px; color: #d0d5dd; margin-bottom: 6px; }
    .bd .ex-row { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-top: 1px solid #f2f4f7; }
    .bd .pd-head + .ex-row { border-top: 0; padding-top: 0; }
    .bd .ex-row-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }

    /* the board pack: only the page, cards kept whole */
    @media print {
        #header, aside, .epic-strip, [class^="epic-strip"], .bd-actions, .bd-periods .ex-switch, .bd-custom, .preloader-container, .aa-drawer-wrap { display: none !important; }
        .body-wrapper, .main-container, #fullscreen { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important; }
        .bd { padding: 0 !important; }
        .bd-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)) !important; }
        .bd-kpi, .pd-card { box-shadow: none !important; border: 1px solid #eaecf0; break-inside: avoid; }
        .row > [class*="col-"] { break-inside: avoid; }
        .row > .col-xl-4 { flex: 0 0 33.333%; max-width: 33.333%; } .row > .col-xl-8 { flex: 0 0 66.667%; max-width: 66.667%; }
        .row > .col-xl-5 { flex: 0 0 41.667%; max-width: 41.667%; } .row > .col-xl-7 { flex: 0 0 58.333%; max-width: 58.333%; }
        .bd-spark { display: none; } .bd-kpi:has(.bd-spark) .bd-kpi-head p { padding-right: 0; }
        .bd-section { break-after: avoid; }
    }
</style>

<script>
    $(function () {
        // Print / PDF: the browser's own dialog (Save as PDF there)
        $('[data-bd-print]').on('click', function () { window.print(); });
        // a custom range applies as soon as both dates are in
        $('[data-bd-custom] input[type=date]').on('change', function () {
            var form = this.form;
            if (form.from.value && form.to.value && form.to.value >= form.from.value) { PageSwap.submit(form); }
        });
    });
</script>
@endsection
