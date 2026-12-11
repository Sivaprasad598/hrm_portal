@php use AppModules\CrmOpportunities\Services\Quotes; $margins = \AppModules\CrmOpportunities\Services\OppAccess::canSeeMarginsOf($o); @endphp
@if ($canEdit && $open && (!$latest || !in_array($latest->status, ['draft', 'pending_approval', 'rejected'], true)))
    <a href="{{ route('crm.quotes.create', ['opportunity' => $o->id]) }}" class="btn btn-primary btn-sm mb-3" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-plus mr-1"></i>{{ $latest ? 'New quote (separate offer)' : 'Prepare quote' }}</a>
    @if ($latest)<span class="crm-muted ml-2">To change {{ $latest->number }}, open it and Revise (a new version).</span>@endif
@endif
<div class="table-responsive">
    <table class="crm-table">
        <thead><tr><th>Quote</th><th>Status</th><th class="text-right">Value</th><th class="text-right">Total</th>@if ($margins)<th class="text-right">Margin</th>@endif<th>Valid until</th><th>Prepared by</th></tr></thead>
        <tbody>
            @forelse ($quotes as $q)
                <tr @if (!$q->is_latest) class="text-lightest" @endif>
                    <td><a href="{{ route('crm.quotes.show', $q->id) }}" class="f-w-500" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $q->number }}</a>
                        @if ($q->revision_reason)<div class="crm-muted">{{ \Illuminate\Support\Str::limit($q->revision_reason, 80) }}</div>@endif</td>
                    <td><span class="op-stage" style="--c: {{ Quotes::STATUSES[$q->status][1] }}">{{ Quotes::label($q->status) }}</span></td>
                    <td class="text-right text-nowrap">{{ $q->currency }} {{ number_format((float) $q->value, 2) }}</td>
                    <td class="text-right text-nowrap">{{ number_format((float) $q->total, 2) }}</td>
                    @if ($margins)<td class="text-right">{{ $q->margin_pct !== null ? rtrim(rtrim(number_format((float) $q->margin_pct, 2), '0'), '.') . '%' : '--' }}</td>@endif
                    <td class="text-nowrap">{{ $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->format($fmt) : '--' }}</td>
                    <td>{{ $q->prepared_name }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="crm-muted">No quote yet.{{ $review && $review->status === 'done' ? '' : ' A quote is approved only after a feasible technical review.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
