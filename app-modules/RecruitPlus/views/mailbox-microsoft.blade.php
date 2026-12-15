{{-- Careers mailbox on Microsoft 365: the app's details, shown when that type is chosen (Recruitment Settings) --}}
<div class="col-12 mailbox-microsoft {{ $setting->usesMicrosoft() ? '' : 'd-none' }}">
    <div class="row">
        <div class="col-md-4">
            <x-forms.text fieldId="ms_tenant_id" :fieldLabel="__('Tenant ID')" fieldName="ms_tenant_id" :fieldValue="$setting->ms_tenant_id" />
        </div>
        <div class="col-md-4">
            <x-forms.text fieldId="ms_client_id" :fieldLabel="__('Client ID')" fieldName="ms_client_id" :fieldValue="$setting->ms_client_id" />
        </div>
        <div class="col-md-4 form-group my-3">
            <x-forms.label fieldId="ms_client_secret" :fieldLabel="__('Client secret')" />
            <input type="password" class="form-control height-35 f-14" name="ms_client_secret" id="ms_client_secret" autocomplete="new-password"
                   placeholder="{{ $setting->microsoftSecret() ? __('Saved — leave empty to keep it') : __('The Value, not the Secret ID') }}">
            @if ($setting->microsoftSecret())
                <div class="form-check mt-1"><input type="checkbox" class="form-check-input" name="remove_secret" id="remove_secret" value="1">
                    <label class="form-check-label f-12" for="remove_secret">{{ __('Remove the saved secret') }}</label></div>
            @endif
        </div>
    </div>
    <div class="f-13 bg-light rounded p-3">
        <strong>{{ __('For your Microsoft 365 admin:') }}</strong>
        <ol class="mb-0 pl-3" style="list-style: decimal">
            <li style="list-style: decimal">{{ __('In Microsoft Entra → App registrations, register an app for the portal. Copy its Application (client) ID and Directory (tenant) ID here.') }}</li>
            <li style="list-style: decimal">{{ __('Under Certificates & secrets, make a client secret and copy its Value here. Note its end date: the mailbox stops being read when it expires.') }}</li>
            <li style="list-style: decimal">{{ __('In Exchange Online, give the app the role "Application Mail.Read" for this mailbox only. Do not add Mail.Read in Entra as well: that opens every mailbox in the company.') }}</li>
            <li style="list-style: decimal">{{ __('Save, then press Test connection. A new permission can take up to 2 hours to work.') }}</li>
        </ol>
    </div>
</div>
