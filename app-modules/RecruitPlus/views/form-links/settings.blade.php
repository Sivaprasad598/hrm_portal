{{-- Recruitment Settings -> HR Mailbox for Candidate Emails (FormLinkController::saveMailbox) --}}
<div class="bg-white rounded border mb-4" id="form-link-mailbox">
    <div class="p-20 border-bottom-grey d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <h5 class="f-16 font-weight-600 mb-1"><i class="fa fa-paper-plane mr-1"></i>{{ __('HR Mailbox for Candidate Emails') }}</h5>
            <p class="f-13 text-dark-grey mb-0">{{ __('Form links, interview emails and offers go to candidates from this Microsoft 365 mailbox, and answers come back to it. When this is off, the portal\'s own email is used.') }}</p>
        </div>
        <span class="badge badge-{{ $setting->ms_send_enabled ? 'success' : 'secondary' }}">{{ $setting->ms_send_enabled ? __('On') : __('Off') }}</span>
    </div>
    <x-form id="fl-mailbox-form">
        <div class="p-20">
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" name="ms_send_enabled" id="ms_send_enabled" value="1" @checked($setting->ms_send_enabled)>
                <label class="form-check-label f-14" for="ms_send_enabled">{{ __('Send from a Microsoft 365 mailbox') }}</label>
            </div>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label class="f-14 text-dark-grey mb-1" for="ms_send_from">{{ __('Mailbox address') }}</label>
                    <input type="email" class="form-control height-35 f-14" name="ms_send_from" id="ms_send_from" maxlength="191" value="{{ $setting->ms_send_from }}" placeholder="hr@example.com">
                </div>
                @if ($setting->usesMicrosoft())
                    <div class="col-12 f-13 text-dark-grey mb-3">{{ __('Uses the tenant ID, client ID and client secret entered for the careers mailbox above.') }}</div>
                @else
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="fl_tenant">{{ __('Tenant ID') }}</label>
                        <input type="text" class="form-control height-35 f-14" name="ms_tenant_id" id="fl_tenant" maxlength="100" value="{{ $setting->ms_tenant_id }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="fl_client">{{ __('Client ID') }}</label>
                        <input type="text" class="form-control height-35 f-14" name="ms_client_id" id="fl_client" maxlength="100" value="{{ $setting->ms_client_id }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="fl_secret">{{ __('Client secret') }}</label>
                        <input type="password" class="form-control height-35 f-14" name="ms_client_secret" id="fl_secret" autocomplete="new-password"
                               placeholder="{{ $setting->microsoftSecret() ? __('Saved — leave empty to keep it') : __('The Value, not the Secret ID') }}">
                    </div>
                @endif
            </div>
            <div class="f-13 bg-light rounded p-3">
                <strong>{{ __('For your Microsoft 365 admin:') }}</strong>
                <ol class="mb-0 pl-3" style="list-style: decimal">
                    <li style="list-style: decimal">{{ __('In Microsoft Entra → App registrations, register an app for the portal (or use the one for the careers mailbox) and copy its IDs and client secret here.') }}</li>
                    <li style="list-style: decimal">{{ __('In Exchange Online, give the app the role "Application Mail.Send" for this mailbox only. Do not add Mail.Send in Entra as well: that lets it send as anyone in the company.') }}</li>
                    <li style="list-style: decimal">{{ __('Save, then press Send a test email. A new permission can take up to 2 hours to work.') }}</li>
                </ol>
            </div>
        </div>
        <x-form-actions>
            <x-forms.button-primary id="fl-mailbox-save" icon="check">{{ __('Save') }}</x-forms.button-primary>
            @if ($setting->ms_send_from && $setting->microsoftSecret())
                <x-forms.button-secondary id="fl-mailbox-test" class="ml-3">{{ __('Send a test email') }}</x-forms.button-secondary>
            @endif
        </x-form-actions>
    </x-form>
</div>
@push('scripts')
    <script>
        $(function () {
            $('#fl-mailbox-save').on('click', function () {
                $.easyAjax({
                    url: '{{ route('recruitment.form-links.mailbox') }}', container: '#fl-mailbox-form', type: 'POST', blockUI: true,
                    disableButton: true, buttonSelector: '#fl-mailbox-save', data: $('#fl-mailbox-form').serialize(),
                    success: function (response) { if (response.status === 'success') { PageSwap.reload(); } }
                });
            });
            $('#fl-mailbox-test').on('click', function () {
                $.easyAjax({ url: '{{ route('recruitment.form-links.mailbox-test') }}', container: '#fl-mailbox-form', type: 'POST', blockUI: true,
                    disableButton: true, buttonSelector: '#fl-mailbox-test', data: { _token: '{{ csrf_token() }}' } });
            });
        });
    </script>
@endpush
