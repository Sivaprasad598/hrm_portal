@php
    $s = $settings;
    $sel = fn ($key) => array_filter(array_map('trim', explode(',', (string) ($s[$key] ?? ''))));
@endphp
<form id="crm-approvals-form" class="crm-form" style="max-width: 900px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.approvals') }}')">
    @csrf
    <div class="crm-section">Tenders</div>
    <div class="row">
        <div class="col-md-6 form-group">
            <label>Go / No-Go is approved by <sup>*</sup></label>
            <select name="tender_go[]" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $sel('approval.tender_go.roles'), true))>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">Anyone holding one of these roles can approve.</span>
        </div>
    </div>

    <div class="crm-section">Quotes</div>
    <p class="crm-muted">A quote needs approval when its discount is above, its margin below, or its value above these limits. Empty = that check is off.</p>
    <div class="row">
        <div class="col-md-4 form-group">
            <label>Discount above (%)</label>
            <input type="number" step="0.01" name="quote_discount_pct" class="form-control" value="{{ $s['approval.quote.discount_pct'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>Margin below (%)</label>
            <input type="number" step="0.01" name="quote_margin_pct" class="form-control" value="{{ $s['approval.quote.margin_pct'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>Value above (INR, before tax)</label>
            <input type="number" step="1" name="quote_value" class="form-control" value="{{ $s['approval.quote.value'] ?? '' }}">
        </div>
        <div class="col-md-4 form-group">
            <label>First approver <sup>*</sup></label>
            <select name="quote_level1" class="form-control select-picker" data-dropup-auto="false">
                <option value="">--</option>
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(($s['approval.quote.level1'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4 form-group">
            <label>Second approver</label>
            <select name="quote_level2" class="form-control select-picker" data-dropup-auto="false">
                <option value="">-- none</option>
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(($s['approval.quote.level2'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4 form-group">
            <label>Second approval when value above (INR)</label>
            <input type="number" step="1" name="quote_level2_value" class="form-control" value="{{ $s['approval.quote.level2_value'] ?? '' }}">
            <span class="crm-help">Empty = the second approver signs every quote that needs approval.</span>
        </div>
        <div class="col-md-8 form-group">
            <label>The quote preparer sees the margin</label>
            <select name="quote_margin_to_preparer" class="form-control">
                <option value="0" @selected(($s['quote.margin_to_preparer'] ?? '0') !== '1')>No - they enter the estimated cost; the margin shows only to roles with "See cost &amp; margin"</option>
                <option value="1" @selected(($s['quote.margin_to_preparer'] ?? '0') === '1')>Yes - whoever prepares the quote sees its margin too</option>
            </select>
            <span class="crm-help">Which roles always see cost and margin: Roles &amp; Permissions → Sales → "See cost &amp; margin".</span>
        </div>
    </div>

    <div class="crm-section">Purchase orders</div>
    <div class="row">
        <div class="col-md-6 form-group">
            <label>POs are verified by <sup>*</sup></label>
            <select name="po_verify[]" class="form-control select-picker" multiple title="--" data-dropup-auto="false">
                @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(in_array($k, $sel('po.verify.roles'), true))>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">Invoices are raised only against verified POs.</span>
        </div>
    </div>
    <div class="crm-note mb-3">Approvals are given by the people in these roles themselves; an admin does not approve on their behalf.</div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>Save</button></div>
</form>
<script>$(function () { $('#crm-approvals-form .select-picker').selectpicker(); });</script>
