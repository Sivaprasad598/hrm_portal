{{-- On a lead / tender panel: its opportunity, or "Make the opportunity" when it is still pending. Needs $kind (lead / tender) and $id. --}}
@php
    $opp = \Illuminate\Support\Facades\DB::table('crm_opportunities')->where($kind . '_id', $id)->whereNull('deleted_at')->orderByDesc('id')->first(['id', 'number', 'stage']);
    $canMake = \AppModules\CrmOpportunities\Services\OppAccess::canAdd();
@endphp
@if ($opp)
    Opportunity <a href="{{ route('crm.opportunities.show', $opp->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $opp->number }}</a>
    ({{ __t(\AppModules\CrmOpportunities\Services\Opportunities::label($opp->stage)) }}).
@elseif ($pending && $canMake)
    <a href="#" class="btn btn-primary btn-sm ml-2" onclick="event.preventDefault(); $.easyAjax({ url: '{{ route('crm.opportunities.make') }}', type: 'POST', blockUI: true,
        data: { _token: '{{ csrf_token() }}', {{ $kind }}: {{ $id }} }, success: function (r) { if (r.status === 'success' && r.panel) { crmReloadPanel(r.panel); } } })"><i class="fa fa-plus mr-1"></i>{{ __('Make the opportunity') }}</a>
@elseif ($pending)
    {{ __('Its opportunity is still to be made (Sales Manager).') }}
@endif
