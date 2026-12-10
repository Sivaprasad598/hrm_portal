@include('crm::partials.styles')
@php use AppModules\CrmEngage\Services\Empanelments as E; $r = $row; @endphp
{{-- Update the status: each update is a progress entry (date, status, pending with, action taken, next action, remarks). --}}
<div class="crm-panel">
    <div class="crm-panel-head"><h4>Update status</h4><span class="crm-muted">{{ $r->company_name }} · now {{ E::STATUSES[$r->status][0] }}</span></div>
    <form id="eg-emp-status" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.empanelment.status', $r->id) }}', {panel: '{{ route('crm.empanelment.show', $r->id) }}?tab=progress'})">
        @csrf
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="es-status">Status <sup>*</sup></label>
                <select name="status" id="es-status" class="form-control">
                    @foreach (E::STATUSES as $k => [$label])<option value="{{ $k }}" @selected($r->status === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 form-group"><label for="es-pending">Pending with</label><input type="text" name="pending_with" id="es-pending" class="form-control" maxlength="100" placeholder="e.g. Client procurement"></div>
            <div class="col-12 form-group"><label for="es-action">Action taken <sup>*</sup></label><input type="text" name="action_taken" id="es-action" class="form-control" maxlength="500" placeholder="e.g. Uploaded the documents on the portal"></div>
            <div class="col-md-6 form-group es-f" data-for="submitted under_review vendor_id"><label for="es-ref">Reference / acknowledgement no.</label><input type="text" name="reference_no" id="es-ref" class="form-control" maxlength="100" value="{{ $r->reference_no }}"></div>
            <div class="col-md-6 form-group es-f" data-for="vendor_id"><label for="es-vendor">Vendor ID received</label><input type="text" name="vendor_code" id="es-vendor" class="form-control" maxlength="100" value="{{ $r->vendor_code }}"></div>
            <div class="col-md-6 form-group es-f" data-for="vendor_id"><label for="es-approved">Approval date</label><input type="date" name="approved_on" id="es-approved" class="form-control" value="{{ $r->approved_on }}"></div>
            <div class="col-md-6 form-group es-f" data-for="vendor_id"><label for="es-cert">Certificate expiry</label><input type="date" name="certificate_expiry" id="es-cert" class="form-control" value="{{ $r->certificate_expiry }}"></div>
            <div class="col-md-6 form-group es-f" data-for="vendor_id"><label for="es-renew">Renewal due</label><input type="date" name="renewal_due" id="es-renew" class="form-control" value="{{ $r->renewal_due }}"></div>
            <div class="col-12 form-group es-f" data-for="rejected"><label for="es-reject">Rejection reason</label><input type="text" name="rejection_reason" id="es-reject" class="form-control" maxlength="500" value="{{ $r->rejection_reason }}"></div>
            <div class="col-md-8 form-group"><label for="es-next">Next action</label><input type="text" name="next_action" id="es-next" class="form-control" maxlength="191" value="{{ $r->next_action }}"></div>
            <div class="col-md-4 form-group"><label for="es-next-date">Next follow-up</label><input type="date" name="next_action_date" id="es-next-date" class="form-control" value="{{ $r->next_action_date }}"></div>
            <div class="col-12 form-group"><label for="es-remarks">Remarks</label><input type="text" name="remarks" id="es-remarks" class="form-control" maxlength="500"></div>
        </div>
        <div class="crm-actions">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="#" class="btn btn-secondary" onclick="event.preventDefault(); crmReloadPanel('{{ route('crm.empanelment.show', $r->id) }}')">Cancel</a>
        </div>
    </form>
</div>
<script>
    $(function () {
        var paint = function () { var s = $('#es-status').val(); $('.es-f').each(function () { $(this).toggle((' ' + $(this).data('for') + ' ').indexOf(' ' + s + ' ') !== -1); }); };
        $('#es-status').on('change', paint); paint();
    });
</script>
