{{-- Won / lost, the last 12 months (phase 5): on the AI desk's Monthly review tab. Needs $winLoss. --}}
@php $wl = $winLoss; $all = $wl['won'] + $wl['lost']; @endphp
<div class="cai-brief mt-3">
    <h5><i class="fa fa-balance-scale mr-1"></i>{{ __('Won and lost, last 12 months') }}</h5>
    @if (!$all)
        <p class="crm-muted f-13 mb-0">{{ __('No deals or tenders closed in the last 12 months.') }}</p>
    @else
        <p class="f-13">{{ __('Won :v1 of :v2 deals and tenders (:v3%).', ['v1' => $wl['won'], 'v2' => $all, 'v3' => round(100 * $wl['won'] / $all)]) }}</p>
        <div class="row">
            <div class="col-md-4"><h5>{{ __('Why we lost') }}</h5>
                <ul>@forelse ($wl['reasons'] as $k => $v)<li>{{ $k === '--' ? __('No reason given') : __t($k) }}: {{ $v }}</li>@empty<li class="crm-muted">--</li>@endforelse</ul></div>
            <div class="col-md-4"><h5>{{ __('Lost to') }}</h5>
                <ul>@forelse ($wl['competitors'] as $k => $v)<li>{{ $k }}: {{ $v }}</li>@empty<li class="crm-muted">{{ __('No competitor recorded.') }}</li>@endforelse</ul></div>
            <div class="col-md-4"><h5>{{ __('By service line') }}</h5>
                <ul>@foreach ($wl['lines'] as $k => $v)<li>{{ $k === '--' ? __('Not set') : __t($k) }}: {{ __(':v1 won, :v2 lost', ['v1' => $v['won'], 'v2' => $v['lost']]) }}</li>@endforeach</ul></div>
        </div>
    @endif
</div>
