@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmengage::styles')
@php use AppModules\CrmEngage\Services\Dashboards; use AppModules\CrmEngage\Services\Targets; $money = fn ($v) => Dashboards::money((float) $v); @endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.dashboard') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('Dashboard') }}</a>
        <form method="GET" action="{{ route('crm.targets') }}" class="d-flex ml-auto" style="gap: 8px">
            <select name="fy" class="form-control" onchange="PageSwap.submit(this.form)">
                @foreach ($years as $y)<option value="{{ $y }}" @selected($fy === $y)>FY {{ $y }}-{{ substr((string) ($y + 1), 2) }}</option>@endforeach
            </select>
            <select name="q" class="form-control" onchange="PageSwap.submit(this.form)">
                @foreach ([1 => 'Q1 Apr-Jun', 2 => 'Q2 Jul-Sep', 3 => 'Q3 Oct-Dec', 4 => 'Q4 Jan-Mar'] as $k => $v)<option value="{{ $k }}" @selected($q === $k)>{{ __t($v) }}</option>@endforeach
            </select>
        </form>
    </div>

    <div class="crm-card mb-3">
        <div class="crm-card-head"><h5>{{ __('Targets · :v1', ['v1' => __t($label)]) }}</h5>
            <p>{{ __('One target per sales person per quarter. Achieved = the value before tax of the POs dated in the quarter and credited to them; a foreign PO counts at its own rate.') }}</p></div>
        <form id="eg-targets" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.targets.save') }}')">
            @csrf
            <input type="hidden" name="fy" value="{{ $fy }}"><input type="hidden" name="q" value="{{ $q }}">
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __('Sales person') }}</th><th style="width: 180px">{{ __('Target') }}</th><th style="width: 120px">{{ __('Currency') }}</th><th>{{ __('Achieved') }}</th><th>{{ __('Reason for a change') }}</th></tr></thead>
                    <tbody>
                        @forelse ($people as $p)
                            @php
                                $t = $targets[$p->id] ?? null;
                                $got = $achieved[$p->id] ?? ['value' => 0, 'count' => 0, 'unpriced' => 0];
                                $tInr = $t ? Targets::inr((float) $t->amount, $t->currency) : null;
                                $pct = $tInr ? (int) round($got['value'] / $tInr * 100) : null;
                            @endphp
                            <tr>
                                <td class="f-w-500">{{ $p->name }}@if ($t && $t->revision_reason)<div class="crm-muted">{{ __('Changed: :v1', ['v1' => $t->revision_reason]) }}</div>@endif</td>
                                <td><input type="number" step="0.01" min="0" name="amount[{{ $p->id }}]" style="min-width: 120px" class="form-control" value="{{ $t ? (float) $t->amount : '' }}" @disabled(!$canManage) placeholder="--"></td>
                                <td><select name="currency[{{ $p->id }}]" style="min-width: 84px" class="form-control" @disabled(!$canManage)>
                                    @foreach ($currencies as $code => $name)<option value="{{ $code }}" @selected(($t->currency ?? 'INR') === $code)>{{ $code }}</option>@endforeach
                                </select></td>
                                <td style="min-width: 220px">
                                    @if ($pct !== null)
                                        <div class="eg-bar" style="grid-template-columns: 1fr auto"><span class="t"><span style="width: {{ min(100, $pct) }}%; --c: {{ $pct >= 100 ? '#12b76a' : '#f79009' }}"></span></span><b>{{ $pct }}%</b></div>
                                    @endif
                                    <div class="crm-muted">{{ __(':v1 from :v2 PO(s)', ['v1' => $money($got['value']), 'v2' => $got['count']]) }}{{ $got['unpriced'] ? ' · ' . __(':v1 without a rate', ['v1' => $got['unpriced']]) : '' }}
                                        @if ($tInr) · balance {{ $money(max(0, $tInr - $got['value'])) }}@endif</div>
                                </td>
                                <td><input type="text" name="reason[{{ $p->id }}]" class="form-control" maxlength="255" @disabled(!$canManage) placeholder="{{ $t ? __('Needed if you change it') : '' }}"></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center crm-muted py-4">{{ __('Nobody holds a sales role (Sales Person / Sales Manager) yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canManage && $people->isNotEmpty())<div class="crm-card-body pt-3"><button type="submit" class="btn btn-primary">{{ __('Save targets') }}</button></div>@endif
        </form>
    </div>

    @if ($canManage)
        <div class="crm-card">
            <div class="crm-card-head"><h5>{{ __('Currency rates') }}</h5><p>{{ __('INR for one unit, used to add up foreign-currency values on the dashboards and targets. Leave empty to leave that currency out.') }}</p></div>
            <form id="eg-rates" class="crm-form crm-card-body d-flex flex-wrap align-items-end" style="gap: 12px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.targets.rates') }}')">
                @csrf
                @foreach ($rates as $code => $rate)
                    <div class="form-group mb-0" style="width: 150px"><label>1 {{ $code }} =</label><input type="number" step="0.0001" min="0" name="rate[{{ $code }}]" class="form-control" value="{{ $rate }}" placeholder="INR"></div>
                @endforeach
                <label class="d-flex align-items-center w-100 mb-0" style="gap: 8px"><input type="checkbox" name="auto" value="1" @checked($ratesAuto)> {{ __('Get the rates every night (European Central Bank)') }}</label>
                <button type="submit" class="btn btn-primary" style="height: 40px">{{ __('Save rates') }}</button>
                <button type="button" class="btn btn-secondary" style="height: 40px" onclick="crmSubmit(this.form, '{{ route('crm.targets.rates.today') }}')"><i class="fa fa-sync-alt mr-1"></i>{{ __('Get today\'s rates') }}</button>
                @if ($ratesDate)<span class="crm-muted align-self-center">{{ __('Last fetched: rates of :v1', ['v1' => \Carbon\Carbon::parse($ratesDate)->translatedFormat(company()->date_format)]) }}</span>@endif
            </form>
        </div>
    @endif
</div>
@endsection
