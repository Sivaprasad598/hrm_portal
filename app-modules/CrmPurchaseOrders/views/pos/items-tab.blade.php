{{-- The PO panel's Lines tab: each line ordered -> billed -> left, then the invoices against the PO.
     Needs $p, $poItems, $poInvoices, $canEdit, $money, $d (from pos/panel.blade.php). --}}
@php
    use AppModules\CrmPurchaseOrders\Services\PoItems;
    $billing = class_exists(\AppModules\Finance\Services\GstInvoice::class) && \AppModules\Finance\Services\GstInvoice::canUse();
    $states = ['draft' => ['Draft', '#667085'], 'unpaid' => ['Issued', '#175cd3'], 'partial' => ['Partly paid', '#b54708'], 'paid' => ['Paid', '#027a48'], 'canceled' => ['Cancelled', '#b42318']];
@endphp
<div class="table-responsive">
    <table class="crm-table">
        <thead><tr><th>{{ __('Item / service') }}</th><th class="text-right">{{ __('Ordered') }}</th><th class="text-right">{{ __('Billed') }}</th><th class="text-right">{{ __('Left to bill') }}</th><th class="text-right">{{ __('Rate') }}</th><th class="text-right">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @forelse ($poItems as $l)
                @php $share = (float) $l->qty > 0 ? min(100, round($l->billed / (float) $l->qty * 100)) : 0; @endphp
                <tr>
                    <td><b>{{ $l->name }}</b>@if ($l->sac) <span class="crm-muted">{{ $l->sac }}</span>@endif
                        @if ($l->description)<div class="crm-muted">{{ \Illuminate\Support\Str::limit($l->description, 160) }}</div>@endif</td>
                    <td class="text-right text-nowrap">{{ PoItems::qty($l->qty) }} {{ $l->unit }}</td>
                    <td class="text-right text-nowrap">{{ PoItems::qty($l->billed) }}<div class="po-bar"><span style="width: {{ $share }}%"></span></div>
                        @if ($l->in_draft > 0)<div class="crm-muted">{{ __(':v1 in drafts', ['v1' => PoItems::qty($l->in_draft)]) }}</div>@endif</td>
                    <td class="text-right text-nowrap"><b>{{ PoItems::qty($l->left) }}</b></td>
                    <td class="text-right text-nowrap">{{ \AppModules\Crm\Support\Money::num((float) $l->rate, 2, $p->currency) }}</td>
                    <td class="text-right text-nowrap">{{ $money($l->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="crm-muted">{{ __('No lines on this PO yet.') }}@if ($canEdit) <a href="{{ route('crm.pos.edit', $p->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Add them') }}</a>@endif</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="crm-section d-flex align-items-center">{{ __('Invoices against this PO') }}
    @if ($billing && !in_array($p->status, ['closed', 'cancelled'], true) && $p->verification !== 'rejected')
        <a href="{{ route('invoices.create', ['po' => $p->id]) }}" class="btn btn-outline-primary btn-sm ml-auto"><i class="fa fa-plus mr-1"></i>{{ __('New Invoice') }}</a>
    @endif
</div>
<div class="table-responsive">
    <table class="crm-table">
        <tbody>
            @forelse ($poInvoices as $i)
                <tr>
                    <td>@if ($billing)<a href="{{ route('invoices.show', $i->id) }}">{{ $i->status === 'draft' ? __('Draft invoice') : $i->invoice_number }}</a>@else{{ $i->status === 'draft' ? __('Draft invoice') : $i->invoice_number }}@endif</td>
                    <td class="text-nowrap">{{ $d($i->issue_date) }}</td>
                    <td class="text-right text-nowrap">₹{{ \AppModules\Crm\Support\Money::num((float) $i->sub_total, 2) }}</td>
                    <td><span class="op-stage" style="--c: {{ $states[$i->status][1] ?? '#667085' }}">{{ __t($states[$i->status][0] ?? $i->status) }}</span></td>
                </tr>
            @empty
                <tr><td class="crm-muted">{{ __('None yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<p class="crm-muted mt-2">{{ __('Billed counts issued invoices. Drafts, cancelled invoices and proformas are not counted, nor invoices credited in full.') }}</p>
