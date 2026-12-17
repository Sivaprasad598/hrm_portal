{{-- Sales Dashboard -> Pipeline: SRS 6.3 Executive + Sales pipeline. Open work is as it stands now; won, lost and the steps are of the period. --}}
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    $x = $fg;
    $own = fn ($v, $c) => $c . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 0, $c);
    $today = now(company()->timezone)->toDateString();
    $most = max(1, collect($x['stages'])->max('value'));
    $pct = $x['target'] > 0 ? (int) round($x['forecast'] / $x['target'] * 100) : null;
    $base = max(1, $x['target'], $x['forecast']);
@endphp
<div class="eg-kpi" style="grid-template-columns: repeat(auto-fit, minmax(145px, 1fr))">
    <div class="eg-stat"><b>{{ $money($x['value']) }}</b><span>{{ __('Open pipeline · :v1 deals', ['v1' => $x['open']]) }}</span></div>
    <div class="eg-stat"><b>{{ $money($x['weighted']) }}</b><span>{{ __('Weighted by probability') }}</span></div>
    <div class="eg-stat is-green"><b>{{ $money($x['won_value']) }}</b><span>{{ __('Won · :v1 deals', ['v1' => $x['won']]) }}</span></div>
    <div class="eg-stat"><b>{{ $x['win_rate'] === null ? '--' : $x['win_rate'] . '%' }}</b><span>{{ __('Win rate · :v1 won, :v2 lost', ['v1' => $x['won'], 'v2' => $x['lost']]) }}</span></div>
    <div class="eg-stat"><b>{{ $x['deal'] === null ? '--' : $money($x['deal']) }}</b><span>{{ __('Average deal size') }}</span></div>
    <div class="eg-stat"><b>{{ $x['cycle'] === null ? '--' : $x['cycle'] }}</b><span>{{ __('Days from opening to winning') }}</span></div>
</div>
<div class="eg-kpi" style="grid-template-columns: repeat(auto-fit, minmax(145px, 1fr))">
    <div class="eg-stat {{ $x['late'] ? 'is-red' : '' }}"><b>{{ $x['late'] }}</b><span>{{ __('Close date has passed') }}</span></div>
    <div class="eg-stat {{ $x['moved'] ? 'is-amber' : '' }}"><b>{{ $x['moved'] }}</b><span>{{ __('Close date moved later in the period') }}</span></div>
    <div class="eg-stat {{ $x['stale'] ? 'is-amber' : '' }}"><b>{{ $x['stale'] }}</b><span>{{ __('Stale: no activity or next step overdue') }}</span></div>
    <div class="eg-stat"><b>{{ $x['soon'] }}</b><span>{{ __('Should close within 14 days') }}</span></div>
    @if ($x['tenders_soon'] !== null)<div class="eg-stat {{ $x['tenders_soon'] ? 'is-amber' : '' }}"><b>{{ $x['tenders_soon'] }}</b><span>{{ __('Tender deadlines within 7 days') }}</span></div>@endif
