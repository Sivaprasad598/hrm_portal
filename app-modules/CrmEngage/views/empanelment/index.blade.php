@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php
    use AppModules\CrmEngage\Services\Empanelments as E;
    $fmt = company()->date_format;
    $today = now()->toDateString();
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '--';
    $q = fn (array $extra) => route('crm.empanelment.index', array_filter(array_merge(request()->except(['page', 'status', 'expiring', 'renewal', 'due']), $extra), fn ($v) => $v !== null && $v !== ''));
    $status = request('status', 'open');
    $filtering = request()->anyFilled(['owner', 'category', 'search']);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.empanelment.index') }}" id="eg-emp-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @foreach (['status', 'expiring', 'renewal', 'due'] as $keep)
            @if (request($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
        @endforeach
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('BD owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3 col-6 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Vendor category') }}</label>
                <select name="category" class="form-control select-picker">
                    <option value="">{{ __('All') }}</option>
                    @foreach (E::CATEGORIES as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 col-12 mb-2">
                <label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Account, Client Code, vendor ID, reference no.') }}">
            </div>
        </div>
    </form>

    @if ($canAdd)<a href="{{ route('crm.empanelment.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add registration') }}</a>@endif

    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open']) }}" class="crm-chip {{ $status === 'open' && !request('expiring') && !request('renewal') && !request('due') ? 'is-active' : '' }}">{{ __('In progress') }} <b>{{ collect($counts)->only(E::OPEN)->sum() }}</b></a>
        @foreach (E::STATUSES as $key => [$label, $colour])
            <a href="{{ $q(['status' => $key]) }}" class="crm-chip {{ $status === $key ? 'is-active' : '' }}"><span class="ld-dot" style="background: {{ $colour }}"></span>{{ __t($label) }} <b>{{ $counts[$key] ?? 0 }}</b></a>
        @endforeach
        <a href="{{ $q(['status' => 'all']) }}" class="crm-chip {{ $status === 'all' ? 'is-active' : '' }}">{{ __('All') }} <b>{{ array_sum($counts) }}</b></a>
        <span class="ml-auto"></span>
        @include('crm::partials.export-links', ['class' => 'crm-chip'])
    </div>
    <div class="crm-chips">
        <a href="{{ $q(['status' => 'open', 'due' => 'overdue']) }}" class="crm-chip {{ request('due') ? 'is-active' : '' }}"><i class="fa fa-exclamation-triangle text-danger"></i>{{ __('Follow-up overdue') }} <b>{{ $overdue }}</b></a>
        @foreach ([30, 60, 90] as $n)
            <a href="{{ $q(['status' => 'all', 'expiring' => $n]) }}" class="crm-chip {{ (int) request('expiring') === $n ? 'is-active' : '' }}">{{ __('Certificates expiring in :v1 days', ['v1' => $n]) }} <b>{{ $expiring[$n] }}</b></a>
        @endforeach
        <a href="{{ $q(['status' => 'all', 'renewal' => 'due']) }}" class="crm-chip {{ request('renewal') ? 'is-active' : '' }}"><i class="fa fa-redo"></i>{{ __('Renewals due') }} <b>{{ $renewalsDue }}</b></a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Account') }}</th><th>{{ __('Registration') }}</th><th>{{ __('Status') }}</th><th>{{ __('Vendor ID') }}</th><th>{{ __('Compliance') }}</th><th>{{ __('Certificate expiry') }}</th><th>{{ __('Renewal') }}</th><th>{{ __('BD owner') }}</th><th>{{ __('Next follow-up') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $e)
                        @php $late = $e->next_action_date && $e->next_action_date < $today && in_array($e->status, E::OPEN, true); $soon = $e->certificate_expiry && $e->certificate_expiry <= now()->addDays($reminderDays)->toDateString(); @endphp
                        <tr>
                            <td><a href="{{ route('crm.empanelment.show', $e->id) }}" class="openRightModal text-dark f-w-500">{{ $e->company_name }}</a>
                                @if ($e->client_code)<div class="crm-muted">{{ $e->client_code }}</div>@endif</td>
                            <td>{{ __t(E::TYPES[$e->registration_type] ?? $e->registration_type) }}<div class="crm-muted">{{ str_replace(',', ', ', (string) $e->vendor_categories) }}</div></td>
                            <td><span class="ld-status" style="--c: {{ E::STATUSES[$e->status][1] }}">{{ __t(E::STATUSES[$e->status][0]) }}</span></td>
                            <td>{!! $e->vendor_code ? '<span class="crm-code">' . e($e->vendor_code) . '</span>' : '<span class="crm-muted">--</span>' !!}</td>
                            <td>{{ __t(E::COMPLIANCE[$e->compliance_status] ?? $e->compliance_status) }}</td>
                            <td class="{{ $soon ? 'text-danger f-w-500' : '' }}">{{ $d($e->certificate_expiry) }}</td>
                            <td>{{ __t(E::RENEWAL[$e->renewal_status] ?? $e->renewal_status) }}<div class="crm-muted">{{ $e->renewal_due ? __('due') . ' ' . $d($e->renewal_due) : '' }}</div></td>
                            <td>{{ $e->owner_name ?: '--' }}</td>
                            <td class="{{ $late ? 'text-danger' : '' }}">{{ $e->next_action ?: '--' }}<div class="crm-muted {{ $late ? 'text-danger' : '' }}">{{ $e->next_action_date ? $d($e->next_action_date) : '' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-cards.no-record icon="id-card" message="{{ $filtering || request()->anyFilled(['expiring', 'renewal', 'due']) ? __('No registration matches these filters.') : __('No vendor registrations yet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#eg-emp-filter', 'active' => $filtering, 'searchLabel' => 'Search registrations'])
@endsection
