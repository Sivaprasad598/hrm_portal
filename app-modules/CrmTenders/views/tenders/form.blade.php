@include('crm::partials.styles')
@include('crmtenders::tenders.styles')
@php
    use AppModules\CrmTenders\Services\Tenders;
    use AppModules\Crm\Support\Options;
    $t = $tender;
    $tz = company()->timezone;
    $url = $t->id ? route('crm.tenders.update', $t->id) : route('crm.tenders.store');
    $local = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone($tz)->format('Y-m-d\TH:i') : '';
    $ticked = array_filter(explode(',', (string) ($t->checklist ?? '')));
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $t->id ? __('Edit') . ' ' . $t->number : __('Register tender') }}</h4>
        @if (!$t->id && ($t->lead_id ?? null))<span class="crm-muted">{{ __('from lead :v1', ['v1' => DB::table('crm_leads')->where('id', $t->lead_id)->value('number')]) }}</span>@endif</div>
    @if (Route::has('crm-ai.fill'))@include('crmai::fill', ['kind' => 'tender', 'form' => '#tn-form'])@endif
    <form id="tn-form" class="crm-form" onsubmit="event.preventDefault(); tnSave(this)">
        @csrf
        @if ($t->id)<input type="hidden" name="_method" value="PUT">@endif
        <input type="hidden" name="lead_id" value="{{ $t->lead_id ?? '' }}">
        <div class="crm-section">{{ __('Identity') }}</div>
        <div class="row">
            <div class="col-md-8 form-group"><label for="tn-title">{{ __('Tender title') }} <sup>*</sup></label>
                <input type="text" name="title" id="tn-title" class="form-control" maxlength="255" value="{{ $t->title ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="tn-type">{{ __('Type') }}</label>
                <select name="type" id="tn-type" class="form-control">@foreach (Tenders::TYPES as $k => $v)<option value="{{ $k }}" @selected(($t->type ?? 'government') === $k)>{{ __t($v) }}</option>@endforeach</select></div>
            <div class="col-md-6 form-group"><label for="tn-client">{{ __('Department / client (account)') }}</label>
                <select name="client_id" id="tn-client" class="form-control select-picker" data-live-search="true" data-size="8">
                    <option value="">-- {{ __('not an account yet') }} --</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((int) ($t->client_id ?? 0) === (int) $a->user_id)>{{ $a->company_name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>@endforeach
                </select></div>
            <div class="col-md-6 form-group"><label for="tn-auth">{{ __('Tendering authority') }}</label>
                <input type="text" name="authority" id="tn-auth" class="form-control" maxlength="191" value="{{ $t->authority ?? '' }}" placeholder="{{ __('Needed when no account is chosen') }}"></div>
            <div class="col-md-4 form-group"><label for="tn-ref">{{ __('Reference number') }}</label><input type="text" name="reference_no" id="tn-ref" class="form-control" maxlength="120" value="{{ $t->reference_no ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="tn-portal">{{ __('Portal URL') }}</label><input type="url" name="portal_url" id="tn-portal" class="form-control" maxlength="500" value="{{ $t->portal_url ?? '' }}" placeholder="https://"></div>
            <div class="col-md-4 form-group"><label for="tn-line">{{ __('Service line') }}</label>
                <select name="service_line" id="tn-line" class="form-control"><option value="">--</option>
                    @foreach (Options::choices('service_line') as $k => $v)<option value="{{ $k }}" @selected(($t->service_line ?? null) === $k)>{{ __t($v) }}</option>@endforeach</select></div>
        </div>
        <div class="crm-section">{{ __('Dates') }}</div>
        <div class="row">
            <div class="col-md-4 form-group"><label for="tn-deadline">{{ __('Submission deadline') }} <sup>*</sup></label>
                <input type="datetime-local" name="deadline_at" id="tn-deadline" class="form-control" value="{{ $local($t->deadline_at ?? null) }}"></div>
            <div class="col-md-4 form-group"><label for="tn-pub">{{ __('Publication date') }}</label><input type="date" name="publication_date" id="tn-pub" class="form-control" value="{{ $t->publication_date ?? '' }}"></div>
            <div class="col-md-4 form-group"><label for="tn-prebid">{{ __('Pre-bid meeting') }}</label><input type="datetime-local" name="prebid_at" id="tn-prebid" class="form-control" value="{{ $local($t->prebid_at ?? null) }}"></div>
            <div class="col-md-12 form-group"><label for="tn-prebid-link">{{ __('Pre-bid meeting link') }}</label><input type="url" name="prebid_link" id="tn-prebid-link" class="form-control" maxlength="500" value="{{ $t->prebid_link ?? '' }}" placeholder="https://">
                <span class="crm-help">{{ __('The pre-bid is placed in the meetings calendar for the bid owner, with a reminder.') }}</span></div>
            <div class="col-md-4 form-group"><label for="tn-topen">{{ __('Technical bid opening') }}</label><input type="datetime-local" name="tech_opening_at" id="tn-topen" class="form-control" value="{{ $local($t->tech_opening_at ?? null) }}"></div>
            <div class="col-md-4 form-group"><label for="tn-fopen">{{ __('Financial bid opening') }}</label><input type="datetime-local" name="fin_opening_at" id="tn-fopen" class="form-control" value="{{ $local($t->fin_opening_at ?? null) }}"></div>
            <div class="col-md-4 form-group"><label for="tn-valid">{{ __('Bid valid until') }}</label><input type="date" name="bid_validity_until" id="tn-valid" class="form-control" value="{{ $t->bid_validity_until ?? '' }}"></div>
        </div>
        <div class="crm-section">{{ __('Money') }}</div>
        <div class="row">
            <div class="col-md-4 form-group"><label for="tn-value">{{ __('Estimated value') }}</label><input type="text" name="estimated_value" id="tn-value" class="form-control" value="{{ $t->estimated_value ?? '' }}"></div>
            <div class="col-md-2 form-group"><label for="tn-cur">{{ __('Currency') }}</label>
                <select name="currency" id="tn-cur" class="form-control">@foreach (Options::choices('currency') as $k => $v)<option value="{{ $k }}" @selected(($t->currency ?? 'INR') === $k)>{{ $k }}</option>@endforeach</select></div>
            <div class="col-md-3 form-group"><label for="tn-fee">{{ __('Tender fee') }}</label><input type="text" name="tender_fee" id="tn-fee" class="form-control" value="{{ $t->tender_fee ?? '' }}"></div>
            <div class="col-md-3 form-group"><label for="tn-emd">{{ __('EMD amount') }}</label><input type="text" name="emd_amount" id="tn-emd" class="form-control" value="{{ $t->emd_amount ?? '' }}"></div>
            <div class="col-md-4 form-group"><label class="d-flex align-items-center mt-4" style="gap: 8px"><input type="checkbox" name="emd_exempt" value="1" id="tn-exempt" @checked($t->emd_exempt ?? 0)> {{ __('EMD exempt') }}</label></div>
            <div class="col-md-8 form-group" id="tn-exempt-row" @if (!($t->emd_exempt ?? 0)) style="display: none" @endif><label for="tn-exempt-d">{{ __('Exemption eligibility') }}</label>
                <input type="text" name="emd_exempt_details" id="tn-exempt-d" class="form-control" maxlength="255" value="{{ $t->emd_exempt_details ?? '' }}" placeholder="{{ __('e.g. MSME (Udyam no. ...)') }}"></div>
        </div>
        <div class="crm-section">{{ __('Ownership and next step') }}</div>
        <div class="row">
            <div class="col-md-4 form-group"><label for="tn-owner">{{ __('Bid owner') }} <sup>*</sup></label>
                <select name="bid_owner_id" id="tn-owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) ($t->bid_owner_id ?? 0) === (int) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            <div class="col-md-5 form-group"><label for="tn-next">{{ __('Pending action') }}</label><input type="text" name="next_action" id="tn-next" class="form-control" maxlength="191" value="{{ $t->next_action ?? '' }}"></div>
            <div class="col-md-3 form-group"><label for="tn-next-d">{{ __('Next follow-up') }}</label><input type="date" name="next_action_date" id="tn-next-d" class="form-control" value="{{ $t->next_action_date ?? '' }}"></div>
        </div>
        <div class="crm-section">{{ __('Document checklist') }}</div>
        <div class="tn-check form-group">
            @foreach (Options::choices('tender_document') as $k => $v)<label><input type="checkbox" name="checklist[]" value="{{ $k }}" @checked(in_array($k, $ticked, true))> {{ __t($v) }}</label>@endforeach
        </div>
        <div class="form-group"><label for="tn-desc">{{ __('Notes') }}</label><textarea name="description" id="tn-desc" class="form-control" rows="3">{{ $t->description ?? '' }}</textarea></div>
        <label class="d-flex align-items-center mb-3 crm-muted" style="gap: 8px"><input type="checkbox" name="confirm_duplicate" value="1"> {{ __('It is a different tender (save even if it looks like one on file)') }}</label>
        <div class="crm-actions">
            @if (!$t->id)
                <button type="submit" class="btn btn-primary" data-approval="1"><i class="fa fa-paper-plane mr-1"></i>{{ __('Save & Request Management Approval') }}</button>
                <button type="submit" class="btn btn-secondary" data-approval="0">{{ __('Save') }}</button>
            @else
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            @endif
        </div>
    </form>
</div>
<script>
    $(function () {
        $('#tn-client, #tn-owner').selectpicker();
        $('#tn-exempt').on('change', function () { $('#tn-exempt-row').toggle(this.checked); });
        $('#tn-form [type="submit"]').on('click', function () { $('#tn-form').data('approval', $(this).data('approval') || 0); });
    });
    window.tnSave = function (form) {
        var data = $(form).serialize() + '&request_approval=' + ($(form).data('approval') || 0);
        $.easyAjax({ url: '{{ $url }}', container: '#tn-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#tn-form [type="submit"]', data: data,
            success: function (r) { if (r.status === 'success') { r.panel ? crmReloadPanel(r.panel) : PageSwap.reload(); } } });
    };
</script>
