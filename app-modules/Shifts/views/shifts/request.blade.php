{{-- One shift change request (side panel): what is asked, how far it got, and the decision. --}}
@include('crm::partials.styles')
@php
    use App\Services\Attendance\ShiftView;
    use App\Services\Leaves\LeaveApprovals;
    use AppModules\Shifts\Services\ShiftRequests;
    use Carbon\Carbon;
    $fmt = company()->date_format;
    $tz = company()->timezone;
    [$label, $colour] = ShiftRequests::STATUSES[$r->status];
    $days = ShiftRequests::days($r);
    $did = ['submitted' => 'Asked', 'approved' => 'Approved', 'override' => 'Approved ahead of the step', 'rejected' => 'Rejected', 'escalated' => 'Moved on', 'withdrawn' => 'Withdrawn'];
@endphp
<div class="crm-panel">
    <div class="crm-panel-head">
        <h4>{{ $r->name }}</h4><span class="crm-muted">{{ $r->code }}</span>
        <span class="crm-badge" style="color: {{ $colour }}">{{ __t($label) }}{{ $r->status === 'pending' ? ' · ' . __('With :v1', ['v1' => __t(LeaveApprovals::label($r->step))]) : '' }}</span>
    </div>
    <div class="crm-note mb-3">
        <div class="f-15 text-dark">{{ $r->current_name ?: '--' }} → <b>{{ $r->shift_name ?: '--' }}</b> @if ($r->office_start_time)<span class="crm-muted">({{ ShiftView::hours($r) }})</span>@endif</div>
        <div class="mt-1">
            @if ($r->kind === 'permanent'){{ __('From :v1 on, until changed again.', ['v1' => Carbon::parse($r->date_from)->translatedFormat($fmt)]) }}
            @elseif ($r->kind === 'days'){{ implode(', ', array_map(fn ($d) => Carbon::parse($d)->translatedFormat('D d M'), $days)) }} ({{ __(':v1 day(s)', ['v1' => count($days)]) }})
            @else{{ Carbon::parse($r->date_from)->translatedFormat($fmt) }} – {{ Carbon::parse($r->date_to)->translatedFormat($fmt) }} ({{ __(':v1 day(s)', ['v1' => count($days)]) }})@endif
        </div>
        @if ($r->reason)<div class="mt-2"><span class="crm-muted">{{ __('Reason') }}:</span> {{ $r->reason }}</div>@endif
    </div>

    @if (!empty($result['skipped']))
        <div class="crm-warn mb-3">{{ __('Not changed:') }}
            @foreach ($result['skipped'] as $d => $why)<div>{{ Carbon::parse($d)->translatedFormat($fmt) }}: {{ __($why) }}</div>@endforeach
        </div>
    @endif

    @if ($act)
        <form id="shift-decide" class="crm-form mb-3">
            @csrf
            <input type="hidden" name="decision" value="approve">
            @if ($act === 'override')<div class="crm-warn mb-2">{{ __('It is still with the :v1. You can approve ahead of them, with a note.', ['v1' => __t(LeaveApprovals::label($r->step))]) }}</div>@endif
            <div class="form-group"><label for="sd-note">{{ $act === 'override' ? __('Note') : __('Note (needed to reject)') }}</label>
                <textarea id="sd-note" name="note" class="form-control f-14" rows="2" maxlength="500"></textarea></div>
            <div class="crm-actions">
                <button type="button" class="btn btn-primary" id="sd-approve" data-v="approve"><i class="fa fa-check mr-1"></i>{{ __('Approve') }}</button>
                <button type="button" class="btn btn-secondary" id="sd-reject" data-v="reject"><i class="fa fa-times mr-1"></i>{{ __('Reject') }}</button>
            </div>
        </form>
        <script>
            $('#shift-decide button').on('click', function () {
                $('#shift-decide [name=decision]').val(this.dataset.v);
                crmSubmit('#shift-decide', @json(route('shift-requests.decide', $r->id)), { button: '#' + this.id });
            });
        </script>
    @endif

    <h5 class="f-15 f-w-500 mb-2">{{ __('History') }}</h5>
    <ul class="crm-timeline">
        @foreach ($trail as $t)
            <li><span class="crm-dot"></span>
                <div class="crm-when">{{ Carbon::parse($t->created_at)->timezone($tz)->translatedFormat($fmt . ' ' . company()->time_format) }}</div>
                <div class="crm-what"><b>{{ __t($did[$t->action] ?? $t->action) }}</b> · {{ $t->user_name ?: __('System') }}@if (in_array($t->action, ['approved', 'rejected', 'override'], true) && $t->step) ({{ __t(LeaveApprovals::label($t->step)) }})@endif @if ($t->note)<div class="crm-muted">{{ $t->note }}</div>@endif</div>
            </li>
        @endforeach
    </ul>
</div>
