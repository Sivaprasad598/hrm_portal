{{-- Board Dashboard -> Money: from revenue to profit (waterfall), revenue / costs / profit by month, expenses by
     category, collection rate and margin by month, and the statement as a table. Needs the page's helpers. --}}
@if (!$money)
    <div class="bdx-card">{!! $empty('Appears here once Finance (payments, notes, expenses) is set up.') !!}</div>
@else
    @php
        $mm = $upToNow($money['months']);
        // margin by month sits on its own months (marginLabels): line it up with the trend months
        $marginBy = array_combine($tr['marginLabels'] ?: [], array_slice($tr['margin'], 0, count($tr['marginLabels'] ?: []))) ?: [];
        $marginLine = array_map(fn ($l) => $marginBy[$l] ?? null, $tr['labels']);
        $gst = $money['outputGst'] - $money['inputGst'];
        $lines = [
            ['Sales invoiced', 'sales', false], ['+ Debit notes', 'debits', false], ['− Credit notes', 'credits', false],
            ['Net revenue', 'revenue', true], ['− Payroll cost', 'payroll', false], ['− Direct expenses', 'direct', false],
            ['− Overheads', 'overhead', false], ['Operating profit', 'profit', true],
        ];
    @endphp

    <div class="bdx-tiles">
        {!! $tile($t('Collection rate'), $money['collectionRate'] !== null ? $money['collectionRate'] . '%' : '—', $short($money['collected']) . ' ' . $t('collected')) !!}
        {!! $tile($t('Operating margin'), $pl['margin'] !== null ? $pl['margin'] . '%' : '—', $short($pl['profit']) . ' ' . $t('profit'), $pl['profit'] < 0 ? 'is-bad' : '') !!}
        {!! $tile($t('GST payable (estimate)'), $short($gst), $t('output') . ' ' . $short($money['outputGst']) . ' − ' . $t('input') . ' ' . $short($money['inputGst'])) !!}
        {!! $tile($t('Bills to pay'), $short($money['billsToPay']), $money['billsToPayCount'] . ' ' . $t('approved, not paid')) !!}
    </div>

    <div class="bdx-grid">
        <div class="bdx-span-5">
            {!! $card($t('From revenue to profit'), 'bi-bar-chart-steps', $periodLabel . ' · ' . $t('without GST'),
                $pl['revenue'] != 0 || $pl['payroll'] != 0
                    ? $chart('waterfall', ['kind' => 'waterfall', 'unit' => 'money', 'height' => 320,
                        'labels' => [$t('Net revenue'), $t('Payroll cost'), $t('Direct expenses'), $t('Overheads'), $t('Operating profit')],
                        'values' => $num([$pl['revenue'], $pl['payroll'], $pl['direct'], $pl['overhead'], $pl['profit']])])
                    : $empty('No invoices, payroll or expenses in these months yet.')) !!}
        </div>
        <div class="bdx-span-7">
            {!! $card($t('Revenue, costs and profit by month'), 'bi-bar-chart-line', $t('12 months to') . ' ' . (end($mm)['label'] ?? $range[1]->translatedFormat('M y')),
                $any(array_column($mm, 'revenue')) || $any(array_column($mm, 'cost'))
                    ? $chart('plm', ['kind' => 'combo', 'unit' => 'money', 'height' => 320, 'group' => 'months', 'labels' => array_column($mm, 'label'), 'series' => [
                        ['name' => $t('Net revenue'), 'type' => 'bar', 'data' => $num(array_column($mm, 'revenue'))],
                        ['name' => $t('Costs'), 'type' => 'bar', 'data' => $num(array_column($mm, 'cost'))],
                        ['name' => $t('Profit'), 'type' => 'line', 'color' => '#00b894', 'data' => $num(array_column($mm, 'profit'))],
                    ]])
                    : $empty('No invoices, payroll or expenses in these months yet.')) !!}
        </div>

        <div class="bdx-span-6">
            {!! $card($t('Expenses by category'), 'bi-grid-3x3-gap', $short($pl['expenses']) . ' · ' . $t('without GST'),
                $money['byCategory']
                    ? $chart('expenses', ['kind' => 'treemap', 'unit' => 'money', 'height' => 280,
                        'items' => array_map(fn ($c) => ['name' => $c['name'], 'value' => round((float) $c['total'])], array_slice($money['byCategory'], 0, 8))])
                    : $empty('No expenses in the period.')) !!}
        </div>
        <div class="bdx-span-6">
            {!! $card($t('Collection rate and margin'), 'bi-percent', $t('by month'),
                $any($tr['collection']) || $any($marginLine)
                    ? $chart('rates', ['kind' => 'combo', 'unit' => 'pct', 'height' => 280, 'group' => 'months', 'labels' => $tr['labels'], 'series' => [
                        ['name' => $t('Collection rate'), 'type' => 'line', 'data' => $num($tr['collection'])],
                        ['name' => $t('Operating margin'), 'type' => 'line', 'data' => $num($marginLine)],
                    ]])
                    : $empty('No figures for these months yet')) !!}
        </div>

        <div class="bdx-span-12">
            <details class="bdx-card bdx-details">
                <summary><h5><i class="bi bi-journal-text"></i>{{ $t('Statement') }}</h5><span>{{ $t('management view, without GST') }}</span><i class="bi bi-chevron-down bdx-chev"></i></summary>
                <div class="table-responsive"><table class="bdx-table">
                    <thead><tr><th></th><th>{{ $t('This period') }}</th><th>{{ $t(ucfirst($prevLabel)) }}</th><th>{{ $t('Last year') }}</th></tr></thead>
                    <tbody>
                        @foreach ($lines as [$name, $key, $total])
                            <tr class="{{ $total ? 'is-total' : '' }}"><td>{{ $t($name) }}</td>
                                @foreach ([$money['pl'], $money['plPrev'], $money['plLy']] as $col)
                                    <td class="{{ $key === 'profit' && $col['profit'] < 0 ? 'text-danger' : '' }}">{{ $short($col[$key]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr><td>{{ $t('Margin') }}</td>@foreach ([$money['pl'], $money['plPrev'], $money['plLy']] as $col)<td>{{ $col['margin'] !== null ? $col['margin'] . '%' : '—' }}</td>@endforeach</tr>
                    </tbody>
                </table></div>
                <div class="bdx-foot"><i class="bi bi-info-circle"></i>{{ $t('Before depreciation, interest and tax. Payroll is gross pay plus employer PF / ESI; expenses are the approved ones.') }}</div>
            </details>
        </div>
    </div>
@endif
