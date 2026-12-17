@extends('layouts.app')

{{-- Sales -> Contacts: the people at the accounts. --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\Crm\Services\Contacts;
    use AppModules\Crm\Support\Options;
    $filtering = request()->anyFilled(['account', 'owner', 'role', 'search']);
    $chip = fn ($status) => route('crm.people.index', array_filter(array_merge(request()->except(['page', 'status']), ['status' => $status])));
    $file = fn ($format) => route('crm.people.export', array_filter(request()->except(['page', 'per_page'])) + ['format' => $format]);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('crm.people.index') }}" id="crm-people-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <div class="row align-items-end">
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Account') }}</label>
                <select name="account" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((string) request('account') === (string) $a->user_id)>{{ $a->company_name ?: $a->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Role') }}</label>
                <select name="role" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (Options::pairs('contact_role') as $k => $v)<option value="{{ $k }}" @selected(request('role') === $k)>{{ __t($v) }}</option>@endforeach</select></div>
            <div class="col-md-3 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Owner') }}</label>
                <select name="owner" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('All') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="col-md-3 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control f-14" placeholder="{{ __('Name, email, phone, account') }}"></div>
        </div>
    </form>

    @if ($canAdd)<a href="{{ route('crm.people.create', array_filter(['account' => request('account')])) }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add contact') }}</a>@endif

    <div class="crm-chips">
        <a href="{{ $chip(null) }}" class="crm-chip {{ !request('status') ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $counts['all'] }}</b></a>
        @foreach (Contacts::STATUSES as $k => $label)<a href="{{ $chip($k) }}" class="crm-chip {{ request('status') === $k ? 'is-active' : '' }}">{{ __t($label) }} <b>{{ $counts[$k] }}</b></a>@endforeach
        <a href="{{ $file('xlsx') }}" class="crm-chip no-swap ml-auto" download><i class="fa fa-file-excel"></i>{{ __('Excel') }}</a>
        <a href="{{ $file('csv') }}" class="crm-chip no-swap" download>CSV</a>
    </div>

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Account') }}</th><th>{{ __('Role') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Reports to') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $c)
                    <tr>
                        <td><a href="{{ route('crm.people.edit', $c->id) }}" class="openRightModal text-dark f-w-500">{{ $c->contact_name }}</a><div class="crm-muted">{{ Contacts::number((int) $c->id) }}{{ $c->title ? ' · ' . $c->title : '' }}</div></td>
                        <td><a href="{{ route('crm.accounts.show', $c->user_id) }}" class="openRightModal text-dark">{{ $c->company_name }}</a>@if ($c->firm_name)<div class="crm-muted">{{ __('from :v1', ['v1' => $c->firm_name]) }}</div>@endif</td>
                        <td class="f-13">{{ implode(', ', array_map(fn ($r) => Options::show('contact_role', $r) ?: $r, array_filter(explode(',', (string) $c->contact_roles)))) ?: '--' }}</td>
                        <td class="f-13">{{ $c->email ?: '--' }}<div class="crm-muted">{{ $c->mobile ?: $c->phone }}{{ $c->email_opt_out ? ' · ' . __('no e-mails') : '' }}</div></td>
                        <td>{{ $c->reports_to ?: '--' }}</td>
                        <td>{{ $c->owner_name ?: '--' }}</td>
                        <td><span class="crm-badge {{ ($c->contact_status ?: 'active') === 'active' ? '' : 'is-off' }}">{{ __t(Contacts::STATUSES[$c->contact_status ?: 'active'] ?? $c->contact_status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-cards.no-record icon="users" message="{{ $filtering || request('status') ? __('No contact matches these filters.') : __('No contacts yet.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#crm-people-filter', 'active' => $filtering, 'searchLabel' => 'Search contacts'])
@endsection
