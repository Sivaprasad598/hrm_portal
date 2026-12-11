{{-- Sales Dashboard -> Tenders (phase 3): SRS 6.3 Tenders and win / loss analysis, for the period (by submission deadline). --}}
@php $x = $tn; $rateBar = fn ($r) => $r === null ? '<span class="crm-muted">--</span>' : '<div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: ' . $r . '%; --c: #12b76a"></span></span><b>' . $r . '%</b></div>'; @endphp
<div class="eg-kpi">
    <div class="eg-stat"><b>{{ $x['total'] }}</b><span>Tenders (deadline in the period) · {{ $x['active'] }} active</span></div>
    <div class="eg-stat"><b>{{ $x['submitted'] }}</b><span>Submitted</span></div>
    <div class="eg-stat {{ $x['awaiting'] ? 'is-amber' : '' }}"><b>{{ $x['awaiting'] }}</b><span>Awaiting Go/No-Go</span></div>
    <div class="eg-stat is-green"><b>{{ $x['award_rate'] !== null ? $x['award_rate'] . '%' : '--' }}</b><span>Award rate · {{ $x['won'] }} won, {{ $x['lost'] }} lost</span></div>
    <div class="eg-stat"><b>{{ $money($x['won_value']) }}</b><span>Won value</span></div>
    <div class="eg-stat"><b>{{ $x['avg_gap'] !== null ? $x['avg_gap'] . '%' : '--' }}</b><span>Average gap to L1 ({{ $x['gap_count'] }} result{{ $x['gap_count'] === 1 ? '' : 's' }})</span></div>
</div>
<div class="eg-grid2">
    <div class="crm-card"><div class="crm-card-head"><h5>By authority / client</h5><p>Bids and award rate - where we win.</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>Authority</th><th class="text-right">Tenders</th><th class="text-right">Won</th><th>Award rate</th></tr></thead><tbody>
            @forelse ($x['by_authority'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-right">{{ $r['total'] }}</td><td class="text-right">{{ $r['won'] }}</td><td style="min-width: 140px">{!! $rateBar($r['rate']) !!}</td></tr>
            @empty<tr><td colspan="4" class="text-center crm-muted py-3">No tenders in this period.</td></tr>@endforelse
        </tbody></table></div></div>
    <div class="crm-card"><div class="crm-card-head"><h5>By service line and value</h5><p>Award rate by line and by size of tender.</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>Group</th><th class="text-right">Tenders</th><th class="text-right">Won</th><th>Award rate</th></tr></thead><tbody>
            @foreach ($x['by_line'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-right">{{ $r['total'] }}</td><td class="text-right">{{ $r['won'] }}</td><td style="min-width: 140px">{!! $rateBar($r['rate']) !!}</td></tr>@endforeach
            @foreach ($x['by_value'] as $r)<tr><td class="crm-muted">{{ $r['label'] }}</td><td class="text-right">{{ $r['total'] }}</td><td class="text-right">{{ $r['won'] }}</td><td>{!! $rateBar($r['rate']) !!}</td></tr>@endforeach
        </tbody></table></div></div>
    <div class="crm-card"><div class="crm-card-head"><h5>Why we lose</h5><p>Loss reasons of tenders not awarded.</p></div>
        <div class="crm-card-body eg-bars">
            @php $lmax = max(1, collect($x['loss_reasons'])->max('n')); @endphp
            @forelse ($x['loss_reasons'] as $r)<div class="eg-bar"><span>{{ $r['label'] }}</span><span class="t"><span style="width: {{ round($r['n'] / $lmax * 100) }}%; --c: #f04438"></span></span><b>{{ $r['n'] }}</b></div>
            @empty<p class="crm-muted mb-0">No losses recorded in this period.</p>@endforelse
        </div></div>
    <div class="crm-card"><div class="crm-card-head"><h5>By month</h5><p>Tenders by deadline month, and how many were won. Government {{ $x['government'] }} · private {{ $x['private'] }}.</p></div>
        <div class="crm-card-body eg-bars">
            @php $mmax = max(1, collect($x['by_month'])->max('total')); @endphp
            @forelse ($x['by_month'] as $r)<div class="eg-bar"><span>{{ $r['label'] }}</span><span class="t"><span style="width: {{ round($r['total'] / $mmax * 100) }}%"></span></span><b>{{ $r['total'] }} · {{ $r['won'] }} won</b></div>
            @empty<p class="crm-muted mb-0">No tenders in this period.</p>@endforelse
        </div></div>
</div>
