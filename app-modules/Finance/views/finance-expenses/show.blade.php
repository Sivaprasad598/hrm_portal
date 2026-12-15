{{-- One expense (side panel, ExpenseController::show): the details and bill, then what the viewer may do next -
     approve / reject a claim, mark it paid, edit or delete. --}}
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Expenses;
    $e = $expense;
    $claim = $e->kind === 'claim';
    [$label, $tone] = Expenses::state($e);
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat('d M Y') : '—';
    $own = $claim && $e->status === 'pending' && (int) $e->user_id === (int) user()->id;
    $canDelete = !($claim && $e->paid_at) && ($own || Expenses::canPay() || ($isFinance && !$e->paid_at));
    $back = $isFinance ? route('finance.expenses.index') : route('finance.claims.mine');
@endphp
<div class="bg-white rounded">
    <div class="p-20 border-bottom-grey d-flex align-items-start justify-content-between flex-wrap" style="gap:10px">
        <div style="min-width:0">
            <h4 class="mb-1 f-21 font-weight-normal">{{ $e->item_name }}</h4>
            <span class="iv-pill {{ $claim ? 'iv-pill--violet' : 'iv-pill--grey' }}">{{ $claim ? __('Employee claim') : __('Company expense') }}</span>
            <span class="iv-pill iv-pill--{{ $tone }} ml-1">{{ $label }}</span>
        </div>
        <div class="text-right"><div style="font-size:24px;font-weight:600;color:#101828">{{ Expenses::money($e->price) }}</div>
            @if ((float) $e->gst_amount > 0)<div class="fx-muted">{{ Expenses::money($e->taxable ?: $e->price - $e->gst_amount) }} + GST {{ Expenses::money($e->gst_amount) }}</div>@endif</div>
    </div>

    <div class="p-20">
        <dl class="fx-dl">
            <dt>{{ __('Date') }}</dt><dd>{{ $d($e->purchase_date) }}</dd>
            <dt>{{ __('Category') }}</dt><dd>{{ $e->category_name ? __t($e->category_name) : __('No category') }}@if ($e->cost_type)<span class="fx-muted"> · {{ $e->cost_type === 'shared' ? __('overhead') : __('direct cost') }}</span>@endif</dd>
            <dt>{{ __('Project') }}</dt><dd>{{ $e->project_name ?: '—' }}</dd>
            <dt>{{ $claim ? __('Paid to') : __('Vendor') }}</dt><dd>{{ $e->purchase_from ?: '—' }}</dd>
            @if ($e->bill_no)<dt>{{ __('Bill no.') }}</dt><dd>{{ $e->bill_no }}</dd>@endif
            @if ($e->vendor_gstin)<dt>{{ __('Vendor GSTIN') }}</dt><dd>{{ $e->vendor_gstin }}</dd>@endif
            <dt>{{ __('Bill') }}</dt><dd>@if ($e->bill)<a href="{{ route('finance.expenses.bill', $e->id) }}" target="_blank"><i class="fa fa-paperclip mr-1"></i>{{ $e->bill_name ?: __('Open the bill') }}</a>@else<span class="fx-muted">{{ __('None attached') }}</span>@endif</dd>
            @if ($claim)<dt>{{ __('Claimed by') }}</dt><dd>{{ $e->user_name ?: '—' }}</dd>@else<dt>{{ __('Entered by') }}</dt><dd>{{ $e->user_name ?: '—' }}</dd>@endif
            @if ($recurring)<dt>{{ __('Recurring') }}</dt><dd>{{ __('Made by “:v1”', ['v1' => $recurring]) }}</dd>@endif
            @if ($e->approved_at && $claim)
                <dt>{{ $e->status === 'rejected' ? __('Rejected') : __('Approved') }}</dt><dd>{{ $d($e->approved_at) }} by {{ $e->approver_name ?: '—' }}
                    @if ($e->decision_note)<div class="fx-muted" style="font-size:13px">“{{ $e->decision_note }}”</div>@endif</dd>
            @endif
            @if ($e->paid_at)
                <dt>{{ $claim ? __('Reimbursed') : __('Paid') }}</dt><dd>{{ $d($e->paid_at) }} · {{ __t(Expenses::MODES[$e->paid_mode] ?? $e->paid_mode) }}{{ $e->paid_ref ? ' · ' . __('ref') . ' ' . $e->paid_ref : '' }}{{ $e->paid_by_name ? ' · by ' . $e->paid_by_name : '' }}</dd>
            @endif
            @if (trim((string) $e->description) !== '')<dt>{{ __('Notes') }}</dt><dd style="white-space:pre-line">{{ $e->description }}</dd>@endif
        </dl>

        @if ($canApprove)
            <div class="fx-box">
                <h6>{{ __('Your decision') }}</h6>
                <textarea id="fx-note" class="form-control f-14 mb-2" rows="2" maxlength="500" placeholder="{{ __('Note (needed to reject)') }}"></textarea>
                <div class="fx-actions">
                    <button type="button" class="btn btn-primary" id="fx-approve"><i class="fa fa-check mr-1"></i>{{ __('Approve') }}</button>
                    <button type="button" class="btn btn-secondary" id="fx-reject"><i class="fa fa-times mr-1"></i>{{ __('Reject') }}</button>
                </div>
            </div>
        @endif

        @if ($canPay)
            <div class="fx-box">
                <h6>{{ $claim ? __('Pay it back') : __('Mark paid') }}</h6>
                <div class="row">
                    <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Paid on') }}</label>
                        <input type="date" id="fx-paid-on" class="form-control f-14" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                    <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('How') }}</label>
                        <select id="fx-mode" class="form-control f-14">@foreach (Expenses::MODES as $k => $l)<option value="{{ $k }}">{{ __t($l) }}</option>@endforeach</select></div>
                    <div class="col-md-4 mb-2"><label class="f-13 text-dark-grey mb-1">{{ __('Reference') }}</label>
                        <input type="text" id="fx-ref" class="form-control f-14" maxlength="100" placeholder="{{ __('UTR / cheque no.') }}"></div>
                </div>
                <button type="button" class="btn btn-primary" id="fx-pay"><i class="fa fa-wallet mr-1"></i>{{ $claim ? __('Mark reimbursed') : __('Mark paid') }}</button>
            </div>
        @endif
    </div>

    <div class="p-20 border-top-grey fx-actions">
        @if ($canEdit)<a href="{{ route('finance.expenses.edit', $e->id) }}" class="btn btn-secondary openRightModal"><i class="fa fa-pen mr-1"></i>{{ __('Edit') }}</a>@endif
        @if ($canDelete)<button type="button" class="btn btn-secondary" id="fx-del"><i class="fa fa-trash mr-1"></i>{{ __('Delete') }}</button>@endif
        <button type="button" class="btn btn-secondary ml-auto" id="fx-close">{{ __('Close') }}</button>
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#fx-approve').on('click', function () { fxPost(@json(route('finance.expenses.approve', $e->id)), { note: $('#fx-note').val() }, '#fx-approve'); });
        $('#fx-reject').on('click', function () {
            if (!$.trim($('#fx-note').val())) { $('#fx-note').addClass('is-invalid').focus(); return; }
            fxPost(@json(route('finance.expenses.reject', $e->id)), { note: $('#fx-note').val() }, '#fx-reject');
        });
        $('#fx-pay').on('click', function () {
            fxPost(@json(route('finance.expenses.pay', $e->id)), { paid_on: $('#fx-paid-on').val(), mode: $('#fx-mode').val(), reference: $('#fx-ref').val() }, '#fx-pay');
        });
        $('#fx-del').on('click', function () { fxDelete(@json(route('finance.expenses.destroy', $e->id)), 'Delete this {{ $claim ? 'claim' : 'expense' }}?'); });
        $('#fx-close').on('click', function () { recruitClose(@json($back)); });
    });
</script>
