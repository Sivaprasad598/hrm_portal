<form id="crm-general-form" class="crm-form" style="max-width: 860px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.general') }}')">
    @csrf
    <div class="row">
        <div class="col-md-6 form-group">
            <label for="default_currency">Default currency</label>
            <select name="default_currency" id="default_currency" class="form-control select-picker">
                @foreach ($currencies as $k => $v)<option value="{{ $k }}" @selected(($settings['default_currency'] ?? 'INR') === $k)>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">For new records when the account has none.</span>
        </div>
        <div class="col-md-6 form-group">
            <label for="fit_threshold">Lead fit score needed to qualify (0-100)</label>
            <input type="number" min="0" max="100" name="fit_threshold" id="fit_threshold" class="form-control" value="{{ $settings['fit_threshold'] ?? 60 }}">
            <span class="crm-help">A Sales Manager can still qualify below it, with a reason.</span>
        </div>
        <div class="col-md-4 form-group">
            <label for="lead_accept_sla_days">Days for Sales to accept a lead</label>
            <input type="number" min="1" max="30" name="lead_accept_sla_days" id="lead_accept_sla_days" class="form-control" value="{{ $settings['lead_accept_sla_days'] ?? 2 }}">
            <span class="crm-help">Working days; then the Sales Manager is told.</span>
        </div>
        <div class="col-md-4 form-group">
            <label for="followup_stale_days">Follow-up overdue: stale after (days)</label>
            <input type="number" min="1" max="60" name="followup_stale_days" id="followup_stale_days" class="form-control" value="{{ $settings['followup_stale_days'] ?? 3 }}">
        </div>
        <div class="col-md-4 form-group">
            <label for="deal_stale_days">Opportunity without activity: stale after (days)</label>
            <input type="number" min="1" max="180" name="deal_stale_days" id="deal_stale_days" class="form-control" value="{{ $settings['deal_stale_days'] ?? 14 }}">
        </div>
        <div class="col-md-4 form-group">
            <label for="file_max_mb">Largest file (MB)</label>
            <input type="number" min="1" max="50" name="file_max_mb" id="file_max_mb" class="form-control" value="{{ $settings['file_max_mb'] ?? 15 }}">
            <span class="crm-help">The server's own upload limit also applies.</span>
        </div>
    </div>
    <div class="crm-note mb-3">Financial year: April to March. Numbers and yearly counts follow it.</div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>Save</button></div>
</form>
<script>$(function () { $('#crm-general-form .select-picker').selectpicker(); });</script>
