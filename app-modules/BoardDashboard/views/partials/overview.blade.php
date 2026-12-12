{{-- Board Dashboard -> Overview: four headline numbers (a click opens their tab), invoiced against collected,
     the latest findings, this FY against last FY, top clients and unpaid by age. Needs the page's helpers. --}}
@php
    $found = [
        'inv_up' => fn ($v) => __t('Invoicing in the last 3 months is up :pct% on the 3 months before.', $v),
        'inv_down' => fn ($v) => __t('Invoicing in the last 3 months is down :pct% on the 3 months before.', $v),
        'ytd_ahead' => fn ($v) => __t('This FY so far is :pct% ahead of last FY at the same point.', $v),
        'ytd_behind' => fn ($v) => __t('This FY so far is :pct% behind last FY at the same point.', $v),
        'best_month' => fn ($v) => __t(':month was the best month for invoicing in the last 12 months.', $v),
        'collect_good' => fn ($v) => __t('Collections are healthy: :pct% of invoicing came in over the last 3 months.', $v),
        'collect_low' => fn ($v) => __t('Only :pct% of invoicing was collected over the last 3 months.', $v),
        'old_dues' => fn ($v) => __t(':pct% of unpaid money (:amount) is more than 90 days late.', ['pct' => $v['pct'], 'amount' => $short($v['amount'])]),
        'concentration' => fn ($v) => __t('One client is :pct% of invoicing; a high dependence on one client.', $v),
        'win_up' => fn ($v) => __t('Win rate rose from :from% to :to% over the last quarter.', $v),
        'win_down' => fn ($v) => __t('Win rate fell from :from% to :to% over the last quarter.', $v),
        'leads_up' => fn ($v) => __t('New leads are up :pct% on the 3 months before.', $v),
        'leads_down' => fn ($v) => __t('New leads are down :pct% on the 3 months before.', $v),
        'book_strong' => fn ($v) => __t('The order book covers :months months of billing.', $v),
        'book_thin' => fn ($v) => __t('The order book covers only :months months of billing; more orders are needed.', $v),
        'payroll_heavy' => fn ($v) => __t('Payroll is :pct% of invoicing; costs are heavy against revenue.', $v),
        'margin_up' => fn ($v) => __t('Operating margin improved from :from% to :to% (3-month average).', $v),
        'margin_down' => fn ($v) => __t('Operating margin slipped from :from% to :to% (3-month average).', $v),
    ];
    $toneIcon = ['good' => 'bi-arrow-up-right-circle-fill', 'bad' => 'bi-exclamation-triangle-fill', 'info' => 'bi-info-circle-fill'];
    $insights = array_values(array_filter($tr['insights'], fn ($in) => isset($found[$in['code']])));

    $revMonths = $upToNow($rev['months']);
    $moneyMonths = $money ? $upToNow($money['months']) : [];
    $overdueShare = $rev['outstanding'] > 0 ? (int) round($rev['overdue'] / $rev['outstanding'] * 100) : 0;
    $kpis = [
        ['money', 'Invoiced', $short($rev['invoiced']), $chip($pct($rev['invoiced'], $rev['prev']), $vsPrev), $rev['count'] . ' ' . $t('invoices'),
            ['labels' => array_column($revMonths, 'label'), 'data' => $num(array_column($revMonths, 'now')), 'name' => $t('Invoiced')]],
        ['money', 'Collected', $money ? $short($money['collected']) : '—', $money ? $chip($pct($money['collected'], $money['collectedPrev']), $vsPrev) : '',
            $money && $money['collectionRate'] !== null ? $money['collectionRate'] . '% ' . $t('of invoiced') : '',
            $money ? ['labels' => array_column($moneyMonths, 'label'), 'data' => $num(array_column($moneyMonths, 'collected')), 'name' => $t('Collected')] : null],
        ['money', 'Operating profit', $pl ? $short($pl['profit']) : '—', $pl ? $chip($pct($pl['profit'], $money['plPrev']['profit']), $vsPrev) : '',
            $pl && $pl['margin'] !== null ? $pl['margin'] . '% ' . $t('margin') : '',
            $money ? ['labels' => array_column($moneyMonths, 'label'), 'data' => $num(array_column($moneyMonths, 'profit')), 'name' => $t('Operating profit')] : null],
        ['money', 'Unpaid invoices', $short($rev['outstanding']), '', $short($rev['overdue']) . ' ' . $t('overdue') . ' · ' . $rev['overdueCount'] . ' ' . $t('invoices'), null],
    ];
@endphp

<div class="bdx-kpis">
    @foreach ($kpis as $i => [$tab, $label, $value, $delta, $sub, $sparkData])
        <div class="bdx-kpi" role="button" tabindex="0" data-bi-go="{{ $tab }}" title="{{ $t('Open') }}: {{ $t('Money') }}">
            <span class="bdx-kpi-label">{{ $t($label) }}</span>
            <span class="bdx-kpi-value">{{ $value }}</span>
            <span class="bdx-kpi-meta">{!! $delta !!}<small>{{ $sub }}</small></span>
            @if ($sparkData && $any($sparkData['data']))
                {!! $chart('kpi' . $i, ['kind' => 'spark', 'unit' => 'money', 'height' => 46, 'labels' => $sparkData['labels'],
                    'series' => [['name' => $sparkData['name'], 'type' => 'area', 'data' => $sparkData['data']]]]) !!}
            @elseif ($label === 'Unpaid invoices')
                <span class="bdx-kpi-bar" title="{{ $overdueShare }}% {{ $t('overdue') }}"><i style="width: {{ $overdueShare }}%"></i></span>
                <small class="bdx-kpi-foot">{{ $overdueShare }}% {{ $t('overdue') }}</small>
            @endif
        </div>
    @endforeach
</div>

<div class="bdx-grid">
    <div class="bdx-span-8">
        {!! $card($t('Invoiced and collected'), 'bi-activity', $t('12 months to') . ' ' . $tr['endLabel'],
            $any($tr['invoiced']) || $any($tr['collected'])
                ? $chart('cash', ['kind' => 'combo', 'unit' => 'money', 'height' => 320, 'group' => 'months', 'labels' => $tr['labels'], 'series' => [
                    ['name' => $t('Invoiced'), 'type' => 'bar', 'data' => $num($tr['invoiced'])],
                    ['name' => $t('Collected'), 'type' => 'line', 'data' => $num($tr['collected'])],
                    ['name' => $t('3-month average'), 'type' => 'line', 'dashed' => true, 'color' => '#98a2b3', 'data' => $num($tr['avg3'])],
                ]])
                : $empty('No invoices issued in these months yet.')) !!}
    </div>
    <div class="bdx-span-4">
        <div class="bdx-card">
            <div class="bdx-card-head"><div><h5><i class="bi bi-lightbulb"></i>{{ $t('What changed') }}</h5><span>{{ $t('worked out from the figures') }}</span></div></div>
            <div class="bdx-insights">
                @forelse (array_slice($insights, 0, 5) as $in)
                    <div class="bdx-insight is-{{ $in['tone'] }}"><i class="bi {{ $toneIcon[$in['tone']] }}"></i><span>{{ $found[$in['code']]($in['vars']) }}</span></div>
                @empty
                    {!! $empty('Findings show once there are a few months of invoices and deals') !!}
                @endforelse
            </div>
        </div>
    </div>

    <div class="bdx-span-4">
        @php $cum = $tr['cumulative']; @endphp
        {!! $card($t('This FY against last FY'), 'bi-graph-up', $tr['fyLabel'] . ' · ' . $t('invoiced, running total'),
            $any($cum['now'] ?? []) || $any($cum['ly'] ?? [])
                ? $chart('fy', ['kind' => 'combo', 'unit' => 'money', 'height' => 260, 'labels' => $cum['labels'], 'series' => [
                    ['name' => $t('This FY'), 'type' => 'area', 'data' => $num($cum['now'])],
                    ['name' => $t('Last FY'), 'type' => 'line', 'dashed' => true, 'color' => '#98a2b3', 'data' => $num($cum['ly'])],
                ]])
                : $empty('No invoices issued in these months yet.')) !!}
    </div>
    <div class="bdx-span-4">
        @php $top = array_slice($rev['clients'], 0, 6); @endphp
        {!! $card($t('Top clients'), 'bi-buildings', $rev['topShare'] !== null ? $t('Biggest client') . ': ' . $rev['topShare'] . '% · ' . $t('top 5') . ': ' . $rev['top5Share'] . '%' : $t('invoiced in the period'),
            $top ? $chart('clients', ['kind' => 'hbar', 'unit' => 'money', 'height' => 260, 'labelsOn' => true, 'labels' => array_column($top, 'name'),
                    'series' => [['name' => $t('Invoiced'), 'type' => 'bar', 'data' => $num(array_column($top, 'total'))]],
                    'extra' => array_map(fn ($c) => $c['share'] . '% ' . $t('of invoiced'), $top)])
                : $empty('Nothing invoiced in the period.')) !!}
    </div>
    <div class="bdx-span-4">
        @php $ages = array_keys($rev['ageing']); @endphp
        {!! $card($t('Unpaid by age'), 'bi-hourglass-split', $t('today') . ' · ' . $short($rev['outstanding']),
            array_sum($rev['ageing']) > 0
                ? $chart('ageing', ['kind' => 'combo', 'unit' => 'money', 'height' => 260, 'labelsOn' => true, 'labels' => array_map($t, $ages),
                    'series' => [['name' => $t('Unpaid'), 'type' => 'bar', 'data' => $num(array_values($rev['ageing'])),
                        'colors' => array_slice(['#0aac23', '#fbb315', '#f18a59', '#dc3c3d', '#9f1f20'], 0, count($ages))]]])
                : $empty('No invoice is past its due date.')) !!}
    </div>
</div>
