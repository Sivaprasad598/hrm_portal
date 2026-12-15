@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php use AppModules\CrmTenders\Services\Library; use AppModules\Crm\Support\Options; $state = request('state'); @endphp
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.tenders.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('Register') }}</a>
        @if ($canEdit)<a href="{{ route('crm.tenders.library.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add document') }}</a>@endif
        <span class="crm-muted">{{ __('Company documents every bid needs, with their expiry. Attach them to a tender from its Documents tab; expiring ones are flagged 30 days ahead.') }}</span>
    </div>
    <div class="crm-chips">
        <a href="{{ route('crm.tenders.library') }}" class="crm-chip {{ !$state ? 'is-active' : '' }}">{{ __('All') }} <b>{{ $counts['all'] }}</b></a>
        <a href="{{ route('crm.tenders.library', ['state' => 'expiring']) }}" class="crm-chip {{ $state === 'expiring' ? 'is-active' : '' }}"><span class="tn-band" style="--c: #f79009">{{ __('Expiring in 30 days') }}</span> <b>{{ $counts['expiring'] }}</b></a>
        <a href="{{ route('crm.tenders.library', ['state' => 'expired']) }}" class="crm-chip {{ $state === 'expired' ? 'is-active' : '' }}"><span class="tn-band" style="--c: #d92d20">{{ __('Expired') }}</span> <b>{{ $counts['expired'] }}</b></a>
    </div>
    <div class="crm-card rc-list-card">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Checklist item') }}</th><th>{{ __('Number') }}</th><th>{{ __('Issued') }}</th><th>{{ __('Expires') }}</th><th>{{ __('File') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($docs as $d)
                        @php $s = Library::state($d); @endphp
                        <tr class="{{ $d->is_active ? '' : 'text-lightest' }}">
                            <td class="f-w-500">{{ $d->name }}{{ $d->is_active ? '' : ' (' . __('not in use') . ')' }}@if ($d->notes)<div class="crm-muted">{{ $d->notes }}</div>@endif</td>
                            <td>{{ Options::show('tender_document', $d->category) ?: '--' }}</td>
                            <td>{{ $d->doc_number ?: '--' }}</td>
                            <td>{{ $d->issued_on ? \Carbon\Carbon::parse($d->issued_on)->translatedFormat('d M Y') : '--' }}</td>
                            <td><span class="tn-band" style="--c: {{ Library::STATES[$s][1] }}">{{ $d->expires_on ? \Carbon\Carbon::parse($d->expires_on)->translatedFormat('d M Y') : __('No expiry') }}</span></td>
                            <td>@if ($d->file_path)<a href="{{ route('crm.tenders.library.download', $d->id) }}" download><i class="fa fa-download mr-1"></i>{{ \Illuminate\Support\Str::limit($d->file_name, 28) }}</a>@endif</td>
                            <td class="text-right text-nowrap">
                                @if ($canEdit)<a href="{{ route('crm.tenders.library.edit', $d->id) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-edit"></i></a>@endif
                                @if ($d->is_active && \AppModules\CrmTenders\Services\TenderAccess::isManager())
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.tenders.library.destroy', $d->id) }}', '{{ __('Take this document out of use (tenders that have it keep it).') }}')"><i class="fa fa-archive"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center crm-muted py-4">{{ __('No documents yet. Add GST, PAN, MSME, ISO and turnover certificates once; every bid can then use them.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
