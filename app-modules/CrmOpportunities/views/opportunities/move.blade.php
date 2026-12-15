@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    use AppModules\Crm\Support\Options;
    $o = $opportunity;
    $label = Opportunities::label($to);
    $order = array_keys(Opportunities::STAGES);
    $back = !in_array($to, ['closed_won', 'closed_lost'], true) && array_search($to, $order) < array_search($o->stage, $order);
    $blocking = array_diff_key($problems, array_flip(['reviewer_id']));
@endphp
{{-- A stage move with its gate (SRS 5.2): essential evidence blocks, softer gaps are listed and the owner is told. --}}
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $o->stage === 'closed_lost' ? __('Reopen') : ($back ? __('Back to :stage', ['stage' => __t($label)]) : __t($label)) }}</h4><span class="crm-muted">{{ $o->number }} · {{ __('now') }} {{ __t(Opportunities::label($o->stage)) }}</span></div>
    @if (!$back && $blocking)
        <div class="op-banner is-rejected"><i class="fa fa-lock"></i><span>{{ implode(' ', $blocking) }}</span></div>
    @endif
    @if ($gapList && !$back)
        <div class="op-banner is-warn"><i class="fa fa-exclamation-triangle"></i><span>{{ __('Gaps (the move still goes ahead; the owner is told): :v1.', ['v1' => implode('; ', $gapList)]) }}</span></div>
    @endif
    <form id="op-move" class="crm-form" onsubmit="event.preventDefault(); opSubmit(this, '{{ route('crm.opportunities.move', $o->id) }}')">
        @csrf
        <input type="hidden" name="to" value="{{ $to }}">
        @if ($back)
            <p class="crm-note">{{ __('Going back a stage resets the probability to :v1%.', ['v1' => Opportunities::probability($to)]) }}</p>
        @elseif ($to === 'solve')
            <p class="crm-note">{{ __('The technical reviewer gets the review task: scope, input data, accuracy / LOD, software, man-hours, capacity, risks - and Feasible or not.') }}</p>
            <div class="form-group"><label for="mv-rev">{{ __('Technical reviewer') }} <sup>*</sup></label>
                <select name="reviewer_id" id="mv-rev" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                    @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((int) $o->reviewer_id === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        @elseif ($to === 'propose')
            <p class="crm-note">{{ __('Propose: the quote is prepared and approved. Needs a feasible technical review and the decision maker (AC-5.10).') }}</p>
        @elseif ($to === 'negotiate')
            <p class="crm-note">{{ __('Negotiate: the client holds the approved quote') }}{{ $latestQuote ? ' (' . $latestQuote->number . ', ' . __t(\AppModules\CrmOpportunities\Services\Quotes::label($latestQuote->status)) . ')' : '' }}.</p>
        @elseif ($to === 'closed_won')
            <div class="row">
                <div class="col-md-6 form-group"><label for="mv-ref">{{ __('PO / award reference') }} {!! '<sup>*</sup>' !!}</label>
                    <input type="text" name="award_reference" id="mv-ref" class="form-control" maxlength="191" value="{{ $o->award_reference }}" placeholder="{{ __('PO no., LOA, or the written confirmation') }}">
                    <span class="crm-help">{{ __('Or upload the PO / award document on the Documents tab first.') }}</span></div>
                <div class="col-md-6 form-group"><label for="mv-val">{{ __('Final contract value (:v1)', ['v1' => $o->currency]) }} <sup>*</sup></label>
                    <input type="text" name="final_value" id="mv-val" class="form-control" value="{{ $latestQuote && in_array($latestQuote->status, ['approved', 'sent', 'accepted'], true) ? $latestQuote->value : $o->estimated_value }}"></div>
                <div class="col-md-6 form-group"><label for="mv-start">{{ __('Expected project start') }} <sup>*</sup></label>
                    <input type="date" name="expected_start_date" id="mv-start" class="form-control" value="{{ $o->expected_start_date }}"></div>
                <div class="col-md-6 form-group"><label for="mv-hand">{{ __('Hand-off to (delivery)') }} <sup>*</sup></label>
                    <select name="handoff_owner_id" id="mv-hand" class="form-control select-picker" data-live-search="true" data-size="8"><option value="">{{ __('Choose') }}</option>
                        @foreach ($staffList as $u)<option value="{{ $u->id }}" @selected((int) $o->handoff_owner_id === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
            </div>
            <p class="crm-muted">{{ Route::has('crm.pos.create') ? __('Next, record the PO (Sales → Purchase Orders): it makes the project and its handoff. Until then the deal shows as waiting for its PO.') : __('The purchase order and the project are set up when Purchase Orders is switched on; until then it is marked "PO pending".') }}</p>
        @elseif ($to === 'closed_lost')
            <div class="row">
                <div class="col-md-6 form-group"><label for="mv-loss">{{ __('Loss reason') }} <sup>*</sup></label>
                    <select name="loss_reason" id="mv-loss" class="form-control"><option value="">{{ __('Choose') }}</option>
                        @foreach (Options::choices('opportunity_loss_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-6 form-group"><label for="mv-comp">{{ __('Competitor') }}</label><input type="text" name="competitor" id="mv-comp" class="form-control" maxlength="191" value="{{ $o->competitor }}">
                    <span class="crm-help">{{ __('Needed when lost to a competitor.') }}</span></div>
                <div class="col-md-6 form-group"><label for="mv-re">{{ __('Re-engage on') }}</label><input type="date" name="reengage_date" id="mv-re" class="form-control">
                    <span class="crm-help">{{ __('Becomes the next step, so it comes back up.') }}</span></div>
            </div>
        @endif
        <div class="form-group"><label for="mv-note">{{ $back ? __('Why') : __('Note') }} {!! $back ? '<sup>*</sup>' : '' !!}</label><input type="text" name="note" id="mv-note" class="form-control" maxlength="500"></div>
        <div class="crm-actions">
            <button type="submit" class="btn btn-primary">{{ $o->stage === 'closed_lost' ? __('Reopen') : __('Move to :stage', ['stage' => __t($label)]) }}</button>
            <a href="#" class="btn btn-secondary" onclick="event.preventDefault(); crmReloadPanel('{{ route('crm.opportunities.show', $o->id) }}')">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
<script>$(function () { $('#mv-rev, #mv-hand').selectpicker(); });</script>
