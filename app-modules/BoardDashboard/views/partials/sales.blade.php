{{-- Board Dashboard -> Sales: the funnel, the open pipeline by stage, target against achieved, sales activity by
     month and where leads come from. Needs the page's helpers. --}}
@if (!$sales)
    <div class="bdx-card">{!! $empty('Sales (CRM) is not set up in this portal.') !!}</div>
@else
    @php
        $funnel = array_values(array_filter([
            ['Leads added', $sales['leads']['leads']],
            ['Qualified', $sales['leads']['qualified']],
            $pipe ? ['Opportunities', $pipe['created']] : null,
            $sales['quotes'] ? ['Quotes sent', $sales['quotes']['sent']] : null,
            $orders ? ['POs received', $orders['received']] : null,
            $pipe ? ['Deals won', $pipe['won']] : null,
        ]));
        $tg = $sales['targets'] ?? null;
        $tp = $tg && $tg['target'] > 0 ? (int) round($tg['achieved'] / $tg['target'] * 100) : null;
        $src = $sales['sources'] ?? [];
    @endphp

    <div class="bdx-tiles">
        {!! $tile($t('Deals won'), $pipe ? $short($pipe['wonValue']) : '—', $pipe ? $pipe['won'] . ' ' . $t('won') : '') !!}
        {!! $tile($t('Win rate'), $pipe && $pipe['winRate'] !== null ? $pipe['winRate'] . '%' : '—', $pipe ? $pipe['lost'] . ' ' . $t('lost') : '') !!}
        {!! $tile($t('Weighted pipeline'), $pipe ? $short($pipe['weighted']) : '—', $pipe ? $pipe['openCount'] . ' ' . $t('open opportunities') : '') !!}
        {!! $tile($t('Order book'), $orders ? $short($orders['book']) : '—', $ratio['bookCover'] !== null ? $ratio['bookCover'] . ' ' . $t('months of billing') : '') !!}
    </div>

    <div class="bdx-grid">
        <div class="bdx-span-4">
            {!! $card($t('Sales funnel'), 'bi-funnel', $t('in the period') . ' · ' . $t('Lead to qualified') . ': ' . $sales['leads']['rate'] . '%',
                max(array_column($funnel, 1) ?: [0]) > 0
                    ? $chart('funnel', ['kind' => 'funnel', 'unit' => 'count', 'height' => 300,
                        'items' => array_map(fn ($r) => ['name' => $t($r[0]), 'value' => (int) $r[1]], $funnel)])
                    : $empty('No leads added in the period.')) !!}
        </div>
        <div class="bdx-span-4">
            {!! $card($t('Pipeline by stage'), 'bi-layers', $t('open, today'),
                $pipe && $pipe['openValue'] > 0
                    ? $chart('stages', ['kind' => 'combo', 'unit' => 'money', 'height' => 300, 'labels' => array_map(fn ($s) => $t($s['label']), $pipe['stages']), 'series' => [
                        ['name' => $t('Value'), 'type' => 'bar', 'data' => $num(array_column($pipe['stages'], 'value'))],
                        ['name' => $t('Weighted'), 'type' => 'bar', 'data' => $num(array_column($pipe['stages'], 'weighted'))],
                    ], 'extra' => array_map(fn ($s) => $s['count'] . ' ' . $t('open opportunities'), $pipe['stages'])])
                    : $empty('No open opportunities.')) !!}
        </div>
        <div class="bdx-span-4">
            @php
                $targetBody = $tg && ($tg['target'] > 0 || $tg['achieved'] > 0)
                    ? $chart('target', ['kind' => 'gauge', 'height' => 190, 'value' => $tp ?? 0, 'caption' => $short($tg['achieved']) . ' ' . $t('of') . ' ' . $short($tg['target'])])
                        . '<div class="bdx-people">' . collect(array_slice($tg['people'], 0, 4))->map(fn ($p) => '<div><span title="' . e($p['name']) . '">' . e($p['name']) . '</span><i><b style="width: ' . min(100, (int) ($p['pct'] ?? 0)) . '%"></b></i><em>' . ($p['pct'] !== null ? $p['pct'] . '%' : e($short($p['achieved']))) . '</em></div>')->implode('') . '</div>'
                    : $empty('No sales targets set for this quarter.');
            @endphp
            {!! $card($t('Target vs achieved'), 'bi-bullseye', $tg['quarter'] ?? '', $targetBody, false) !!}
        </div>

        <div class="bdx-span-7">
            {!! $card($t('Sales activity'), 'bi-bar-chart', $t('12 months to') . ' ' . $tr['endLabel'],
                $any($tr['leads']) || $any($tr['wonCount'])
                    ? $chart('activity', ['kind' => 'combo', 'unit' => 'count', 'height' => 290, 'group' => 'months', 'labels' => $tr['labels'], 'series' => [
                        ['name' => $t('New leads'), 'type' => 'bar', 'data' => $num($tr['leads'])],
                        ['name' => $t('Deals won'), 'type' => 'bar', 'data' => $num($tr['wonCount'])],
                        ['name' => $t('Deals lost'), 'type' => 'bar', 'data' => $num($tr['lost'])],
                    ]])
                    : $empty('No leads added in the period.')) !!}
        </div>
        <div class="bdx-span-5">
            {!! $card($t('Lead sources'), 'bi-signpost-split', $t('leads added in the period'),
                $src
                    ? $chart('sources', ['kind' => 'hbar', 'unit' => 'count', 'height' => 290, 'labelsOn' => true, 'labels' => array_column($src, 'label'),
                        'series' => [['name' => $t('Leads'), 'type' => 'bar', 'data' => $num(array_column($src, 'leads'))]],
                        'extra' => array_map(fn ($s) => $t('Qualified') . ' ' . $s['rate'] . '% · ' . $t('Converted') . ' ' . $s['converted'] . ' · ' . $short($s['value']), $src)])
                    : $empty('No leads added in the period.')) !!}
        </div>
    </div>
@endif
