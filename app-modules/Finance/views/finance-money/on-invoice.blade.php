{{-- On an issued invoice's page (included by invoices/view.blade.php): what is owed after notes, payments and refunds,
     the buttons to record them (side panels), and everything recorded against it. --}}
@include('finance-expenses.styles')
@php
    use AppModules\Finance\Services\Receivables;
    $money = fn ($v) => Receivables::money($v, $invoice);
    $b = Receivables::balance($invoice);
    $open = in_array($invoice->status, ['unpaid', 'partial', 'paid'], true);
    $rows = collect()
        ->merge(\Illuminate\Support\Facades\DB::table('payments')->where('invoice_id', $invoice->id)->whereNotNull('receipt_number')->get()
            ->map(fn ($p) => ['date' => $p->paid_on, 'what' => 'Payment', 'no' => $p->receipt_number, 'tone' => 'green', 'amount' => -((float) $p->amount + (float) $p->tds_amount + (float) $p->bank_charges),
                'more' => (Receivables::MODES[$p->mode] ?? $p->mode) . ((float) $p->tds_amount > 0 ? ' · incl. TDS ' . $money($p->tds_amount) : '')
                    . ((float) $p->bank_charges > 0 ? ' · incl. bank charges ' . $money($p->bank_charges) : '') . ($p->inr_received ? ' · ' . Receivables::money($p->inr_received) . ' at ' . round((float) $p->exchange_rate, 4) : ''), 'off' => $p->status !== 'complete',
                'open' => route('finance.payments.show', $p->id), 'panel' => true, 'pdf' => route('finance.payments.receipt', $p->id)]))
        ->merge(\Illuminate\Support\Facades\DB::table('finance_notes')->where('invoice_id', $invoice->id)->get()
            ->map(fn ($n) => ['date' => $n->issue_date, 'what' => $n->type === 'credit' ? 'Credit note' : 'Debit note', 'no' => $n->number, 'tone' => $n->type === 'credit' ? 'violet' : 'amber',
                'amount' => $n->type === 'credit' ? -(float) $n->total : (float) $n->total, 'more' => Receivables::REASONS[$n->type][$n->reason] ?? $n->reason, 'off' => $n->status !== 'issued',
                'open' => route('finance.notes.show', $n->id), 'panel' => false, 'pdf' => route('finance.notes.download', $n->id)]))
        ->merge(\Illuminate\Support\Facades\DB::table('finance_refunds')->where('invoice_id', $invoice->id)->get()
            ->map(fn ($r) => ['date' => $r->refund_date, 'what' => 'Refund', 'no' => $r->number, 'tone' => 'blue', 'amount' => (float) $r->amount,
                'more' => Receivables::MODES[$r->mode] ?? $r->mode, 'off' => $r->status !== 'issued',
                'open' => route('finance.refunds.show', $r->id), 'panel' => true, 'pdf' => route('finance.refunds.download', $r->id)]))
        ->sortBy('date')->values();
