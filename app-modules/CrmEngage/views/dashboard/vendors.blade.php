{{-- Sales Dashboard -> Vendor registrations (SRS 6.3), as they stand now. --}}
@php $x = $fg; $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat('d M Y') : '--'; @endphp
<div class="eg-kpi">
    <div class="eg-stat"><b>{{ $x['total'] }}</b><span>{{ __('Registrations · :v1 in progress', ['v1' => $x['open']]) }}</span></div>
    @foreach ($x['expiring'] as $days => $n)<a href="{{ route('crm.empanelment.index', ['status' => 'all', 'expiring' => $days]) }}" class="eg-stat text-dark {{ $n ? 'is-amber' : '' }}"><b>{{ $n }}</b><span>{{ __('Certificates ending in :v1 days', ['v1' => $days]) }}</span></a>@endforeach
    <div class="eg-stat {{ $x['expired'] ? 'is-red' : '' }}"><b>{{ $x['expired'] }}</b><span>{{ __('Certificates ended') }}</span></div>
    <a href="{{ route('crm.empanelment.index', ['status' => 'all', 'renewal' => 'due']) }}" class="eg-stat text-dark {{ $x['due'] ? 'is-red' : '' }}"><b>{{ $x['due'] }}</b><span>{{ __('Renewals due') }}</span></a>
</div>
<div class="eg-grid2">
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('By status') }}</h5></div>
        <div class="crm-card-body eg-bars">
            @php $m = max(1, collect($x['status'])->max('n')); @endphp
            @foreach ($x['status'] as $s)<a class="eg-bar text-dark" href="{{ route('crm.empanelment.index', ['status' => $s['key']]) }}"><span>{{ __t($s['label']) }}</span><span class="t"><span style="width: {{ round($s['n'] / $m * 100) }}%; --c: {{ $s['colour'] }}"></span></span><b>{{ $s['n'] }}</b></a>@endforeach
        </div>
    </div>
    <div class="crm-card"><div class="crm-card-head"><h5>{{ __('By category') }}</h5></div>
        <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Category') }}</th><th class="text-right">{{ __('Registrations') }}</th><th class="text-right">{{ __('In progress') }}</th><th class="text-right">{{ __('With a vendor ID') }}</th></tr></thead><tbody>
            @forelse ($x['categories'] as $r)<tr><td>{{ __t($r['label']) }}</td><td class="text-right">{{ $r['n'] }}</td><td class="text-right">{{ $r['open'] }}</td><td class="text-right">{{ $r['ids'] }}</td></tr>
            @empty<tr><td colspan="4" class="text-center crm-muted py-3">{{ __('No registrations yet.') }}</td></tr>@endforelse
        </tbody></table></div>
    </div>
</div>
<div class="crm-card rc-list-card mt-3"><div class="crm-card-head"><h5>{{ __('Ending soon or due for renewal') }}</h5></div>
    <div class="table-responsive"><table class="crm-table"><thead><tr><th>{{ __('Account') }}</th><th>{{ __('Vendor ID') }}</th><th>{{ __('Certificate ends') }}</th><th>{{ __('Renewal due') }}</th><th>{{ __('Owner') }}</th></tr></thead><tbody>
        @forelse ($x['next'] as $r)<tr><td><a href="{{ route('crm.empanelment.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ $r->company_name }}</a></td><td>{{ $r->vendor_code ?: '--' }}</td><td>{{ $d($r->certificate_expiry) }}</td><td>{{ $d($r->renewal_due) }}</td><td>{{ $r->owner_name ?: '--' }}</td></tr>
        @empty<tr><td colspan="5" class="text-center crm-muted py-4">{{ __('Nothing ends in the next 90 days.') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
