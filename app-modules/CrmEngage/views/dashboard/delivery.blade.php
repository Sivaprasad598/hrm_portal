{{-- Sales Dashboard -> Delivery (SRS 6.3). Status, priority and delays as they stand now; on-time delivery is of the period. --}}
@php $x = $fg; $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat('d M Y') : '--'; @endphp
<div class="eg-kpi">
    <div class="eg-stat"><b>{{ $x['live'] }}</b><span>{{ __('Running projects · :v1 in all', ['v1' => $x['total']]) }}</span></div>
    <div class="eg-stat"><b>{{ $x['progress'] === null ? '--' : $x['progress'] . '%' }}</b><span>{{ __('Average progress') }}</span></div>
    <div class="eg-stat {{ $x['delayed']->count() ? 'is-red' : '' }}"><b>{{ $x['delayed']->count() }}</b><span>{{ __('Delayed') }}</span></div>
    <div class="eg-stat is-green"><b>{{ $x['on_time_rate'] === null ? '--' : $x['on_time_rate'] . '%' }}</b><span>{{ __('Delivered on time: :v1 of :v2', ['v1' => $x['on_time'], 'v2' => $x['done']]) }}</span></div>
    @if ($x['costs']->count())<div class="eg-stat {{ $x['over'] ? 'is-red' : '' }}"><b>{{ $money($x['cost']) }}</b><span>{{ __('Cost so far, budget :v1 · :v2 over budget', ['v1' => $money($x['budget']), 'v2' => $x['over']]) }}</span></div>@endif
</div>
<div class="eg-grid2">
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Projects by status') }}</h5></div>
        <div class="crm-card-body eg-bars">
            @php $m = max(1, collect($x['status'])->max('n')); @endphp
            @foreach ($x['status'] as $s)<a class="eg-bar text-dark" href="{{ route('crm.delivery.index', ['show' => $s['key']]) }}"><span>{{ __t($s['label']) }}</span><span class="t"><span style="width: {{ round($s['n'] / $m * 100) }}%; --c: {{ $s['colour'] }}"></span></span><b>{{ $s['n'] }}</b></a>@endforeach
        </div>
    </div>
    @foreach (['priority' => 'Running projects by priority', 'pe' => 'Running projects by project engineer'] as $k => $title)
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __t($title) }}</h5></div>
            <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ $k === 'pe' ? __('Project engineer') : __('Priority') }}</th><th class="text-right">{{ __('Projects') }}</th><th class="text-right">{{ __('Delayed') }}</th><th>{{ __('Progress') }}</th></tr></thead><tbody>
                @forelse ($x[$k] as $r)<tr><td>@if ($k === 'pe' && $r['key'])<a class="text-dark" href="{{ route('crm.delivery.index', ['pe' => $r['key']]) }}">{{ $r['label'] }}</a>@else{{ __t($r['label']) }}@endif</td><td class="text-right">{{ $r['n'] }}</td><td class="text-right {{ $r['delayed'] ? 'text-danger f-w-500' : '' }}">{{ $r['delayed'] }}</td>
                    <td style="min-width: 130px"><div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ $r['progress'] }}%"></span></span><b>{{ $r['progress'] }}%</b></div></td></tr>
                @empty<tr><td colspan="4" class="text-center crm-muted py-3">{{ __('No running projects.') }}</td></tr>@endforelse
            </tbody></table></div>
        </div>
    @endforeach
    @if ($x['costs']->count())
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Budget and actual cost') }}</h5><p>{{ __('Hours, expenses and outsourcing so far, against the budget. In INR.') }}</p></div>
            <div class="table-responsive" style="max-height: 360px"><table class="crm-table"><thead><tr><th>{{ __('Project') }}</th><th class="text-right">{{ __('Budget') }}</th><th class="text-right">{{ __('Cost') }}</th><th>{{ __('Used') }}</th></tr></thead><tbody>
                @foreach ($x['costs'] as $c)<tr><td><a href="{{ route('crm.delivery.show', $c['id']) }}" class="openRightModal text-dark">{{ $c['label'] }}</a><div class="crm-muted">{{ $c['code'] }} · {{ __('progress') }} {{ $c['progress'] }}%</div></td><td class="text-right text-nowrap">{{ $money($c['budget']) }}</td><td class="text-right text-nowrap">{{ $money($c['cost']) }}</td>
                    <td style="min-width: 120px"><div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ min(100, $c['pct']) }}%; --c: {{ $c['pct'] > 100 ? '#f04438' : ($c['pct'] > 85 ? '#f79009' : '#12b76a') }}"></span></span><b class="{{ $c['pct'] > 100 ? 'text-danger' : '' }}">{{ $c['pct'] }}%</b></div></td></tr>@endforeach
            </tbody></table></div>
        </div>
    @endif
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('Delayed projects') }}</h5><p>{{ __('Past the scheduled date and not completed. Longest first.') }}</p></div>
    <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Project') }}</th><th>{{ __('Account') }}</th><th>{{ __('Project engineer') }}</th><th>{{ __('Scheduled date') }}</th><th class="text-right">{{ __('Days late') }}</th><th class="text-right">{{ __('Progress') }}</th><th>{{ __('Reason') }}</th></tr></thead><tbody>
        @forelse ($x['delayed']->take(20) as $p)
            <tr><td><a href="{{ route('crm.delivery.show', $p->id) }}" class="openRightModal text-dark f-w-500">{{ $p->project_name }}</a><div class="crm-muted">{{ $p->project_short_code }}</div></td><td>{{ $p->client_name }}</td><td>{{ $p->pe_name ?: '--' }}</td><td>{{ $d($p->deadline) }}</td><td class="text-right text-danger f-w-500">{{ $p->late }}</td><td class="text-right">{{ (int) $p->completion_percent }}%</td>
                <td>@if ($p->delay_reason){{ $p->delay_reason }}@else<span class="text-danger">{{ __('No reason given') }}</span>@endif</td></tr>
        @empty<tr><td colspan="7" class="text-center crm-muted py-4">{{ __('No project is delayed.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
