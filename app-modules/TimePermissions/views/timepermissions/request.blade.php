{{-- One permission request for HR (side panel): what is asked, how many they had, and the decision. --}}
@include('crm::partials.styles')
@php
    use AppModules\TimePermissions\Services\TimePermissions;
    use Carbon\Carbon;
    $fmt = company()->date_format;
    [$label, $colour] = TimePermissions::STATUSES[$p->status];
    $month = fn ($u) => [$u['label'], TimePermissions::used($u)[0], TimePermissions::used($u)[1] . ': ' . __(':v1 taken', ['v1' => $u['taken']]) . ($u['minutes'] ? ' (' . TimePermissions::length($u['minutes']) . ')' : '') . ($u['pending'] ? ' · ' . __(':v1 pending', ['v1' => $u['pending']]) : '')];
    $stats = array_merge($usage['month'] !== $now['month'] ? [$month($usage)] : [], [$month($now)], [[__('Overall taken'), $usage['total'], TimePermissions::length($usage['total_minutes'])]]);
@endphp
<div class="crm-panel">
    <div class="crm-panel-head">
        <h4>{{ $p->name }}</h4><span class="crm-muted">{{ $p->code }}</span>
        <span class="crm-badge" style="color: {{ $colour }}">{{ __t($label) }}</span>
    </div>
    <div class="crm-note mb-3">
        <div class="f-15 text-dark"><b>{{ Carbon::parse($p->date)->translatedFormat('l, ' . $fmt) }}</b></div>
        <div class="f-15 text-dark mt-1">{{ TimePermissions::hours($p) }}</div>
        <div class="mt-2"><span class="crm-muted">{{ __('Reason') }}:</span> {{ $p->reason }}</div>
        @if ($p->decided_name)<div class="mt-2"><span class="crm-muted">{{ __t($label) }}:</span> {{ $p->decided_name }}, {{ Carbon::parse($p->decided_at)->timezone(company()->timezone)->translatedFormat($fmt . ' ' . company()->time_format) }}@if ($p->note)<div class="crm-muted">{{ $p->note }}</div>@endif</div>@endif
    </div>

    @include('timepermissions::stats', ['stats' => $stats])

    @if ($act)
        <form id="permission-decide" class="crm-form mb-3">
            @csrf
            <input type="hidden" name="decision" value="approve">
            <div class="form-group"><label for="pd-note">{{ __('Note (needed to reject)') }}</label>
                <textarea id="pd-note" name="note" class="form-control f-14" rows="2" maxlength="500"></textarea></div>
            <div class="crm-actions">
                <button type="button" class="btn btn-primary" id="pd-approve" data-v="approve"><i class="fa fa-check mr-1"></i>{{ __('Approve') }}</button>
                <button type="button" class="btn btn-secondary" id="pd-reject" data-v="reject"><i class="fa fa-times mr-1"></i>{{ __('Reject') }}</button>
            </div>
        </form>
        <script>
            $('#permission-decide button').on('click', function () {
                $('#permission-decide [name=decision]').val(this.dataset.v);
                crmSubmit('#permission-decide', @json(route('time-permissions.decide', $p->id)), { button: '#' + this.id });
            });
        </script>
    @elseif ($p->status === 'pending')
        <div class="crm-warn mb-3">{{ __('Your own request is decided by somebody else.') }}</div>
    @endif

    <h5 class="f-15 f-w-500 mb-2">{{ __('Earlier permissions') }}</h5>
    @if ($past->isEmpty())
        <div class="crm-muted">{{ __('None before this one.') }}</div>
    @else
        <div class="table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Time') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @foreach ($past as $o)
                    <tr><td class="text-nowrap">{{ Carbon::parse($o->date)->translatedFormat($fmt) }}</td><td class="text-nowrap">{{ TimePermissions::hours($o) }}</td><td class="f-13">{{ \Illuminate\Support\Str::limit($o->reason, 60) }}</td>
                        <td><b class="f-13" style="color: {{ TimePermissions::STATUSES[$o->status][1] }}">{{ __t(TimePermissions::STATUSES[$o->status][0]) }}</b></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</div>