</div>
<div class="eg-grid2">
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Open value by stage') }}</h5><p>{{ __('All open deals in INR; after the slash, weighted by probability.') }}</p></div>
        <div class="crm-card-body eg-bars">
            @foreach ($x['stages'] as $k => $s)
                <a class="eg-bar text-dark" href="{{ route('crm.opportunities.index', ['stage' => $k] + ($only ? ['owner' => $only] : [])) }}" title="{{ __t($s['label']) }}: {{ $money($s['value']) }} / {{ $money($s['weighted']) }}">
                    <span>{{ __t($s['label']) }} <span class="crm-muted">({{ $s['n'] }})</span></span><span class="t"><span style="width: {{ round($s['value'] / $most * 100) }}%"></span></span><b>{{ $money($s['value']) }} <span class="crm-muted f-w-400">/ {{ $money($s['weighted']) }}</span></b></a>
            @endforeach
            @if ($x['unpriced'])<div class="crm-muted">{{ __(':v1 deals have a currency without a rate and are not in the totals.', ['v1' => $x['unpriced']]) }} <a href="{{ route('crm.targets') }}">{{ __('Set the rates') }}</a></div>@endif
        </div>
    </div>
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Forecast against target') }}</h5><p>{{ $x['quarter'] }}</p></div>
        <div class="crm-card-body">
            <div class="eg-bars">
                <div class="eg-bar"><span>{{ __('Target') }}</span><span class="t"><span style="width: {{ round($x['target'] / $base * 100) }}%; --c: #98a2b3"></span></span><b>{{ $x['target'] > 0 ? $money($x['target']) : __('Not set') }}</b></div>
                <div class="eg-bar"><span>{{ __('POs received') }}</span><span class="t"><span style="width: {{ round($x['achieved'] / $base * 100) }}%; --c: #12b76a"></span></span><b>{{ $money($x['achieved']) }}</b></div>
                <div class="eg-bar"><span>{{ __('Still to close (weighted)') }}</span><span class="t"><span style="width: {{ round($x['to_close'] / $base * 100) }}%"></span></span><b>{{ $money($x['to_close']) }}</b></div>
            </div>
            <div class="mt-3">{{ __('Forecast') }}: <b>{{ $money($x['forecast']) }}</b>@if ($pct !== null) <span class="crm-muted">· {{ __(':v1% of the target', ['v1' => $pct]) }}</span>@endif</div>
        </div>
    </div>
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Stage by service line') }}</h5><p>{{ __('Open value in INR.') }}</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Stage') }}</th>@foreach ($x['lines'] as $l)<th class="text-right">{{ Opportunities::lineLabel($l) ?: __('Not set') }}</th>@endforeach<th class="text-right">{{ __('Total') }}</th></tr></thead><tbody>
            @foreach ($x['stages'] as $s)
                <tr><td>{{ __t($s['label']) }}</td>@foreach ($x['lines'] as $l)<td class="text-right text-nowrap">{{ $s['lines'][$l] ? $money($s['lines'][$l]) : '--' }}</td>@endforeach<td class="text-right text-nowrap f-w-500">{{ $money($s['value']) }}</td></tr>
            @endforeach
        </tbody></table></div>
    </div>
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('How deals move') }}</h5><p>{{ __('Deals that entered each stage in the period, how many went further, and the days spent there.') }}</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Stage') }}</th><th class="text-right">{{ __('Entered') }}</th><th>{{ __('Went further') }}</th><th class="text-right">{{ __('Average days') }}</th></tr></thead><tbody>
            @foreach ($x['steps'] as $s)
                <tr><td>{{ __t($s['label']) }}</td><td class="text-right text-nowrap">{{ $s['entered'] }}</td>
                    <td style="min-width: 140px">@if ($s['rate'] === null)<span class="crm-muted">--</span>@else<div class="eg-bar" style="grid-template-columns: 1fr auto" title="{{ $s['moved'] }} / {{ $s['entered'] }}"><span class="t"><span style="width: {{ $s['rate'] }}%"></span></span><b>{{ $s['rate'] }}%</b></div>@endif</td>
                    <td class="text-right text-nowrap">{{ $s['days'] ?? '--' }}</td></tr>
            @endforeach
        </tbody></table></div>
    </div>
    @foreach (['reasons' => ['Why we lose', 'The loss reasons of the deals lost in the period.'], 'competitors' => ['Lost to', 'The competitor named on the lost deals.']] as $k => [$title, $note])
        @php $m = max(1, collect($x[$k])->max('n')); @endphp
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __t($title) }}</h5><p>{{ __t($note) }}</p></div>
            <div class="crm-card-body eg-bars">
                @forelse (array_slice($x[$k], 0, 8) as $r)<div class="eg-bar" title="{{ $money($r['value']) }}"><span>{{ $k === 'reasons' || $r['label'] === 'Not set' ? __t($r['label']) : $r['label'] }}</span><span class="t"><span style="width: {{ round($r['n'] / $m * 100) }}%; --c: #f04438"></span></span><b>{{ $r['n'] }} · {{ $money($r['value']) }}</b></div>
                @empty<p class="crm-muted mb-0">{{ __('No deals lost in this period.') }}</p>@endforelse
            </div>
        </div>
    @endforeach
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Open value by currency') }}</h5><p>{{ __('In the currency of the deal, and in INR.') }}</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Currency') }}</th><th class="text-right">{{ __('Deals') }}</th><th class="text-right">{{ __('Value') }}</th><th class="text-right">{{ __('In INR') }}</th></tr></thead><tbody>
            @forelse ($x['currencies'] as $r)<tr><td>{{ $r['label'] ?: 'INR' }}</td><td class="text-right">{{ $r['n'] }}</td><td class="text-right text-nowrap">{{ $own($r['sum'], $r['label'] ?: 'INR') }}</td><td class="text-right text-nowrap">{{ $money($r['value']) }}</td></tr>
            @empty<tr><td colspan="4" class="text-center crm-muted py-3">{{ __('No open deals.') }}</td></tr>@endforelse
        </tbody></table></div>
    </div>
    @if ($owed !== null)
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Clients still owe') }}</h5><p>{{ __('Open invoices, per currency.') }} <a href="{{ $url(['tab' => 'finance']) }}">{{ __('Finance') }}</a></p></div>
            <div class="crm-card-body">@forelse ($owed as $c => $v)<div class="d-flex justify-content-between py-1"><span>{{ $c }}</span><b>{{ $own($v, $c) }}</b></div>@empty<p class="crm-muted mb-0">{{ __('Nothing outstanding.') }}</p>@endforelse</div>
        </div>
    @endif
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('Needs attention') }}</h5><p>{{ __('Close date passed, next step overdue, or nothing done for a while. Biggest first.') }}</p></div>
    <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Opportunity') }}</th><th>{{ __('Account') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Stage') }}</th><th class="text-right">{{ __('Value') }}</th><th>{{ __('Close date') }}</th><th>{{ __('Next step') }}</th></tr></thead><tbody>
        @forelse ($x['attention'] as $o)
            <tr><td><a href="{{ route('crm.opportunities.show', $o->id) }}" class="openRightModal text-dark f-w-500">{{ $o->name }}</a><div class="crm-muted">{{ $o->number }}</div></td><td>{{ $o->client_name }}</td><td>{{ $o->owner_name }}</td><td>{{ __t(Opportunities::label($o->stage)) }}</td>
                <td class="text-right text-nowrap">{{ $own($o->estimated_value, $o->currency) }}</td><td class="{{ $o->expected_close_date && $o->expected_close_date < $today ? 'text-danger' : '' }}">{{ $o->expected_close_date ? \Carbon\Carbon::parse($o->expected_close_date)->translatedFormat('d M Y') : '--' }}</td>
                <td>{{ $o->next_step ?: '--' }}<div class="{{ $o->next_step_date && $o->next_step_date < $today ? 'text-danger' : 'crm-muted' }}">{{ $o->next_step_date ? \Carbon\Carbon::parse($o->next_step_date)->translatedFormat('d M Y') : '' }}</div></td></tr>
        @empty<tr><td colspan="7" class="text-center crm-muted py-4">{{ __('Nothing needs attention.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
