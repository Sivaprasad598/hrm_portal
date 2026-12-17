{{-- Sales Dashboard -> Account growth (SRS 6.3). Revenue = POs received in the period; invoiced before tax is shown to people who see the invoices. --}}
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    $x = $fg;
    $fin = $more['finance'];
    $cuts = ['account' => ['By account', 'Account'], 'group' => ['By parent group', 'Parent group'], 'line' => ['By service line', 'Service line'], 'country' => ['By country', 'Country']];
@endphp
<div class="eg-kpi">
    <div class="eg-stat"><b>{{ $money($x['value']) }}</b><span>{{ __('POs received') }}</span></div>
    @if ($fin)<div class="eg-stat"><b>{{ $money($x['invoiced']) }}</b><span>{{ __('Invoiced before tax') }}</span></div>@endif
    <div class="eg-stat is-green"><b>{{ $x['repeat_rate'] === null ? '--' : $x['repeat_rate'] . '%' }}</b><span>{{ __('Came back: :v1 of :v2 clients have 2 or more projects', ['v1' => $x['repeat'], 'v2' => $x['clients']]) }}</span></div>
    <div class="eg-stat"><b>{{ $x['gap'] ?? '--' }}</b><span>{{ __('Days between projects of a client') }}</span></div>
    <div class="eg-stat"><b>{{ $money($x['cross_value']) }}</b><span>{{ __('Cross-sell pipeline · :v1 deals', ['v1' => $x['cross_n']]) }}</span></div>
</div>
@if ($x['unpriced'])<p class="crm-muted">{{ __(':v1 POs have a currency without a rate and are not in the totals.', ['v1' => $x['unpriced']]) }} <a href="{{ route('crm.targets') }}">{{ __('Set the rates') }}</a></p>@endif
<div class="crm-chips">
    @foreach ($x['lifecycle'] as $l)<a href="{{ route('crm.accounts.index', ['lifecycle' => $l['key']]) }}" class="crm-chip">{{ __t($l['label']) }} <b>{{ $l['n'] }}</b></a>@endforeach
</div>
<div class="eg-grid2">
    @foreach ($cuts as $k => [$title, $head])
        @php $m = max(1, collect($x['cut'][$k])->max('value')); @endphp
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __t($title) }}</h5></div>
            <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __t($head) }}</th><th>{{ __('POs received') }}</th>@if ($fin)<th class="text-right">{{ __('Invoiced') }}</th>@endif</tr></thead><tbody>
                @forelse (array_slice($x['cut'][$k], 0, 10) as $r)
                    <tr><td>{{ in_array($r['label'], ['Not set', 'No parent group'], true) ? __t($r['label']) : $r['label'] }}</td>
                        <td style="min-width: 150px"><div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ round($r['value'] / $m * 100) }}%"></span></span><b>{{ $money($r['value']) }}</b></div></td>
                        @if ($fin)<td class="text-right text-nowrap">{{ $money($r['invoiced']) }}</td>@endif</tr>
                @empty<tr><td colspan="3" class="text-center crm-muted py-3">{{ __('Nothing in this period.') }}</td></tr>@endforelse
            </tbody></table></div>
        </div>
    @endforeach
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('Cross-sell pipeline') }}</h5><p>{{ __('Open deals with clients we already work for, in another service line or as an expansion.') }}</p></div>
    <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Opportunity') }}</th><th>{{ __('Account') }}</th><th>{{ __('Service line') }}</th><th>{{ __('Stage') }}</th><th class="text-right">{{ __('Value') }}</th></tr></thead><tbody>
        @forelse ($x['cross'] as $o)
            <tr><td><a href="{{ route('crm.opportunities.show', $o->id) }}" class="openRightModal text-dark f-w-500">{{ $o->name }}</a><div class="crm-muted">{{ $o->number }}</div></td><td>{{ $o->client_name }}</td><td>{{ Opportunities::lineLabel($o->service_line) }}</td><td>{{ __t(Opportunities::label($o->stage)) }}</td><td class="text-right text-nowrap">{{ $o->currency }} {{ \AppModules\Crm\Support\Money::num((float) $o->estimated_value, 0, $o->currency) }}</td></tr>
        @empty<tr><td colspan="5" class="text-center crm-muted py-4">{{ __('No cross-sell deals open.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
