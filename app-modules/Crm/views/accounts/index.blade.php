@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@php
    $fmt = company()->date_format;
    $filtering = request()->anyFilled(['search', 'owner', 'type', 'lifecycle', 'currency', 'tier', 'line', 'country']);
    $file = fn ($format) => route('crm.accounts.export', array_filter(request()->except(['page', 'per_page'])) + ['format' => $format]);
    $chip = fn ($missing) => route('crm.accounts.index', array_filter(array_merge(request()->except(['missing', 'page']), ['missing' => $missing])));
@endphp
<div class="content-wrapper" data-swap-links>

    <form method="GET" action="{{ route('crm.accounts.index') }}" id="crm-accounts-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (request('missing'))<input type="hidden" name="missing" value="{{ request('missing') }}">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    <option value="none" @selected(request('owner') === 'none')>{{ __('No owner') }}</option>
                    @foreach ($owners as $o)
                        <option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Organisation type') }}</label>
                <select name="type" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($types as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __t($v) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Lifecycle') }}</label>
                <select name="lifecycle" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($lifecycles as $k => $v)<option value="{{ $k }}" @selected(request('lifecycle') === $k)>{{ __t($v) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Currency') }}</label>
                <select name="currency" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($currencies as $k => $v)<option value="{{ $k }}" @selected(request('currency') === $k)>{{ $k }}</option>@endforeach
                </select>
            </div>
            @foreach (['line' => ['Service line', $lines], 'tier' => ['Account tier', $tiers], 'country' => ['Country', $countries]] as $name => [$label, $list])
                <div class="col-md-2 col-6 mb-2">
                    <label class="f-13 text-dark-grey mb-1">{{ __t($label) }}</label>
                    <select name="{{ $name }}" class="form-control select-picker" data-live-search="{{ $name === 'country' ? 'true' : 'false' }}" data-size="8">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($list as $k => $v)<option value="{{ $k }}" @selected((string) request($name) === (string) $k)>{{ $name === 'country' ? $v : __t($v) }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-md-3 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Company, Client Code, contact, email, GSTIN') }}">
            </div>
        </div>
    </form>


    <div class="crm-chips">
        <a href="{{ $chip(null) }}" class="crm-chip {{ !request('missing') ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $counts['all'] }}</b></a>
        <a href="{{ $chip('code') }}" class="crm-chip {{ request('missing') === 'code' ? 'is-active' : '' }}"><i class="fa fa-exclamation-circle text-danger"></i>{{ __('No Client Code') }} <b>{{ $counts['no_code'] }}</b></a>
        <a href="{{ $chip('owner') }}" class="crm-chip {{ request('missing') === 'owner' ? 'is-active' : '' }}"><i class="fa fa-user-slash"></i>{{ __('No owner') }} <b>{{ $counts['no_owner'] }}</b></a>
        <a href="{{ $chip('review') }}" class="crm-chip {{ request('missing') === 'review' ? 'is-active' : '' }}"><i class="fa fa-calendar-check"></i>{{ __('Review due') }} <b>{{ $counts['review'] }}</b></a>
        @if (Route::has('crm.groups.index'))
            <a href="{{ route('crm.groups.index') }}" class="crm-chip ml-auto"><i class="fa fa-sitemap"></i>{{ __('Account groups') }}</a>
            <a href="{{ route('crm.empanelment.index') }}" class="crm-chip"><i class="fa fa-id-card"></i>{{ __('Vendor empanelment') }}</a>
        @endif
        <a href="{{ $file('xlsx') }}" class="crm-chip no-swap" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $file('csv') }}" class="crm-chip no-swap" download>CSV</a>
    </div>
    @php
        // CRM engage: account health for the accounts on this page
        $health = class_exists(\AppModules\CrmEngage\Services\AccountInsights::class)
            ? \AppModules\CrmEngage\Services\AccountInsights::healthMany($accounts->getCollection()->pluck('user_id')->all()) : [];
    @endphp
    @if ($health) @include('crmengage::styles') @endif

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>{{ __('Account') }}</th>
                        <th>{{ __('Client Code') }}</th>
                        <th>{{ __('Owner') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Currency · Terms') }}</th>
                        <th>GST</th>
                        <th>{{ __('Lifecycle') }}</th>
                        <th class="text-right">{{ __('Open pipeline') }}</th>
                        <th class="text-right">{{ __('Revenue this year') }}</th>
                        @if ($health)<th>{{ __('Health') }}</th>@endif
                        <th>{{ __('Last activity · Next') }}</th>
                        <th class="text-right"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $a)
                        @php
                            $act = $activity[$a->user_id] ?? null;
                            $panel = route('crm.accounts.show', $a->user_id);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ $panel }}" class="openRightModal text-dark f-w-500">{{ $a->company_name ?: $a->name }}</a>
                                <div class="crm-muted">{{ \AppModules\Crm\Services\Accounts::number($a) }} · {{ $a->name }}{{ $a->user_status !== 'active' ? ' · ' . __('inactive') : '' }}</div>
                            </td>
                            <td>
                                @if ($a->client_code)
                                    <span class="crm-code">{{ $a->client_code }}</span>
                                @else
                                    <span class="crm-code is-missing">{{ __('Not set') }}</span>
                                @endif
                            </td>
                            <td>{!! $a->owner_name ? e($a->owner_name) : '<span class="crm-muted">--</span>' !!}</td>
                            <td>{{ \AppModules\Crm\Support\Options::show('organisation_type', $a->organisation_type) ?? '--' }}</td>
                            <td>{{ $a->default_currency ?: '--' }}<span class="crm-muted"> · {{ \AppModules\Crm\Support\Options::show('payment_terms', $a->default_payment_terms) ?? '--' }}</span></td>
                            <td>
                                @if ($a->gst_number)
                                    <span class="f-13">{{ $a->gst_number }}</span>
                                @endif
                                <div class="crm-muted">{{ \AppModules\Crm\Support\Options::show('gst_registration', $a->gst_registration_type) ?? __('Registration not set') }}</div>
                            </td>
                            <td><span class="crm-badge" data-v="{{ $a->lifecycle_status }}">{{ \AppModules\Crm\Support\Options::show('lifecycle', $a->lifecycle_status) ?? '--' }}</span></td>
                            @php [$open, $ytd] = $figures[$a->user_id] ?? [0, 0]; @endphp
                            <td class="text-right text-nowrap">{{ $open > 0 ? '₹' . \AppModules\Crm\Support\Money::num($open) : '--' }}</td>
                            <td class="text-right text-nowrap">{{ $ytd > 0 ? '₹' . \AppModules\Crm\Support\Money::num($ytd) : '--' }}</td>
                            @if ($health)
                                @php $hh = $health[(int) $a->user_id] ?? null; @endphp
                                <td>@if ($hh)<span class="eg-health" data-v="{{ $hh['label'] }}" title="{{ collect($hh['parts'])->map(fn ($p) => $p[2])->implode(' · ') }}">{{ $hh['score'] }}</span>@endif</td>
                            @endif
                            <td class="crm-muted">
                                {{ $act && $act->last_at ? \Carbon\Carbon::parse($act->last_at)->timezone(company()->timezone)->translatedFormat($fmt) : __('None yet') }}
                                @if ($act && $act->next_at)
                                    <div class="text-warning">{{ __('Next :v1', ['v1' => \Carbon\Carbon::parse($act->next_at)->translatedFormat($fmt)]) }}</div>
                                @endif
                            </td>
                            <td class="text-right text-nowrap">
                                @if (Route::has('crm.accounts.360'))<a href="{{ route('crm.accounts.360', $a->user_id) }}" class="btn btn-outline-secondary btn-sm" title="{{ __('Company 360') }}">360</a>@endif
                                <a href="{{ $panel }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $health ? 12 : 11 }}"><x-cards.no-record icon="building" message="{{ $filtering || request('missing') ? __('No account matches these filters.') : __('No clients yet. Add clients in Clients; their CRM details are kept here.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $accounts])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#crm-accounts-filter', 'active' => $filtering, 'searchLabel' => 'Search accounts'])
@endsection
