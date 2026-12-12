@php
    $s = $settings;
    $sel = fn ($key) => array_filter(array_map('trim', explode(',', (string) ($s[$key] ?? ''))));
@endphp
<form id="crm-approvals-form" class="crm-form" style="max-width: 900px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.approvals') }}')">
    @csrf
    <div class="crm-section">{{ __('Tenders') }}</div>
    <div class="row">
        <div class="col-md-6 form-group">
            <label>{{ __('Go / No-Go is approved by') }} <sup>*</sup></label>
            <select name="tender_go[]" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $sel('approval.tender_go.roles'), true))>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">{{ __('Anyone holding one of these roles can approve.') }}</span>
        </div>
    </div>

    <div class="crm-section">{{ __('Quotes') }}</div>
    <p class="crm-muted">{{ __('A quote needs approval when its discount is above, its margin below, or its value above these limits. Empty = that check is off.') }}</p>
    <div class="row">
        <div class="col-md-4 form-group">
            <label>{{ __('Discount above (%)') }}</label>
            <input type="number" step="0.01" name="quote_discount_pct" class="form-control" value="{{ $s['approval.quote.discount_pct'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Margin below (%)') }}</label>
            <input type="number" step="0.01" name="quote_margin_pct" class="form-control" value="{{ $s['approval.quote.margin_pct'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Value above (INR, before tax)') }}</label>
            <input type="number" step="1" name="quote_value" class="form-control" value="{{ $s['approval.quote.value'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('First approver') }} <sup>*</sup></label>
            <select name="quote_level1" class="form-control select-picker" data-dropup-auto="false">
                <option value="">--</option>
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(($s['approval.quote.level1'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Second approver') }}</label>
            <select name="quote_level2" class="form-control select-picker" data-dropup-auto="false">
                <option value="">-- {{ __('none') }}</option>
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(($s['approval.quote.level2'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Second approval when value above (INR)') }}</label>
            <input type="number" step="1" name="quote_level2_value" class="form-control" value="{{ $s['approval.quote.level2_value'] ?? '' }}">
            <span class="crm-help">{{ __('Empty = the second approver signs every quote that needs approval.') }}</span>
        </div>
        <div class="col-md-8 form-group">
            <label>{{ __('The quote preparer sees the margin') }}</label>
            <select name="quote_margin_to_preparer" class="form-control">
                <option value="0" @selected(($s['quote.margin_to_preparer'] ?? '0') !== '1')>{{ __('No - they enter the estimated cost; the margin shows only to roles with "See cost & margin"') }}</option>
                <option value="1" @selected(($s['quote.margin_to_preparer'] ?? '0') === '1')>{{ __('Yes - whoever prepares the quote sees its margin too') }}</option>
            </select>
            <span class="crm-help">{{ __('Which roles always see cost and margin: Roles & Permissions → Sales → "See cost & margin".') }}</span>
        </div>
    </div>

    <div class="crm-section">{{ __('Purchase orders') }}</div>
    <div class="row">
        <div class="col-md-6 form-group">
            <label>{{ __('POs are verified by') }} <sup>*</sup></label>
            <select name="po_verify[]" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $sel('po.verify.roles'), true))>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">{{ __('Invoices are raised only against verified POs.') }}</span>
        </div>
    </div>
    <div class="crm-note mb-3">{{ __('Approvals are given by the people in these roles themselves; an admin does not approve on their behalf.') }}</div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
</form>
<script>$(function () { $('#crm-approvals-form .select-picker').selectpicker(); });</script>
