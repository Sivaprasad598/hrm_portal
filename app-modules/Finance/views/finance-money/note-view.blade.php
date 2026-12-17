@extends('layouts.app')

{{-- One credit / debit note (NoteController::show): the note as it prints, the invoice it is against, PDF, cancel. --}}
@section('content')
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $credit = $note->type === 'credit';
@endphp
<div class="content-wrapper" data-swap-links>
    <div class="fm-head">
        <div>
            <a href="{{ route('finance.notes.index') }}" class="f-13 text-dark-grey"><i class="fa fa-arrow-left mr-1"></i>{{ __('Credit / Debit Notes') }}</a>
            <h3>{{ $note->number }}
                <span class="iv-pill {{ $credit ? 'iv-pill--violet' : 'iv-pill--amber' }}">{{ $credit ? __('Credit note') : __('Debit note') }}</span>
                @if ($note->status !== 'issued')<span class="iv-pill iv-pill--red">{{ __('Cancelled') }}</span>@endif</h3>
            <p>{{ $d['bill_to']['name'] ?? '—' }} · <b>{{ Receivables::money($note->total, $note) }}</b> · against
                @if ($invoice)<a href="{{ route('invoices.show', $invoice->id) }}">{{ $invoice->invoice_number }}</a>@endif
                · {{ __t(Receivables::REASONS[$note->type][$note->reason] ?? $note->reason) }}</p>
            @if ($note->status !== 'issued' && $note->cancel_reason)<p class="text-danger mb-0"><i class="fa fa-ban mr-1"></i>{{ __('Cancelled: :v1', ['v1' => $note->cancel_reason]) }}</p>@endif
        </div>
        <div class="fx-actions">
            @if ($canUndo)<button type="button" class="btn btn-secondary" id="fm-note-cancel"><i class="fa fa-ban mr-1"></i>{{ __('Cancel') }}</button>@endif
            <a href="{{ route('finance.notes.download', $note->id) }}" class="btn btn-primary"><i class="fa fa-file-pdf mr-1"></i>{{ __('Download PDF') }}</a>
        </div>
    </div>
    <div class="fm-paper"><iframe src="{{ route('finance.notes.sheet', $note->id) }}" title="{{ __('Note') }}"></iframe></div>
</div>
<style>
    .fm-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 14px; margin-bottom: 16px; }
    .fm-head h3 { font-size: 22px; margin: 6px 0 4px; color: #101828; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .fm-head p { margin: 0; color: #475467; font-size: 13.5px; }
    .fm-head .btn { height: 38px; display: inline-flex; align-items: center; }
    .fm-paper { max-width: 900px; margin: 0 auto; background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(16, 24, 40, .1); overflow: hidden; }
    .fm-paper iframe { width: 100%; height: calc(100vh - 210px); min-height: 640px; border: 0; display: block; }
</style>
<script>
    $(function () {
        $('#fm-note-cancel').on('click', function () {
            Swal.fire({
                title: {!! json_encode(__('Cancel :v1?', ['v1' => $note->number])) !!}, input: 'textarea', inputLabel: {!! json_encode(__('Why')) !!}, text: {!! json_encode(__('The invoice goes back to what it was before this note; the number stays used.')) !!},
                showCancelButton: true, confirmButtonText: {!! json_encode(__('Cancel note')) !!}, cancelButtonText: {!! json_encode(__('Keep it')) !!}, reverseButtons: true,
                customClass: {confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary'}, buttonsStyling: false,
                inputValidator: function (v) { if (!$.trim(v)) { return 'Say why it is cancelled.'; } }
            }).then(function (res) { if (res.isConfirmed) { fxPost(@json(route('finance.notes.cancel', $note->id)), { reason: res.value }); } });
        });
    });
</script>
@endsection
