@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Quotes;
    $fmt = company()->date_format;
    $q = fn (array $extra) => route('crm.quotes.index', array_filter(array_merge(request()->except(['page', 'status', 'expiring']), $extra), fn ($v) => $v !== null && $v !== ''));
    $status = request('status', 'latest');
    $filtering = request()->anyFilled(['owner', 'search']);
@endphp
<div class="content-wrapper" data-swap-links>
    @if (\AppModules\CrmOpportunities\Services\OppAccess::edit() !== 'none')<a href="{{ route('crm.quotes.new') }}" class="btn btn-primary rounded f-14 openRightModal mb-3"><i class="fa fa-plus mr-1"></i>{{ __('New quote') }}</a>@endif
    <form method="GET" action="{{ route('crm.quotes.index') }}" id="qt-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'expiring'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-4 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Opportunity owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="col-md-8 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('QT-, opportunity, account') }}"></div>
        </div>
    </form>
    <p class="crm-muted">{{ __('A quote belongs to an opportunity: New quote asks which one. When it is approved, Send to client emails or WhatsApps the link.') }}</p>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'latest']) }}" class="crm-chip {{ $status === 'latest' && !request('expiring') ? 'is-active' : '' }}">{{ __('Latest versions') }} <b>{{ array_sum($counts) }}</b></a>
        @if ($waiting)<a href="{{ $q(['status' => 'mine']) }}" class="crm-chip {{ $status === 'mine' ? 'is-active' : '' }}"><i class="fa fa-hourglass-half text-warning"></i>{{ __('Waiting for my approval') }} <b>{{ $waiting }}</b></a>@endif
        @foreach (Quotes::STATUSES as $key => [$label, $colour])
            @if (($counts[$key] ?? 0) || in_array($key, ['draft', 'pending_approval', 'approved', 'sent'], true))
                <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
            @endif
        @endforeach
        <a href="{{ $q(['status' => 'all', 'expiring' => 1]) }}" class="crm-chip {{ request('expiring') ? 'is-active' : '' }}"><i class="fa fa-clock"></i>{{ __('Validity ending soon') }}</a>
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' && !request('expiring') ? 'is-active' : '' }}">{{ __('All versions') }}</a>
        <a href="{{ route('crm.opportunities.board') }}" class="crm-chip ml-auto"><i class="fa fa-columns"></i>{{ __('Pipeline') }}</a>
        @include('crm::partials.export-links', ['class' => 'crm-chip'])
    </div>
    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Quote') }}</th><th>{{ __('Opportunity · account') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Value · total') }}</th>@if ($margins)<th class="text-right">{{ __('Discount · margin') }}</th>@endif<th>{{ __('Valid until') }}</th><th>{{ __('Prepared by') }}</th></tr></thead>
                <tbody>
                    @forelse ($quotes as $r)
                        <tr>
                            <td><a href="{{ route('crm.quotes.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ $r->number }}</a>
                                @if (!$r->is_latest)<div class="crm-muted">{{ __('earlier version') }}</div>@endif</td>
                            <td>{{ $r->opp_name }}<div class="crm-muted">{{ $r->opp_number }} · {{ $r->client_name ?: '--' }}</div></td>
                            <td><span class="op-stage" style="--c: {{ Quotes::STATUSES[$r->status][1] }}">{{ __t(Quotes::label($r->status)) }}</span></td>
                            <td class="text-right text-nowrap">{{ $r->currency }} {{ \AppModules\Crm\Support\Money::num((float) $r->value, 2, $r->currency) }}<div class="crm-muted">{{ \AppModules\Crm\Support\Money::num((float) $r->total, 2, $r->currency) }}</div></td>
                            @if ($margins)<td class="text-right">{{ rtrim(rtrim(number_format((float) $r->discount_pct, 2), '0'), '.') }}%<div class="crm-muted">{{ $r->margin_pct !== null ? rtrim(rtrim(number_format((float) $r->margin_pct, 2), '0'), '.') . '%' : '--' }}</div></td>@endif
                            <td class="text-nowrap">{{ $r->validity_date ? \Carbon\Carbon::parse($r->validity_date)->translatedFormat($fmt) : '--' }}</td>
                            <td>{{ $r->prepared_name ?: '--' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-cards.no-record icon="file-invoice" message="{{ $filtering ? __('No quote matches these filters.') : __('No quotes here yet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $quotes])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#qt-filter', 'active' => $filtering, 'searchLabel' => 'Search quotes'])
@endsection
