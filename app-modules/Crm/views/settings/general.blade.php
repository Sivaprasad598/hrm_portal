<form id="crm-general-form" class="crm-form" style="max-width: 860px" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.general') }}')">
    @csrf
    <div class="row">
        <div class="col-md-6 form-group">
            <label for="default_currency">{{ __('Default currency') }}</label>
            <select name="default_currency" id="default_currency" class="form-control select-picker">
                @foreach ($currencies as $k => $v)<option value="{{ $k }}" @selected(($settings['default_currency'] ?? 'INR') === $k)>{{ $v }}</option>@endforeach
            </select>
            <span class="crm-help">{{ __('For new records when the account has none.') }}</span>
        </div>
        <div class="col-md-6 form-group">
            <label for="fit_threshold">{{ __('Lead fit score needed to qualify (0-100)') }}</label>
            <input type="number" min="0" max="100" name="fit_threshold" id="fit_threshold" class="form-control" value="{{ $settings['fit_threshold'] ?? 60 }}">
            <span class="crm-help">{{ __('A Sales Manager can still qualify below it, with a reason.') }}</span>
        </div>
        <div class="col-md-4 form-group">
            <label for="lead_accept_sla_days">{{ __('Days for Sales to accept a lead') }}</label>
            <input type="number" min="1" max="30" name="lead_accept_sla_days" id="lead_accept_sla_days" class="form-control" value="{{ $settings['lead_accept_sla_days'] ?? 2 }}">
            <span class="crm-help">{{ __('Working days; then the Sales Manager is told.') }}</span>
        </div>
        <div class="col-md-4 form-group">
            <label for="followup_stale_days">{{ __('Follow-up overdue: stale after (days)') }}</label>
            <input type="number" min="1" max="60" name="followup_stale_days" id="followup_stale_days" class="form-control" value="{{ $settings['followup_stale_days'] ?? 3 }}">
        </div>
        <div class="col-md-4 form-group">
            <label for="deal_stale_days">{{ __('Opportunity without activity: stale after (days)') }}</label>
            <input type="number" min="1" max="180" name="deal_stale_days" id="deal_stale_days" class="form-control" value="{{ $settings['opportunity.stale_days'] ?? 14 }}">
        </div>
        <div class="col-md-4 form-group">
            <label for="file_max_mb">{{ __('Largest file (MB)') }}</label>
            <input type="number" min="1" max="50" name="file_max_mb" id="file_max_mb" class="form-control" value="{{ $settings['file_max_mb'] ?? 15 }}">
            <span class="crm-help">{{ __('The server\'s own upload limit also applies.') }}</span>
        </div>
        <div class="col-md-8 form-group">
            <label class="d-flex align-items-center mt-md-4" style="gap: 8px"><input type="checkbox" name="reminders_email" value="1" style="width: 18px; height: 18px; flex-shrink: 0" @checked(($settings['reminders.email'] ?? '0') === '1')> {{ __('Send the daily reminders by e-mail too') }}</label>
            <span class="crm-help">{{ __('Follow-ups due, tender deadlines, renewals, expiring documents, late projects and invoices. They always come in the bell.') }}</span>
        </div>
    </div>
    @php use AppModules\Crm\Support\Limits; @endphp
    <div class="crm-section">{{ __('Calendar sync') }}</div>
    <div class="row">
        <div class="col-md-4 form-group">
            <label for="cal_provider">{{ __('Calendars of') }}</label>
            <select name="cal_provider" id="cal_provider" class="form-control" onchange="$('#cal-google').toggle(this.value === 'google')">
                <option value="microsoft" @selected(($settings['cal.provider'] ?? 'microsoft') !== 'google')>Microsoft 365 (Outlook)</option>
                <option value="google" @selected(($settings['cal.provider'] ?? '') === 'google')>Google Workspace</option>
            </select>
        </div>
        <div class="col-md-8 form-group" id="cal-google" @if (($settings['cal.provider'] ?? '') !== 'google') style="display: none" @endif>
            <label for="cal_google_key">{{ __('Google service account key (JSON)') }}</label>
            <textarea name="cal_google_key" id="cal_google_key" rows="2" class="form-control f-12" style="font-family: monospace" placeholder="{{ !empty($settings['cal.google_key']) ? __('Saved — paste to replace') : '{ \"type\": \"service_account\", ... }' }}"></textarea>
            <span class="crm-help">{{ __('Your Google Workspace admin makes a service account, allows it domain-wide for the scope https://www.googleapis.com/auth/calendar, and gives its key file.') }}</span>
        </div>
        <div class="col-md-6 form-group">
            <label class="d-flex align-items-center" style="gap: 8px"><input type="checkbox" name="cal_push" value="1" style="width: 18px; height: 18px; flex-shrink: 0" @checked(($settings['cal.push'] ?? '0') === '1')> {{ __('Put CRM meetings on the staff\'s calendars') }}</label>
            <span class="crm-help">{{ __('The organiser and the staff invited; moved and removed with the meeting. Clients get no invitation from it.') }}</span>
        </div>
        <div class="col-md-6 form-group">
            <label class="d-flex align-items-center" style="gap: 8px"><input type="checkbox" name="cal_pull" value="1" style="width: 18px; height: 18px; flex-shrink: 0" @checked(($settings['cal.pull'] ?? '0') === '1')> {{ __('Log calendar meetings with clients and leads as activities') }}</label>
            <span class="crm-help">{{ __('Meetings of the sales staff with someone from a client or a lead, once they are over.') }}</span>
        </div>
        <div class="col-12 mb-2"><button type="button" class="btn btn-secondary btn-sm" id="crm-cal-check"><i class="fa fa-plug mr-1"></i>{{ __('Check my calendar (read only)') }}</button>
            <script>$(function () { $('#crm-cal-check').on('click', function () { $.easyAjax({ url: @json(route('crm.settings.check', 'calendar')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { Swal.fire({ icon: 'success', text: r.message }); } } }); }); });</script></div>
        <div class="col-12"><span class="crm-help d-block mb-3">{{ __('Microsoft 365: uses the app of CRM Settings → AI helpers, which also needs the Calendars.ReadWrite permission. Runs every 5 minutes on the server.') }}@if (!empty($settings['cal.last_error'])) <span class="text-danger">{{ __('Last problem:') }} {{ $settings['cal.last_error'] }}</span>@endif</span></div>
    </div>
    <div class="crm-section">{{ __('Probability of each stage (%)') }}</div>
    <div class="row">
        @foreach (Limits::STAGES as $key => [$label, $min, $max, $default])
            <div class="col-md-3 col-6 form-group">
                <label for="{{ Limits::field($key) }}">{{ __t($label) }}</label>
                <input type="number" min="{{ $min }}" max="{{ $max }}" name="{{ Limits::field($key) }}" id="{{ Limits::field($key) }}" class="form-control" value="{{ $settings[$key] ?? $default }}">
            </div>
        @endforeach
        <div class="col-12"><span class="crm-help d-block mb-3">{{ __('Used when a deal enters the stage; deals already there keep theirs. Closed Won is 100%, Closed Lost 0%.') }}</span></div>
    </div>
    <div class="crm-section">{{ __('Reminders and account status') }}</div>
    <div class="row">
        @foreach (Limits::DAYS as $key => [$label, $min, $max, $default])
            <div class="col-md-6 form-group">
                <label for="{{ Limits::field($key) }}">{{ __t($label) }}</label>
                <input type="number" min="{{ $min }}" max="{{ $max }}" name="{{ Limits::field($key) }}" id="{{ Limits::field($key) }}" class="form-control" value="{{ $settings[$key] ?? $default }}">
            </div>
        @endforeach
    </div>
    <div class="crm-note mb-3">{{ __('Financial year: April to March. Numbers and yearly counts follow it.') }}</div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
</form>
<script>$(function () { $('#crm-general-form .select-picker').selectpicker(); });</script>
