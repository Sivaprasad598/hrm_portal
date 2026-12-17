{{-- Contract value, what is invoiced and received, payment milestones, and budget against actual cost. --}}
@php
    use AppModules\CrmDelivery\Services\Delivery;
    use AppModules\Crm\Support\Options;
    $rs = fn ($v) => '₹' . \AppModules\Crm\Support\Money::num((float) $v, 0);
    $rate = Delivery::rate($p);
    $approved = round($contract - (float) $p->awarded_amount, 2);
@endphp
<div class="op-kpis">
    <div class="op-kpi"><b>{{ $money($contract) }}</b><span>{{ __('Awarded :v1, change orders :v2', ['v1' => \AppModules\Crm\Support\Money::num((float) $p->awarded_amount, 0, $cur), 'v2' => ($approved > 0 ? '+' : '') . \AppModules\Crm\Support\Money::num($approved, 0, $cur)]) }}</span></div>
    <div class="op-kpi"><b>{{ $rs($sums['invoiced']) }}</b><span>{{ __('Invoiced (with tax)') }}</span></div>
    <div class="op-kpi"><b>{{ $rs($sums['received']) }}</b><span>{{ __('Received') }}</span></div>
    <div class="op-kpi"><b class="{{ $sums['overdue'] > 0 ? 'text-danger' : '' }}">{{ $rs($sums['outstanding']) }}</b><span>{{ $sums['overdue'] > 0 ? __('Outstanding, :v1 overdue', ['v1' => $rs($sums['overdue'])]) : __('Outstanding') }}</span></div>
</div>
@if ($cost)
    @php $budget = (float) $p->budget_cost; $pct = $budget > 0 ? round($cost['total'] / $budget * 100) : null; $value = $contract * $rate; @endphp
    <div class="crm-section">{{ __('Cost') }}</div>
    <div class="crm-card p-3 mb-4">
        <div class="d-flex flex-wrap justify-content-between mb-1 f-13" style="gap: 8px"><span>{{ __('Actual :v1', ['v1' => $rs($cost['total'])]) }} {{ $budget > 0 ? __('of a budget of :v1', ['v1' => $rs($budget)]) : '· ' . __('no budget set') }}</span>
            <b class="{{ $pct > 100 ? 'text-danger' : '' }}">{{ $pct !== null ? $pct . '%' : '' }}</b></div>
        <div class="dl-bar" style="--c: {{ $pct > 100 ? '#d92d20' : ($pct > 85 ? '#f79009' : '#12b76a') }}"><span style="width: {{ min(100, $pct ?? 0) }}%"></span></div>
        <div class="crm-muted mt-2">{{ __('Staff :v1 (:v2 hours) · expenses :v3 · outsourced :v4', ['v1' => $rs($cost['staff']), 'v2' => number_format($cost['hours'], 0), 'v3' => $rs($cost['direct']), 'v4' => $rs($cost['outsource'])]) }}
            @if ($value > 0) · {{ __('margin so far :v1%', ['v1' => round(($value - $cost['total']) / $value * 100)]) }}@endif</div>
    </div>
@endif
<div class="crm-section">{{ __('Payment milestones') }}</div>
<div class="crm-card table-responsive mb-4"><table class="crm-table">
    <thead><tr><th>{{ __('Milestone') }}</th><th>{{ __('When') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>@forelse ($milestones as $m)
        <tr><td>{{ $m->name }}<div class="crm-muted">{{ $m->po_number }}</div></td><td>{{ $m->trigger ? Options::show('milestone_trigger', $m->trigger) : '--' }}{{ $m->due_date ? ' · ' . $d($m->due_date) : '' }}</td>
            <td class="text-right text-nowrap">{{ $m->currency }} {{ \AppModules\Crm\Support\Money::num((float) $m->amount, 2, $m->currency) }}</td>
            <td>@if ($m->state === 'invoiced')<span class="op-stage" style="--c: #027a48">{{ $m->invoice_number ? __('On invoice :v1', ['v1' => $m->invoice_number]) : __('Invoiced') }}</span>
                @elseif ($m->reached_at)<span class="op-stage" style="--c: #b54708">{{ __('Ready to invoice') }}</span>@if ($canInvoice) <a href="{{ route('invoices.create', ['po' => $m->po_id, 'stone' => $m->id]) }}" class="f-13">{{ __('Make the invoice') }}</a>@endif
                @else<span class="op-stage" style="--c: #667085">{{ $m->state === 'part' ? __('Part') : __('Not yet') }}</span>@endif</td></tr>
    @empty<tr><td colspan="4" class="crm-muted">{{ __('No milestones.') }}</td></tr>@endforelse</tbody>
</table></div>
<div class="crm-section">{{ __('Invoices') }}</div>
<div class="crm-card table-responsive"><table class="crm-table">
    <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Due') }}</th><th class="text-right">{{ __('This project') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>@forelse ($invoices as $i)
        <tr><td>@if ($canInvoice)<a href="{{ route('invoices.show', $i->id) }}">{{ $i->invoice_number }}</a>@else{{ $i->invoice_number }}@endif<div class="crm-muted">{{ $d($i->issue_date) }}</div></td><td class="text-nowrap">{{ $d($i->due_date) ?: '--' }}</td>
            <td class="text-right text-nowrap">{{ $i->currency_code ?: 'INR' }} {{ \AppModules\Crm\Support\Money::num((float) $i->total * $i->part, 2, $i->currency_code) }}@if ($i->part < 0.999)<div class="crm-muted">{{ round($i->part * 100) }}% {{ __('of the invoice') }}</div>@endif</td>
            <td><span class="op-stage" style="--c: {{ ['paid' => '#027a48', 'partial' => '#b54708'][$i->status] ?? '#175cd3' }}">{{ __t(['paid' => 'Paid', 'partial' => 'Part paid'][$i->status] ?? 'Unpaid') }}</span></td></tr>
    @empty<tr><td colspan="4" class="crm-muted">{{ __('No invoices yet.') }}</td></tr>@endforelse</tbody>
</table></div>
