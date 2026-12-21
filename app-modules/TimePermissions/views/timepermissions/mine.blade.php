@extends('layouts.app')

{{-- My Space -> My Permissions (MyPermissionsController). --}}
@section('content')
@include('crm::partials.styles')
@php
    use AppModules\TimePermissions\Services\TimePermissions;
    $filtering = request()->anyFilled(['status', 'from', 'to']);
@endphp
<div class="content-wrapper" data-swap-links>
    <form method="GET" action="{{ route('my-permissions.index') }}" id="my-permission-filter" class="bg-white rounded b-shadow-4 p-3 mb-3">
        <div class="row align-items-end">
            <div class="col-md-4 col-12 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-control select-picker"><option value="">{{ __('All') }}</option>
                    @foreach (TimePermissions::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(request('status') === $key)>{{ __t($label) }}</option>@endforeach</select></div>
            <div class="col-md-4 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
            <div class="col-md-4 col-6 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-control f-14" onchange="PageSwap.submit(this.form)"></div>
        </div>
    </form>

    @if (user()->employeeDetail)
        <a href="{{ route('my-permissions.create') }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Apply for permission') }}</a>
    @endif

    @include('timepermissions::stats', ['stats' => [
        [$usage['label'], TimePermissions::used($usage)[0], __(':v1 left', ['v1' => TimePermissions::length($usage['left_minutes'])]) . ' · ' . TimePermissions::used($usage)[1] . ($usage['pending'] ? ' · ' . __(':v1 waiting for HR', ['v1' => $usage['pending']]) : '')],
        [__('Overall taken'), $usage['total'], TimePermissions::length($usage['total_minutes'])],
        [__('Limit'), __(':v1 a month', ['v1' => TimePermissions::length((int) $limits->max_minutes)]), __('In one permission, or up to :v1.', ['v1' => $limits->max_per_month]) . ' ' . __('No salary or leave is deducted.')],
    ]])

    <div class="crm-card rc-list-card">
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Time') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php [$label, $colour] = TimePermissions::STATUSES[$r->status]; @endphp
                    <tr>
                        <td class="text-nowrap f-w-500 text-dark">{{ \Carbon\Carbon::parse($r->date)->translatedFormat(company()->date_format) }}<div class="crm-muted">{{ \Carbon\Carbon::parse($r->date)->translatedFormat('l') }}</div></td>
                        <td class="text-nowrap">{{ TimePermissions::hours($r) }}</td>
                        <td class="f-13" style="min-width: 160px">{{ $r->reason }}</td>
                        <td><b class="f-13" style="color: {{ $colour }}">{{ __t($label) }}</b>
                            <div class="crm-muted">@if ($r->status === 'pending'){{ __('Waiting for HR') }}@else{{ $r->decided_name }}@endif</div>
                            @if ($r->note)<div class="crm-muted">{{ $r->note }}</div>@endif</td>
                        <td class="text-right">@if ($r->status === 'pending')<button type="button" class="btn btn-secondary btn-sm" data-withdraw="{{ route('my-permissions.withdraw', $r->id) }}">{{ __('Withdraw') }}</button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-cards.no-record icon="clock" message="{{ $filtering ? __('Nothing matches these filters.') : __('No permissions yet.') }}" /></td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('recruitment.partials.list-footer', ['paginator' => $rows])
    </div>
</div>
@include('recruitment.partials.standard-bar', ['form' => '#my-permission-filter', 'active' => $filtering])
<script>
    $(function () {
        $('.rc-list-card').on('click', '[data-withdraw]', function () {
            var url = $(this).data('withdraw');
            Swal.fire({ title: @json(__('Withdraw this request?')), icon: 'warning', showCancelButton: true, confirmButtonText: @json(__('Withdraw')), cancelButtonText: @json(__('Cancel')),
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false }).then(function (answer) {
                if (answer.isConfirmed) {
                    $.easyAjax({ url: url, type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
                }
            });
        });
    });
</script>
@endsection
