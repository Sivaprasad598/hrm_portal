@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="mr-auto"><h5>{{ __('Account groups') }}</h5><p>{{ __('Parent groups of client entities (subsidiaries, divisions, offices that issue their own POs), for group-level figures.') }}</p></div>
            <a href="{{ route('crm.accounts.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('Accounts') }}</a>
            @if ($canEdit)<a href="{{ route('crm.groups.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add group') }}</a>@endif
        </div>
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Group') }}</th><th class="text-right">{{ __('Accounts') }}</th><th>{{ __('Members') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($groups as $g)
                        <tr>
                            <td class="f-w-500">{{ $g->name }}@if ($g->notes)<div class="crm-muted">{{ $g->notes }}</div>@endif</td>
                            <td class="text-right">{{ $g->accounts }}</td>
                            <td class="crm-muted">{{ \Illuminate\Support\Str::limit((string) $g->members, 160) ?: '--' }}</td>
                            <td class="text-right text-nowrap">
                                @if ($canEdit)
                                    <a href="{{ route('crm.groups.edit', $g->id) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-edit"></i></a>
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.groups.destroy', $g->id) }}', '{{ __('The group is removed; its accounts stay.') }}')"><i class="fa fa-trash-alt"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center crm-muted py-4">{{ __('No groups yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
