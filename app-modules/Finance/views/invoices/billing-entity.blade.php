{{-- A billing company of the group (BillingEntityController): what prints as the supplier on its invoices, and its number series. --}}
@php $e = $entity; $v = fn ($k, $d = '') => $e->$k ?? $d; @endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="be-form" method="POST">
            @if ($e)<input type="hidden" name="_method" value="PUT">@endif
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $e ? __('Billing company') : __('Add a billing company') }}</h4>
                <div class="p-20">
                    <div class="row">
                        <div class="col-md-8"><x-forms.text fieldId="be_name" :fieldLabel="__('Registered name')" fieldName="name" :fieldValue="$v('name')" :fieldRequired="true" /></div>
                        <div class="col-md-4"><x-forms.text fieldId="be_gstin" :fieldLabel="__('GSTIN')" fieldName="gstin" :fieldValue="$v('gstin')" fieldPlaceholder="36AAACA1234A1Z5" /></div>
                        <div class="col-md-6">
                            <x-forms.select fieldId="be_state" :fieldLabel="__('Registered in (state)')" fieldName="state_code" search="true" :fieldRequired="true">
                                <option value="">--</option>
                                @foreach ($states as $code => $name)<option value="{{ $code }}" @selected($v('state_code') === (string) $code)>{{ $code }} · {{ $name }}</option>@endforeach
                            </x-forms.select>
                        </div>
                        <div class="col-md-3"><x-forms.text fieldId="be_prefix" :fieldLabel="__('Number prefix')" fieldName="prefix" :fieldValue="$v('prefix')" :fieldRequired="true" fieldPlaceholder="ACPL-SUK" /></div>
                        <div class="col-md-3"><x-forms.number fieldId="be_digits" :fieldLabel="__('Digits')" fieldName="digits" :fieldValue="$v('digits', 3)" minValue="1" maxValue="6" /></div>
                        <div class="col-md-12"><x-forms.textarea fieldId="be_address" :fieldLabel="__('Address (printed on invoices)')" fieldName="address" :fieldValue="$v('address')" /></div>
                        <div class="col-md-6"><x-forms.text fieldId="be_phone" :fieldLabel="__('Phone')" fieldName="phone" :fieldValue="$v('phone')" /></div>
                        <div class="col-md-6"><x-forms.text fieldId="be_email" :fieldLabel="__('E-mail')" fieldName="email" :fieldValue="$v('email')" /></div>
                        <div class="col-md-6"><x-forms.textarea fieldId="be_bank" :fieldLabel="__('Bank details (printed on invoices)')" fieldName="bank" :fieldValue="$v('bank')" /></div>
                        <div class="col-md-6"><x-forms.textarea fieldId="be_bankf" :fieldLabel="__('Bank details for foreign currency (exports)')" fieldName="bank_foreign" :fieldValue="$v('bank_foreign')" /></div>
                        <div class="col-md-6"><x-forms.text fieldId="be_lut" :fieldLabel="__('LUT reference (exports without GST)')" fieldName="lut" :fieldValue="$v('lut_number')" /></div>
                        <div class="col-md-6"><div class="form-group my-3"><label class="f-14 text-dark-grey mb-12">{{ __('LUT valid until') }}</label>
                            <input type="date" name="lut_until" class="form-control height-35 f-14" value="{{ $e && $e->lut_valid_until ? substr((string) $e->lut_valid_until, 0, 10) : '' }}"></div></div>
                        <div class="col-md-6"><x-forms.text fieldId="be_sign" :fieldLabel="__('Authorised signatory')" fieldName="signatory" :fieldValue="$v('signatory')" :fieldPlaceholder="__('Name')" /></div>
                        <div class="col-md-12"><x-forms.textarea fieldId="be_terms" :fieldLabel="__('Terms (empty: those of Invoice settings)')" fieldName="terms" :fieldValue="$v('terms')" /></div>
                        @if ($e)<div class="col-md-12"><label class="d-flex align-items-center f-14" style="gap: 8px"><input type="checkbox" name="active" value="1" @checked($e->active)> {{ __('In use (switched off: not offered on new invoices)') }}</label></div>@endif
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="save-be" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="cancel-be" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#save-be').on('click', function () { recruitSubmit('be-form', @json($e ? route('finance.billing-entities.update', $e->id) : route('finance.billing-entities.store')), 'save-be'); });
        $('#cancel-be').on('click', function () { recruitClose(@json(route('invoices.index'))); });
        init(RIGHT_MODAL);
    });
</script>
