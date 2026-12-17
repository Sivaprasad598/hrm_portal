{{-- Sales Dashboard -> Finance (SRS 6.3). Invoiced (credit and debit notes counted), received and GST are of the period; outstanding and ageing as they stand now. --}}
@php
    $x = $fg;
    $own = fn ($v, $c = null) => \AppModules\Crm\Support\Money::num((float) $v, 0, $c);
    $short = fn ($v) => ($v < 0 ? '-' : '') . $money(abs($v));
    $ageColours = ['#98a2b3', '#fdb022', '#f79009', '#f04438', '#b42318'];
@endphp
<div class="eg-kpi">
    <div class="eg-stat"><b>{{ $short($x['invoiced']) }}</b><span>{{ __('Invoiced') }}</span></div>
    <div class="eg-stat is-green"><b>{{ $short($x['received']) }}</b><span>{{ __('Received') }}</span></div>
    <div class="eg-stat"><b>{{ $short($x['due']) }}</b><span>{{ __('Outstanding now') }}</span></div>
    <div class="eg-stat {{ $x['overdue'] > 0 ? 'is-red' : '' }}"><b>{{ $short($x['overdue']) }}</b><span>{{ __('Overdue now') }}</span></div>
    <div class="eg-stat"><b>{{ $short(array_sum($x['gst'])) }}</b><span>{{ __('GST charged · CGST :v1 · SGST :v2 · IGST :v3', ['v1' => $short($x['gst']['cgst']), 'v2' => $short($x['gst']['sgst']), 'v3' => $short($x['gst']['igst'])]) }}</span></div>
</div>
<div class="eg-grid2">
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('How old the open invoices are') }}</h5><p>{{ __('Days past the due date, in INR.') }}</p></div>
        <div class="crm-card-body eg-bars">
            @php $m = max(1, collect($x['ages'])->max('value')); @endphp
            @foreach ($x['ages'] as $k => $a)<div class="eg-bar" title="{{ __t($k) }}: {{ $a['n'] }} · {{ $money($a['value']) }}"><span>{{ __t($k) }} <span class="crm-muted">({{ $a['n'] }})</span></span><span class="t"><span style="width: {{ round($a['value'] / $m * 100) }}%; --c: {{ $ageColours[$loop->index] }}"></span></span><b>{{ $money($a['value']) }}</b></div>@endforeach
        </div>
    </div>
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('By currency') }}</h5><p>{{ __('In the currency of the invoice.') }}</p></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Currency') }}</th><th class="text-right">{{ __('Invoiced') }}</th><th class="text-right">{{ __('Received') }}</th><th class="text-right">{{ __('Outstanding') }}</th><th class="text-right">{{ __('Overdue') }}</th></tr></thead><tbody>
            @forelse ($x['currencies'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-right text-nowrap">{{ $own($r['invoiced'], $r['label']) }}</td><td class="text-right text-nowrap">{{ $own($r['received'], $r['label']) }}</td><td class="text-right text-nowrap">{{ $own($r['due'], $r['label']) }}</td><td class="text-right text-nowrap {{ $r['overdue'] > 0 ? 'text-danger' : '' }}">{{ $own($r['overdue'], $r['label']) }}</td></tr>
            @empty<tr><td colspan="5" class="text-center crm-muted py-3">{{ __('Nothing in this period.') }}</td></tr>@endforelse
        </tbody></table></div>
    </div>
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('By client') }}</h5><p>{{ __('In INR. Who owes most first.') }}</p></div>
    <div class="table-responsive" style="max-height: 420px"><table class="crm-table"><thead><tr><th>{{ __('Client') }}</th><th class="text-right">{{ __('Invoiced') }}</th><th class="text-right">{{ __('Received') }}</th><th class="text-right">{{ __('Outstanding') }}</th><th class="text-right">{{ __('Overdue') }}</th></tr></thead><tbody>
        @forelse ($x['clients'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-right text-nowrap">{{ $short($r['invoiced']) }}</td><td class="text-right text-nowrap">{{ $short($r['received']) }}</td><td class="text-right text-nowrap f-w-500">{{ $short($r['due']) }}</td><td class="text-right text-nowrap {{ $r['overdue'] > 0 ? 'text-danger' : '' }}">{{ $short($r['overdue']) }}</td></tr>
        @empty<tr><td colspan="5" class="text-center crm-muted py-4">{{ __('Nothing in this period.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('Longest overdue') }}</h5></div>
    <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Client') }}</th><th>{{ __('Due date') }}</th><th class="text-right">{{ __('Days late') }}</th><th class="text-right">{{ __('Outstanding') }}</th></tr></thead><tbody>
        @forelse ($x['late'] as $i)<tr><td>{{ $i->invoice_number }}</td><td>{{ $i->client }}</td><td>{{ \Carbon\Carbon::parse($i->due_date)->translatedFormat('d M Y') }}</td><td class="text-right text-danger f-w-500">{{ $i->late }}</td><td class="text-right text-nowrap">{{ $i->currency_code ?: 'INR' }} {{ $own($i->due, $i->currency_code) }}</td></tr>
        @empty<tr><td colspan="5" class="text-center crm-muted py-4">{{ __('No invoice is overdue.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
