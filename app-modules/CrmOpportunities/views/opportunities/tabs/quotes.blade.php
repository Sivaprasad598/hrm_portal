@php use AppModules\CrmOpportunities\Services\Quotes; $margins = \AppModules\CrmOpportunities\Services\OppAccess::canSeeMarginsOf($o); @endphp
@if ($canEdit && $open && (!$latest || !in_array($latest->status, ['draft', 'pending_approval', 'rejected'], true)))
    <a href="{{ route('crm.quotes.create', ['opportunity' => $o->id]) }}" class="btn btn-primary btn-sm mb-3" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-plus mr-1"></i>{{ $latest ? __('New quote (separate offer)') : __('Prepare quote') }}</a>
    @if ($latest)<span class="crm-muted ml-2">{{ __('To change :v1, open it and Revise (a new version).', ['v1' => $latest->number]) }}</span>@endif
@endif
<div class="table-responsive">
    <table class="crm-table">
        <thead><tr><th>{{ __('Quote') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Value') }}</th><th class="text-right">{{ __('Total') }}</th>@if ($margins)<th class="text-right">{{ __('Margin') }}</th>@endif<th>{{ __('Valid until') }}</th><th>{{ __('Prepared by') }}</th></tr></thead>
        <tbody>
            @forelse ($quotes as $q)
                <tr @if (!$q->is_latest) class="text-lightest" @endif>
                    <td><a href="{{ route('crm.quotes.show', $q->id) }}" class="f-w-500" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $q->number }}</a>
                        @if ($q->revision_reason)<div class="crm-muted">{{ \Illuminate\Support\Str::limit($q->revision_reason, 80) }}</div>@endif</td>
                    <td><span class="op-stage" style="--c: {{ Quotes::STATUSES[$q->status][1] }}">{{ __t(Quotes::label($q->status)) }}</span></td>
                    <td class="text-right text-nowrap">{{ $q->currency }} {{ \AppModules\Crm\Support\Money::num((float) $q->value, 2, $q->currency) }}</td>
                    <td class="text-right text-nowrap">{{ \AppModules\Crm\Support\Money::num((float) $q->total, 2, $q->currency) }}</td>
                    @if ($margins)<td class="text-right">{{ $q->margin_pct !== null ? rtrim(rtrim(number_format((float) $q->margin_pct, 2), '0'), '.') . '%' : '--' }}</td>@endif
                    <td class="text-nowrap">{{ $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->translatedFormat($fmt) : '--' }}</td>
                    <td>{{ $q->prepared_name }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="crm-muted">{{ __('No quote yet.:v1', ['v1' => $review && $review->status === 'done' ? '' : ' A quote is approved only after a feasible technical review.']) }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
