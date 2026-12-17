@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
    use AppModules\Crm\Support\Options;
    $fmt = company()->date_format;
    $tz = company()->timezone;
    $q = fn (array $extra) => route('crm.pos.index', array_filter(array_merge(request()->except(['page', 'show']), $extra), fn ($v) => $v !== null && $v !== ''));
    $show = request('show', 'open');
    $filtering = request()->anyFilled(['bd', 'line', 'search']);
    $today = now($tz)->toDateString();
    $soon = now($tz)->addDays(\AppModules\Crm\Support\CrmSettings::int('po.expiry_days', 30))->toDateString();
@endphp
<div class="content-wrapper" data-swap-links>
    @if ($canAdd)<a href="{{ route('crm.pos.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Record PO') }}</a>@endif
    <form method="GET" action="{{ route('crm.pos.index') }}" id="po-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (request('show'))<input type="hidden" name="show" value="{{ request('show') }}">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('BD member') }}</label>
                <select name="bd" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((string) request('bd') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Service line') }}</label>
                <select name="line" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::choices('service_line') + ['multiple' => __('Multiple')] as $k => $v)<option value="{{ $k }}" @selected(request('line') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-6 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('PO-, client PO no., opportunity, account') }}"></div>
        </div>
    </form>

    @if ($waiting->count())
        <div class="op-banner is-warn"><i class="fa fa-file-signature"></i>
            <span><b>{{ __(':v1 won :v2 for the PO:', ['v1' => $waiting->count(), 'v2' => $waiting->count() === 1 ? __('deal waits') : __('deals wait')]) }}</b>
                @foreach ($waiting->take(6) as $w)
                    @if ($canAdd)<a href="{{ route('crm.pos.create', ['opportunity' => $w->id]) }}" class="openRightModal">{{ $w->number }}</a>@else{{ $w->number }}@endif
                    <span class="crm-muted">({{ $w->client_name ?: $w->name }})</span>{{ !$loop->last ? ',' : '' }}
                @endforeach
                {{ $waiting->count() > 6 ? '…' : '' }}</span></div>
    @endif

    <div class="crm-chips">
        <a href="{{ $q(['show' => 'open']) }}" class="crm-chip {{ $show === 'open' ? 'is-active' : '' }}">{{ __('app.open') }} <b>{{ $counts['open'] }}</b></a>
        <a href="{{ $q(['show' => 'pending']) }}" class="crm-chip {{ $show === 'pending' ? 'is-active' : '' }}"><i class="fa fa-hourglass-half text-warning"></i>{{ $canVerify ? __('To verify') : __('Verification pending') }} <b>{{ $counts['pending'] }}</b></a>
        @if ($counts['rejected'])<a href="{{ $q(['show' => 'rejected']) }}" class="crm-chip {{ $show === 'rejected' ? 'is-active' : '' }}"><i class="fa fa-times-circle text-danger"></i>{{ __('Rejected') }} <b>{{ $counts['rejected'] }}</b></a>@endif
        @foreach (PurchaseOrders::STATUSES as $key => [$label, $colour])
            <a href="{{ $q(['show' => $key]) }}" class="crm-chip {{ $show === $key ? 'is-active' : '' }}"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ $q(['show' => 'expiring']) }}" class="crm-chip {{ $show === 'expiring' ? 'is-active' : '' }}"><i class="fa fa-clock"></i>{{ __('Expiring soon') }}</a>
        <a href="{{ $q(['show' => 'all']) }}" class="crm-chip {{ $show === 'all' ? 'is-active' : '' }}">{{ __('All') }}</a>
        <span class="ml-auto"></span>
        @include('crm::partials.export-links', ['class' => 'crm-chip'])
    </div>
    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>PO</th><th>{{ __('Account · opportunity') }}</th><th>{{ __('Verification') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Value · invoiced') }}</th><th>{{ __('Dates') }}</th><th>{{ __('BD member') }}</th></tr></thead>
                <tbody>
                    @forelse ($pos as $r)
                        @php $inv = $invoiced[$r->id] ?? 0; $valueInr = PurchaseOrders::inr($r); @endphp
                        <tr>
                            <td><a href="{{ route('crm.pos.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ $r->number }}</a>
                                <div class="crm-muted">{{ $r->award_evidence ? __('Award ref.') : __('Client PO') }} {{ $r->client_po_number }}</div></td>
                            <td>{{ $r->client_name ?: '--' }}<div class="crm-muted">{{ $r->opp_number }} · {{ \Illuminate\Support\Str::limit($r->opp_name, 40) }}</div></td>
                            <td><span class="op-stage" style="--c: {{ PurchaseOrders::VERIFICATION[$r->verification][1] }}">{{ __t(PurchaseOrders::VERIFICATION[$r->verification][0]) }}</span></td>
                            <td><span class="op-stage" style="--c: {{ PurchaseOrders::STATUSES[$r->status][1] }}">{{ __t(PurchaseOrders::label($r->status)) }}</span></td>
                            <td class="text-right text-nowrap">{{ $r->currency }} {{ \AppModules\Crm\Support\Money::num((float) $r->value, 2, $r->currency) }}
                                <div class="crm-muted">{{ $valueInr > 0 ? round($inv / $valueInr * 100) : 0 }}% · ₹{{ \AppModules\Crm\Support\Money::num($inv, 0) }}</div></td>
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->po_date)->translatedFormat($fmt) }}
                                @if ($r->expiry_date)<div class="crm-muted {{ $r->expiry_date < $today ? 'text-danger' : ($r->expiry_date <= $soon && !in_array($r->status, ['closed', 'cancelled', 'fully_invoiced'], true) ? 'text-warning' : '') }}">{{ __('expires') }} {{ \Carbon\Carbon::parse($r->expiry_date)->translatedFormat($fmt) }}</div>@endif</td>
                            <td>{{ $r->bd_name ?: '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="file-signature" message="{{ $filtering ? __('No PO matches these filters.') : __('No purchase orders here yet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $pos])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#po-filter', 'active' => $filtering, 'searchLabel' => 'Search purchase orders'])
@endsection
