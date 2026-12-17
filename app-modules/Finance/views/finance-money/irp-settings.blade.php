{{-- The e-invoice portal link of one billing company (IrpController::settingsForm). Secrets are kept encrypted and never shown. --}}
@include('finance-expenses.styles')
@php $r = $irp; @endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="irp-form" method="POST">
            <input type="hidden" name="entity" value="{{ $entity->id ?? '' }}">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('E-invoice portal') }} · {{ $companyName }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('The GST e-invoice API (NIC, or your GSP if it offers the same API). The portal gives the client ID and secret, the API user name and password, and its public key. Try it on the sandbox first.') }}</div>
                    @if ($r && $r->last_error)<div class="alert alert-warning f-13">{{ __('Last answer from the portal:') }} {{ $r->last_error }}</div>@endif
                    <div class="row">
                        <div class="col-md-12"><x-forms.text fieldId="irp_url" :fieldLabel="__('Portal address')" fieldName="base_url" :fieldValue="$r->base_url ?? 'https://einv-apisandbox.nic.in'" :fieldRequired="true" /></div>
                        <div class="col-md-6"><x-forms.text fieldId="irp_cid" :fieldLabel="__('Client ID')" fieldName="client_id" :fieldValue="$r->client_id ?? ''" /></div>
                        <div class="col-md-6"><div class="form-group my-3"><label class="f-14 text-dark-grey mb-12">{{ __('Client secret') }}</label>
                            <input type="password" name="client_secret" class="form-control height-35 f-14" autocomplete="new-password" placeholder="{{ $r && $r->client_secret ? __('Saved — type to replace') : '' }}"></div></div>
                        <div class="col-md-6"><x-forms.text fieldId="irp_user" :fieldLabel="__('API user name')" fieldName="username" :fieldValue="$r->username ?? ''" /></div>
                        <div class="col-md-6"><div class="form-group my-3"><label class="f-14 text-dark-grey mb-12">{{ __('API password') }}</label>
                            <input type="password" name="password" class="form-control height-35 f-14" autocomplete="new-password" placeholder="{{ $r && $r->password ? __('Saved — type to replace') : '' }}"></div></div>
                        <div class="col-md-12"><div class="form-group"><label class="f-14 text-dark-grey">{{ __('Portal public key') }}</label>
                            <textarea name="public_key" rows="4" class="form-control f-12" style="font-family: monospace" placeholder="{{ $r && $r->public_key ? __('Saved — paste to replace') : '-----BEGIN PUBLIC KEY-----' }}"></textarea></div></div>
                        <div class="col-md-12"><label class="d-flex align-items-center f-14" style="gap: 8px"><input type="checkbox" name="enabled" value="1" @checked($r->enabled ?? false)> {{ __('Switched on: the E-invoice panel of an issued invoice gets "Get IRN from the portal"') }}</label></div>
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="irp-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    @if ($r && $r->password)<button type="button" id="irp-test" class="btn btn-secondary mr-3"><i class="fa fa-plug mr-1"></i>{{ __('Test the link') }}</button>@endif
                    <x-forms.button-cancel id="irp-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#irp-save').on('click', function () { recruitSubmit('irp-form', @json(route('finance.irp.settings.save')), 'irp-save'); });
        $('#irp-test').on('click', function () { $.easyAjax({ url: @json(route('finance.irp.test')), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', entity: @json($entity->id ?? '') } }); });
        $('#irp-cancel').on('click', function () { recruitClose(@json(route('invoices.index'))); });
        init(RIGHT_MODAL);
    });
</script>