@endphp
@if ($open)
<div class="fx-card fm-oninv">
    <div class="fm-bal">
        <div><span>{{ __('Invoice') }}</span><b>{{ $money($b['total']) }}</b></div>
        @if ($b['debits'] > 0)<div><span>{{ __('+ Debit notes') }}</span><b>{{ $money($b['debits']) }}</b></div>@endif
        @if ($b['credits'] > 0)<div><span>{{ __('− Credit notes') }}</span><b>{{ $money($b['credits']) }}</b></div>@endif
        <div><span>{{ __('− Received') }}</span><b>{{ $money($b['received']) }}</b></div>
        @if ($b['tds'] > 0)<div><span>{{ __('− TDS') }}</span><b>{{ $money($b['tds']) }}</b></div>@endif
        @if ($b['charges'] > 0)<div><span>{{ __('− Bank charges') }}</span><b>{{ $money($b['charges']) }}</b></div>@endif
        @if ($b['refunds'] > 0)<div><span>{{ __('+ Refunded') }}</span><b>{{ $money($b['refunds']) }}</b></div>@endif
        <div class="fm-due {{ $b['due'] > 0.004 ? 'is-owed' : ($b['due'] < -0.004 ? 'is-back' : 'is-done') }}">
            <span>{{ $b['due'] < -0.004 ? __('Owed back to client') : __('Owed now') }}</span><b>{{ $money(abs($b['due'])) }}</b></div>
    </div>
    <div class="fx-actions mt-3">
        @if ($b['due'] > 0.004)<a href="{{ route('finance.payments.create', ['invoice' => $invoice->id]) }}" class="btn btn-primary openRightModal" data-no-bar><i class="fa fa-wallet mr-1"></i>{{ __('Record payment') }}</a>@endif
        <a href="{{ route('finance.notes.create', ['type' => 'credit', 'invoice' => $invoice->id]) }}" class="btn btn-secondary openRightModal" data-no-bar><i class="fa fa-minus-circle mr-1"></i>{{ __('Credit note') }}</a>
        <a href="{{ route('finance.notes.create', ['type' => 'debit', 'invoice' => $invoice->id]) }}" class="btn btn-secondary openRightModal" data-no-bar><i class="fa fa-plus-circle mr-1"></i>{{ __('Debit note') }}</a>
        @if ($b['due'] < -0.004)<a href="{{ route('finance.refunds.create', ['invoice' => $invoice->id]) }}" class="btn btn-secondary openRightModal" data-no-bar><i class="fa fa-undo mr-1"></i>{{ __('Refund') }}</a>@endif
        @if (\AppModules\Finance\Services\RecurringInvoices::ready())
            <a href="{{ route('finance.recurring.create', ['invoice' => $invoice->id]) }}" class="btn btn-secondary openRightModal" data-no-bar><i class="fa fa-redo mr-1"></i>{{ __('Repeat') }}</a>
            @if ((json_decode((string) $invoice->details, true)['title'] ?? 'Tax Invoice') === 'Tax Invoice')
                <a href="{{ route('finance.irn.edit', $invoice->id) }}" class="btn btn-secondary openRightModal" data-no-bar><i class="fa fa-qrcode mr-1"></i>{{ !empty($invoice->irn) ? __('E-invoice ✓') : __('E-invoice (IRN)') }}</a>
            @endif
        @endif
    </div>
    @if (!empty($invoice->finance_recurring_id) && ($rec = \Illuminate\Support\Facades\DB::table('finance_recurring_invoices')->find($invoice->finance_recurring_id)))
        <div class="fx-muted f-13 mt-2"><i class="fa fa-redo mr-1"></i>{{ __('Made by the recurring invoice') }} <a href="{{ route('finance.recurring.edit', $rec->id) }}" class="openRightModal">{{ $rec->name }}</a>.</div>
    @endif
    @if ($rows->count())
        <div class="table-responsive mt-3">
            <table class="table iv-table mb-0">
                <tbody>
                    @foreach ($rows as $r)
                        <tr class="{{ $r['off'] ? 'is-off' : '' }}">
                            <td class="text-nowrap">{{ \Carbon\Carbon::parse($r['date'])->translatedFormat('d M Y') }}</td>
                            <td><span class="iv-pill iv-pill--{{ $r['tone'] }}">{{ $r['what'] }}</span></td>
                            <td><a href="{{ $r['open'] }}" class="iv-no {{ $r['panel'] ? 'openRightModal' : '' }}">{{ $r['no'] }}</a><small>{{ $r['more'] }}{{ $r['off'] ? ' · ' . __('cancelled') : '' }}</small></td>
                            <td class="text-right text-nowrap"><b>{{ $r['amount'] < 0 ? '−' : '+' }} {{ $money(abs($r['amount'])) }}</b></td>
                            <td class="text-right"><a href="{{ $r['pdf'] }}" class="iv-icon" title="PDF"><i class="fa fa-file-pdf"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<style>
    .fm-oninv { max-width: 900px; margin: 0 auto 16px; }
    .fm-bal { display: flex; flex-wrap: wrap; gap: 10px 26px; align-items: flex-end; }
    .fm-bal span { display: block; font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #667085; }
    .fm-bal b { font-size: 16px; color: #101828; }
    .fm-due { margin-left: auto; text-align: right; } .fm-due b { font-size: 22px; }
    .fm-due.is-owed b { color: #b54708; } .fm-due.is-back b { color: #5925dc; } .fm-due.is-done b { color: #067647; }
    .fm-oninv .iv-no { white-space: nowrap; }
    @media (max-width: 767px) {
        .fm-due { margin-left: 0; text-align: left; }
        .fm-oninv .iv-table td { padding: 9px 8px !important; }
        .fm-oninv .iv-table td:first-child, .fm-oninv .iv-table td small { display: none; }
    }
</style>
@endif
