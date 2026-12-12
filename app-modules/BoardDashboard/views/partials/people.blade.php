{{-- Board Dashboard -> Delivery & people: projects (revenue against cost), delivery, headcount, joiners and
     leavers, people by Division, payroll by pay run and hiring. Needs the page's helpers. --}}
@php
    $h = $ppl['hiring'];
    $load = $proj['load'] ?? null;
    $rows = array_slice($proj['rows'], 0, 8);
    $divs = array_slice($ppl['divisions'], 0, 8);
@endphp

<div class="bdx-tiles">
    {!! $tile($t('Headcount'), number_format($ppl['active']), '+' . $ppl['joined'] . ' ' . $t('joined') . ' · ' . $ppl['left'] . ' ' . $t('left')) !!}
    {!! $tile($t('Attrition'), $ppl['attrition'] !== null ? $ppl['attrition'] . '%' : '—', $t('people who left, last 12 months')) !!}
    {!! $tile($t('Projects on time'), $proj['onTime'] !== null ? $proj['onTime'] . '%' : '—', $proj['active'] . ' ' . $t('active') . ' · ' . $proj['delayed'] . ' ' . $t('past deadline'), $proj['delayed'] ? 'is-warn' : '') !!}
    {!! $tile($t('Project margin'), $proj['margin'] !== null ? $proj['margin'] . '%' : '—', $short($proj['profit']) . ' ' . $t('profit on') . ' ' . $short($proj['revenue']), $proj['profit'] < 0 ? 'is-bad' : '') !!}
</div>

<div class="bdx-grid">
    <div class="bdx-span-8">
        {!! $card($t('Projects: revenue and cost'), 'bi-kanban', $t('biggest open projects, to date'),
            $rows
                ? $chart('projects', ['kind' => 'hbar', 'unit' => 'money', 'height' => max(260, 40 * count($rows) + 60), 'labels' => array_column($rows, 'name'), 'series' => [
                    ['name' => $t('Revenue'), 'type' => 'bar', 'data' => $num(array_column($rows, 'revenue'))],
                    ['name' => $t('Cost'), 'type' => 'bar', 'data' => $num(array_column($rows, 'cost'))],
                ], 'extra' => array_map(fn ($r) => $t('Profit') . ' ' . $short($r['profit']) . ' · ' . $r['margin'] . '%', $rows)])
                : $empty('No open projects yet.')) !!}
    </div>
    <div class="bdx-span-4">
        @php
            $deliveryBody = '<div class="bdx-tiles is-inner">'
                . $tile($t('Active projects'), (string) $proj['active']) . $tile($t('Past deadline'), (string) $proj['delayed'], '', $proj['delayed'] ? 'is-bad' : '')
                . $tile($t('Due in 14 days'), (string) $proj['dueSoon']) . $tile($t('Finished'), (string) $proj['finished']) . '</div>';
            if ($load) {
                $lp = (int) ($load['pct'] ?? 0);
                $deliveryBody .= '<div class="bdx-load"><div><span>' . e($t('Team load, next 4 weeks')) . '</span><b>' . ($load['pct'] ?? '—') . '%</b></div>'
                    . '<i class="' . ($lp > 100 ? 'is-bad' : ($lp > 85 ? 'is-warn' : '')) . '"><b style="width: ' . min(100, $lp) . '%"></b></i>'
                    . '<small>' . number_format($load['booked']) . ' h ' . e($t('booked of')) . ' ' . number_format($load['capacity']) . ' h · ' . $load['over'] . ' ' . e($t('over capacity')) . '</small></div>';
            }
        @endphp
        {!! $card($t('Delivery'), 'bi-truck', $t('today'), $deliveryBody, false) !!}
    </div>

    <div class="bdx-span-6">
        {!! $card($t('Headcount'), 'bi-people', $t('last 12 months'),
            $ppl['trend']
                ? $chart('headcount', ['kind' => 'combo', 'unit' => 'count', 'height' => 260, 'scale' => true, 'labels' => array_column($ppl['trend'], 'label'),
                    'series' => [['name' => $t('Headcount'), 'type' => 'area', 'data' => $num(array_column($ppl['trend'], 'count'))]]])
                : $empty('No figures for these months yet')) !!}
    </div>
    <div class="bdx-span-6">
        {!! $card($t('Joined and left'), 'bi-arrow-left-right', $t('last 12 months'),
            $ppl['trend']
                ? $chart('flow', ['kind' => 'combo', 'unit' => 'count', 'abs' => true, 'height' => 260, 'labels' => array_column($ppl['trend'], 'label'), 'series' => [
                    ['name' => $t('Joined'), 'type' => 'bar', 'stack' => 'flow', 'data' => $num(array_column($ppl['trend'], 'joined'))],
                    ['name' => $t('Left'), 'type' => 'bar', 'stack' => 'flow', 'data' => array_map(fn ($v) => -1 * (int) $v, array_column($ppl['trend'], 'left'))],
                ]])
                : $empty('No figures for these months yet')) !!}
    </div>

    <div class="bdx-span-5">
        {!! $card($t('People by Division'), 'bi-diagram-3', $ppl['active'] . ' ' . $t('people'),
            $divs
                ? $chart('divisions', ['kind' => 'hbar', 'unit' => 'count', 'height' => max(240, 32 * count($divs) + 40), 'labelsOn' => true, 'labels' => array_column($divs, 'name'),
                    'series' => [['name' => $t('People'), 'type' => 'bar', 'data' => $num(array_column($divs, 'count'))]]])
                : $empty('No figures for these months yet')) !!}
    </div>
    <div class="bdx-span-7">
        {!! $card($t('Payroll cost by pay run'), 'bi-wallet2', $t('gross + employer PF / ESI') . ($pay && $pay['perHead'] ? ' · ' . $short($pay['perHead']) . ' ' . $t('a head a month') : ''),
            $pay && $pay['periods']
                ? $chart('payroll', ['kind' => 'combo', 'unit' => 'money', 'height' => 240, 'labels' => array_column($pay['periods'], 'label'),
                    'series' => [['name' => $t('Payroll cost'), 'type' => 'area', 'data' => $num(array_column($pay['periods'], 'ctc'))]]])
                : $empty('No payroll run yet.')) !!}
    </div>

    <div class="bdx-span-12">
        <div class="bdx-tiles is-flat">
            {!! $tile($t('Open positions'), (string) $h['positions'], $h['openings'] . ' ' . $t('openings')) !!}
            {!! $tile($t('Candidates in process'), (string) $h['pipeline']) !!}
            {!! $tile($t('Offers out'), (string) $h['offers']) !!}
            {!! $tile($t('Serving notice'), (string) $ppl['leaving']) !!}
        </div>
    </div>
</div>
