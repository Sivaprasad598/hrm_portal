@include('crm::partials.styles')
@php
    use AppModules\CrmEngage\Services\Empanelments as E;
    $r = $row;
    $url = $r->id ? route('crm.empanelment.update', $r->id) : route('crm.empanelment.store');
    $cats = array_filter(explode(',', (string) $r->vendor_categories));
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ $r->id ? __('Edit vendor registration') : __('Add vendor registration') }}</h4>
        @if ($r->id)<span class="crm-muted">{{ __('Status changes go through "Update status", which records the progress.') }}</span>@endif</div>
    @if (Route::has('crm-ai.fill'))@include('crmai::fill', ['kind' => 'empanelment', 'form' => '#eg-emp-form'])@endif
    <form id="eg-emp-form" class="crm-form" onsubmit="event.preventDefault(); egEmpSave(this)">
        @csrf
        @if ($r->id)<input type="hidden" name="_method" value="PUT">@endif
        <div class="crm-section">{{ __('Registration') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="em-client">{{ __('Account') }} <sup>*</sup></label>
                <select name="client_id" id="em-client" class="form-control select-picker" data-live-search="true" data-size="8" @disabled($r->id)>
                    <option value="">{{ __('Choose') }}</option>
                    @foreach ($accounts as $a)<option value="{{ $a->user_id }}" @selected((int) $r->client_id === (int) $a->user_id)>{{ $a->company_name }}{{ $a->client_code ? ' (' . $a->client_code . ')' : '' }}</option>@endforeach
                </select>
                @if ($r->id)<input type="hidden" name="client_id" value="{{ $r->client_id }}">@endif
            </div>
            <div class="col-md-3 form-group">
                <label for="em-type">{{ __('Type') }} <sup>*</sup></label>
                <select name="registration_type" id="em-type" class="form-control">
                    @foreach (E::TYPES as $k => $v)<option value="{{ $k }}" @selected($r->registration_type === $k)>{{ __t($v) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3 form-group">
                <label for="em-target">{{ __('Target date') }} <sup>*</sup></label>
                <input type="date" name="target_date" id="em-target" class="form-control" value="{{ $r->target_date }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="em-cats">{{ __('Vendor categories') }}</label>
                <select name="vendor_categories[]" id="em-cats" class="form-control select-picker" multiple title="{{ __('Choose') }}">
                    @foreach (E::CATEGORIES as $c)<option value="{{ $c }}" @selected(in_array($c, $cats, true))>{{ $c }}</option>@endforeach
                </select>
            </div>
            @if (!$r->id)
                <div class="col-md-6 form-group">
                    <label for="em-status">{{ __('Status') }} <sup>*</sup></label>
                    <select name="status" id="em-status" class="form-control">
                        @foreach (E::STATUSES as $k => [$label]) <option value="{{ $k }}" @selected($r->status === $k)>{{ __t($label) }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-6 form-group">
                <label for="em-portal">{{ __('Registration portal link') }}</label>
                <input type="url" name="portal_url" id="em-portal" class="form-control" maxlength="500" value="{{ $r->portal_url }}" placeholder="https://">
            </div>
            <div class="col-md-6 form-group">
                <label for="em-ref">{{ __('Reference / acknowledgement no.') }}</label>
                <input type="text" name="reference_no" id="em-ref" class="form-control" maxlength="100" value="{{ $r->reference_no }}">
                <span class="crm-help">{{ __('Needed once it is submitted.') }}</span>
            </div>
            <div class="col-md-6 form-group">
                <label for="em-vendor">{{ __('Vendor ID / supplier code') }}</label>
                <input type="text" name="vendor_code" id="em-vendor" class="form-control" maxlength="100" value="{{ $r->vendor_code }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="em-approved">{{ __('Approval date') }}</label>
                <input type="date" name="approved_on" id="em-approved" class="form-control" value="{{ $r->approved_on }}">
            </div>
        </div>
        <div class="crm-section">{{ __('People') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="em-owner">{{ __('BD owner') }} <sup>*</sup></label>
                <select name="bd_owner_id" id="em-owner" class="form-control select-picker" data-live-search="true" data-size="8">
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) $r->bd_owner_id === (int) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 form-group">
                <label for="em-contact">{{ __('Client contact for the registration') }}</label>
                <select name="contact_id" id="em-contact" class="form-control">
                    <option value="">--</option>
                    @foreach ($contacts as $c)<option value="{{ $c->id }}" data-email="{{ $c->email }}" data-phone="{{ $c->phone }}" @selected((int) $r->contact_id === (int) $c->id)>{{ $c->contact_name }}</option>@endforeach
                </select>
                @if ($contacts->isEmpty())<span class="crm-help">{{ __('Contacts of the account show here once it is saved / chosen.') }}</span>@endif
            </div>
            <div class="col-md-6 form-group"><label for="em-email">{{ __('Contact email') }}</label><input type="email" name="contact_email" id="em-email" class="form-control" value="{{ $r->contact_email }}"></div>
            <div class="col-md-6 form-group"><label for="em-phone">{{ __('Contact phone') }}</label><input type="text" name="contact_phone" id="em-phone" class="form-control" maxlength="30" value="{{ $r->contact_phone }}"></div>
        </div>
        <div class="crm-section">{{ __('Compliance and renewal') }}</div>
        <div class="row">
            <div class="col-md-4 form-group">
                <label for="em-comp">{{ __('Compliance') }}</label>
                <select name="compliance_status" id="em-comp" class="form-control">@foreach (E::COMPLIANCE as $k => $v)<option value="{{ $k }}" @selected($r->compliance_status === $k)>{{ __t($v) }}</option>@endforeach</select>
            </div>
            <div class="col-md-4 form-group"><label for="em-cert">{{ __('Certificate expiry') }}</label><input type="date" name="certificate_expiry" id="em-cert" class="form-control" value="{{ $r->certificate_expiry }}"></div>
            <div class="col-md-4 form-group"><label for="em-renew">{{ __('Renewal due') }}</label><input type="date" name="renewal_due" id="em-renew" class="form-control" value="{{ $r->renewal_due }}"></div>
            <div class="col-md-4 form-group"><label for="em-remind">{{ __('Renewal reminder') }}</label><input type="date" name="renewal_reminder" id="em-remind" class="form-control" value="{{ $r->renewal_reminder }}">
                <span class="crm-help">{{ __('Empty: 30 days before the renewal.') }}</span></div>
            <div class="col-md-4 form-group">
                <label for="em-rstat">{{ __('Renewal status') }}</label>
                <select name="renewal_status" id="em-rstat" class="form-control">@foreach (E::RENEWAL as $k => $v)<option value="{{ $k }}" @selected($r->renewal_status === $k)>{{ __t($v) }}</option>@endforeach</select>
            </div>
        </div>
        <div class="crm-section">{{ __('Follow-up') }}</div>
        <div class="row">
            <div class="col-md-8 form-group"><label for="em-next">{{ __('Next action') }}</label><input type="text" name="next_action" id="em-next" class="form-control" maxlength="191" value="{{ $r->next_action }}"></div>
            <div class="col-md-4 form-group"><label for="em-next-date">{{ __('Next follow-up') }}</label><input type="date" name="next_action_date" id="em-next-date" class="form-control" value="{{ $r->next_action_date }}"></div>
            <div class="col-12 form-group"><label for="em-remarks">{{ __('Remarks') }}</label><textarea name="remarks" id="em-remarks" class="form-control" rows="2">{{ $r->remarks }}</textarea></div>
            @if (!$r->id)
                <div class="col-12 form-group"><label for="em-reject">{{ __('Rejection reason') }}</label><input type="text" name="rejection_reason" id="em-reject" class="form-control" maxlength="500"></div>
            @else
                <input type="hidden" name="rejection_reason" value="{{ $r->rejection_reason }}">
            @endif
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
</div>
<script>
    window.egEmpSave = function (form) {
        $.easyAjax({ url: '{{ $url }}', container: '#eg-emp-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#eg-emp-form [type="submit"]',
            data: $(form).serialize(),
            success: function (r) {
                if (r.status !== 'success') { return; }
                @if ($r->id) crmReloadPanel('{{ route('crm.empanelment.show', $r->id) }}'); @else if (r.panel) { crmReloadPanel(r.panel); } else { PageSwap.reload(); } @endif
            } });
    };
    $(function () {
        $('#em-cats, #em-client, #em-owner').selectpicker();
        $('#em-contact').on('change', function () {
            var o = $(this).find(':selected');
            if (o.data('email') && !$('#em-email').val()) { $('#em-email').val(o.data('email')); }
            if (o.data('phone') && !$('#em-phone').val()) { $('#em-phone').val(o.data('phone')); }
        });
    });
</script>
