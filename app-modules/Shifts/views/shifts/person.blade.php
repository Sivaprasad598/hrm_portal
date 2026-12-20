{{-- Under the attendance calendar: the employee's shift change requests and the changes made to their shift ($userId). --}}
@php
    use App\Services\Leaves\LeaveApprovals;
    use AppModules\Shifts\Services\{ShiftMonth, ShiftRequests};
    $own = (int) $userId === (int) user()->id;
    $requests = $own || ShiftRequests::seesAll() || in_array((int) $userId, LeaveApprovals::teamUserIds((int) user()->id), true)
        ? ShiftRequests::query()->where('r.user_id', $userId)->orderByDesc('r.id')->limit(10)->get() : collect();
    $changes = ShiftMonth::changes()->where('c.user_id', $userId)->limit(10)->get();
@endphp
@if ($requests->isNotEmpty() || $changes->isNotEmpty())
    @include('crm::partials.styles')
@endif
@if ($requests->isNotEmpty())
    <h5 class="f-16 f-w-500 mt-4 mb-2">{{ __('Shift change requests') }}</h5>
    <div class="table-responsive border rounded"><table class="crm-table">
        <thead><tr><th>{{ __('Days') }}</th><th>{{ __('Shift asked for') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
        <tbody>
            @foreach ($requests as $r)
                @php [$label, $colour] = ShiftRequests::STATUSES[$r->status]; @endphp
                <tr>
                    <td><a href="{{ route('shift-requests.show', $r->id) }}" class="openRightModal text-dark f-w-500">{{ ShiftRequests::when($r) }}</a><div class="crm-muted">{{ __t(ShiftRequests::KINDS[$r->kind]) }}</div></td>
                    <td>{{ $r->shift_name ?: '--' }}</td>
                    <td class="f-13">{{ $r->reason ?: '--' }}</td>
                    <td class="text-nowrap"><b class="f-13" style="color: {{ $colour }}">{{ __t($label) }}</b>@if ($r->status === 'pending')<div class="crm-muted">{{ __('With :v1', ['v1' => __t(LeaveApprovals::label($r->step))]) }}</div>@endif</td>
                    <td class="text-right">@if ($own && $r->status === 'pending')<button type="button" class="btn btn-secondary btn-sm shift-withdraw" data-url="{{ route('my-shifts.withdraw', $r->id) }}">{{ __('Withdraw') }}</button>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table></div>
@endif
@if ($changes->isNotEmpty())
    <h5 class="f-16 f-w-500 mt-4 mb-2">{{ __('Shift changes') }}</h5>
    <div class="border rounded">@include('shifts::log', ['rows' => $changes, 'who' => false])</div>
@endif
<script>
    $('#attendance-data').off('click.shiftWithdraw').on('click.shiftWithdraw', '.shift-withdraw', function () {
        $.easyAjax({ url: this.dataset.url, type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
            success: function (r) { if (r.status === 'success') { showTable(); } } });
    });
</script>
