@include('crm::partials.styles')
@php
    use AppModules\CrmTenders\Services\Tenders;
    use AppModules\Crm\Support\Options;
    $t = $tender;
    $label = Tenders::STATUSES[$to][0];
@endphp
{{-- A status move, with what that move needs (SRS 3.9). --}}
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $to === 'go_no_go' ? __('Request Go/No-Go approval') : __t($label) }}</h4><span class="crm-muted">{{ $t->number }} · {{ __('now') }} {{ __t(Tenders::STATUSES[$t->status][0]) }}</span></div>
    <form id="tn-move" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.move', $t->id) }}', {panel: '{{ route('crm.tenders.show', $t->id) }}'})">
        @csrf
        <input type="hidden" name="to" value="{{ $to }}">
        @if ($to === 'go_no_go')
            <p class="crm-note">Management ({{ implode(', ', array_map(fn ($r) => DB::table('roles')->where('name', $r)->value('display_name') ?: $r, Tenders::approvers())) }}) is asked to approve the bid.
                Documents in Preparation opens once it is approved.</p>
        @elseif ($to === 'documents')
            <p class="crm-note">{{ __('The Go/No-Go is approved: preparing the bid documents.') }}</p>
        @elseif ($to === 'submitted')
            <div class="form-group"><label for="mv-sub">{{ __('Actual submission date and time') }} <sup>*</sup></label>
                <input type="datetime-local" name="submitted_at" id="mv-sub" class="form-control" value="{{ now(company()->timezone)->format('Y-m-d\TH:i') }}" max="{{ now(company()->timezone)->format('Y-m-d\TH:i') }}"></div>
            @php $missingDocs = Tenders::missingDocuments($t); @endphp
            @if ($missingDocs)
                <div class="crm-warn mb-2">{{ __('Not ticked on the checklist: :v1.', ['v1' => implode(', ', $missingDocs)]) }}</div>
                <div class="form-group"><label for="mv-missing">{{ __('Why they are not in the bid') }} {!! \AppModules\Crm\Support\CrmSettings::get('tender.require_checklist', '1') === '1' ? '<sup>*</sup>' : '' !!}</label>
                    <input type="text" name="missing_docs_note" id="mv-missing" class="form-control" maxlength="500" placeholder="{{ __('e.g. Not required by this tender; financial bid sent offline') }}"></div>
            @else
                <p class="crm-note">{{ __('Every checklist document is ticked.') }}</p>
            @endif
        @elseif ($to === 'not_awarded')
            <div class="row">
                <div class="col-md-6 form-group"><label for="mv-loss">{{ __('Loss reason') }} <sup>*</sup></label>
                    <select name="loss_reason" id="mv-loss" class="form-control"><option value="">{{ __('Choose') }}</option>
                        @foreach (Options::choices('tender_loss_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-6 form-group"><label for="mv-comp">{{ __('Awarded to (competitor)') }} <sup>*</sup></label><input type="text" name="competitor" id="mv-comp" class="form-control" maxlength="191"></div>
            </div>
        @elseif ($to === 'cancelled')
            <div class="form-group"><label for="mv-cancel">{{ __('Why') }} <sup>*</sup></label>
                <select name="cancel_reason" id="mv-cancel" class="form-control"><option value="">{{ __('Choose') }}</option>
                    @foreach (Options::choices('tender_cancel_reason') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        @elseif ($to === 'disqualified')
            <div class="form-group"><label for="mv-dq">{{ __('Why it was disqualified') }} <sup>*</sup></label><input type="text" name="close_note" id="mv-dq" class="form-control" maxlength="500"></div>
        @elseif ($to === 'awarded')
            <div class="row">
                <div class="col-md-6 form-group"><label for="mv-ref">{{ __('Award / LOA reference') }}</label><input type="text" name="award_reference" id="mv-ref" class="form-control" maxlength="120"></div>
                <div class="col-md-6 form-group"><label for="mv-val">{{ __('Award value (:v1)', ['v1' => $t->currency]) }}</label><input type="text" name="award_value" id="mv-val" class="form-control" value="{{ $t->estimated_value }}"></div>
            </div>
            <p class="crm-muted">{{ Route::has('crm.pos.create') ? __('Its opportunity moves to Closed Won (made if there is none); then record the PO / award letter (Sales → Purchase Orders), which makes the project and its handoff.')
                : (Route::has('crm.opportunities.make') ? __('Its opportunity moves to Closed Won (made if there is none); the purchase order and project hand-off follow once Purchase Orders is switched on.')
                : __('The opportunity (Closed Won) and the project hand-off follow once Opportunities and Purchase Orders are switched on.')) }}</p>
        @elseif ($to === 'on_hold')
            <p class="crm-note">{{ __('On hold: it can be resumed where it was (:v1).', ['v1' => __t(Tenders::STATUSES[$t->status][0])]) }}</p>
        @endif
        @if ($to !== 'disqualified')
            <div class="form-group"><label for="mv-note">{{ __('Note') }}</label><input type="text" name="note" id="mv-note" class="form-control" maxlength="500"></div>
        @endif
        <div class="crm-actions">
            <button type="submit" class="btn btn-primary">{{ $to === 'go_no_go' ? __('Send for approval') : __('Move to :stage', ['stage' => __t($label)]) }}</button>
            <a href="#" class="btn btn-secondary" onclick="event.preventDefault(); crmReloadPanel('{{ route('crm.tenders.show', $t->id) }}')">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
