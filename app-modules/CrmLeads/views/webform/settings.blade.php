@include('crm::partials.styles')
@php $on = ($settings['webform.enabled'] ?? '0') === '1'; @endphp
<div class="crm-panel" id="ld-webform">
    <div class="crm-panel-head"><h4>{{ __('Website enquiry form') }}</h4><span class="crm-badge" data-v="{{ $on ? 'active' : '' }}">{{ $on ? __('On') : __('Off') }}</span></div>
    <p class="crm-muted">{{ __('A public form for the company website. Each enquiry becomes a New lead (source "Website enquiry") for the service line\'s default owner, else the owner below, else a Sales Manager, who is told in the bell. An enquiry from an email already on an open lead is added to that lead.') }}</p>

    <form id="ld-webform-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.leads.webform.save') }}', {panel: '{{ route('crm.leads.webform') }}'})">
        @csrf
        <label class="d-flex align-items-center mb-3" style="gap: 8px"><input type="checkbox" name="enabled" value="1" @checked($on)> {{ __('Form switched on') }}</label>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="wf-title">{{ __('Heading on the form') }}</label>
                <input type="text" name="title" id="wf-title" class="form-control" maxlength="120" value="{{ $settings['webform.title'] ?? '' }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="wf-owner">{{ __('Owner when the service line has none') }}</label>
                <select name="owner_id" id="wf-owner" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false">
                    <option value="">-- {{ __('a Sales Manager') }}</option>
                    @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) ($settings['webform.owner_id'] ?? 0) === (int) $o->id)>{{ $o->name }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="form-group">
            <label>{{ __('Link') }}</label>
            <input type="text" class="form-control" readonly value="{{ $url }}" onclick="this.select()">
            <span class="crm-help">{{ __('Put it on the website as a link, or inside a page:') }}
                <code>&lt;iframe src="{{ $url }}" style="width:100%;height:760px;border:0"&gt;&lt;/iframe&gt;</code></span>
        </div>
        <label class="d-flex align-items-center mb-3" style="gap: 8px"><input type="checkbox" name="new_key" value="1"> {{ __('Make a new link (the old one stops working)') }}</label>
        @if (\App\Support\SchemaCache::hasColumn('crm_leads', 'utm_source'))
            <div class="crm-section">{{ __('Tracking') }}</div>
            <p class="crm-help mb-3">{{ __('Ads and campaigns: add') }} <code>?utm_source=google&amp;utm_campaign=gis-dec</code> {{ __('to the link and each enquiry keeps where it came from (Sales Dashboard -> Lead source quality -> Website ad source).') }}</p>
            <div class="crm-section">{{ __('Automatic thank-you email') }}</div>
            <label class="d-flex align-items-center mb-2" style="gap: 8px"><input type="checkbox" name="ack_enabled" value="1" @checked(($settings['webform.ack_enabled'] ?? '0') === '1')>
                {{ __('Send the person who writes in a thank-you email (through the portal\'s mail settings)') }}</label>
            <div class="form-group">
                <label for="wf-ack-subject">{{ __('Subject') }}</label>
                <input type="text" name="ack_subject" id="wf-ack-subject" class="form-control" maxlength="191" value="{{ $settings['webform.ack_subject'] ?? '' }}">
            </div>
            <div class="form-group">
                <label for="wf-ack-body">{{ __('Message') }}</label>
                <textarea name="ack_body" id="wf-ack-body" class="form-control" rows="6">{{ $settings['webform.ack_body'] ?? '' }}</textarea>
                <span class="crm-help">{{ __('Fields:') }} {first_name}, {name}, {company}, {service_line}, {my_company}</span>
            </div>
        @endif
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
            @if ($on)<a href="{{ $url }}" target="_blank" class="btn btn-outline-secondary rounded f-14">{{ __('Open the form') }}</a>@endif</div>
    </form>
</div>
<script>$(function () { $('#ld-webform .select-picker').selectpicker(); });</script>
