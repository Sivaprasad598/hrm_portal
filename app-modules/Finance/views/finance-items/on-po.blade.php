{{-- On an invoice's page: the PO it bills and, for each PO line on it, ordered / on this invoice / billed in all / left.
     $onPo from InvoicePo::forInvoice (null = not against a PO). --}}
@if (!empty($onPo))
    @php
        $q = fn ($v) => \AppModules\CrmPurchaseOrders\Services\PoItems::qty($v);
        $inr = fn ($v) => '₹' . \AppModules\Finance\Services\GstInvoice::money($v);
        $seePo = Route::has('crm.pos.show') && \AppModules\CrmPurchaseOrders\Services\PoAccess::canSee() && ($full = \AppModules\CrmPurchaseOrders\Services\PurchaseOrders::find((int) $onPo['po']->id))
            && \AppModules\CrmPurchaseOrders\Services\PoAccess::canView($full);
    @endphp
    <div class="iv-onpo">
        <div class="iv-onpo-head"><i class="fa fa-link mr-1"></i>{{ __('Against PO') }}
            @if ($seePo)<a href="{{ route('crm.pos.show', $onPo['po']->id) }}?tab=lines" class="openRightModal"><b>{{ $onPo['po']->client_po_number }}</b> · {{ $onPo['po']->number }}</a>
            @else<b>{{ $onPo['po']->client_po_number }}</b> · {{ $onPo['po']->number }}@endif
            <span>{{ __('PO value :v1 · billed :v2 · left :v3', ['v1' => $inr($onPo['value']), 'v2' => $inr($onPo['billed']), 'v3' => $inr(max(0, $onPo['value'] - $onPo['billed']))]) }}</span></div>
        @if ($onPo['lines']->count())
            <div class="table-responsive"><table>
                <thead><tr><th>{{ __('PO line') }}</th><th>{{ __('Ordered') }}</th><th>{{ __('This invoice') }}</th><th>{{ __('Billed in all') }}</th><th>{{ __('Left to bill') }}</th></tr></thead>
                <tbody>@foreach ($onPo['lines'] as $l)<tr><td>{{ $l->name }}</td><td>{{ $q($l->qty) }} {{ $l->unit }}</td><td>{{ $q($l->here) }}</td><td>{{ $q($l->billed) }}</td><td><b>{{ $q($l->left) }}</b></td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </div>
    <style>
        .iv-onpo { max-width: 900px; margin: 0 auto 16px; background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(16, 24, 40, .1); padding: 12px 16px; font-size: 13.5px; color: #344054; }
        .iv-onpo-head span { color: #667085; margin-left: 8px; }
        .iv-onpo table { width: 100%; margin-top: 8px; font-size: 13px; }
        .iv-onpo th { font-size: 11.5px; font-weight: 600; color: #667085; padding: 5px 6px; border-bottom: 1px solid #eaecf0; white-space: nowrap; }
        .iv-onpo td { padding: 6px; border-bottom: 1px solid #f2f4f7; }
        .iv-onpo th:not(:first-child), .iv-onpo td:not(:first-child) { text-align: right; white-space: nowrap; }
    </style>
@endif
