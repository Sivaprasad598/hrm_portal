{{-- Admin -> Email Log -> Settings (side panel). --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="email-log-settings" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Email log settings') }}</h4>
                <div class="p-20">
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="el-keep">{{ __('Keep emails for (days)') }}<sup>*</sup></label>
                            <input type="number" id="el-keep" name="keep_days" class="form-control f-14" min="7" max="1095" value="{{ $settings->keep_days }}"></div>
                    </div>
                    <div class="rc-form-intro mb-0">{{ __('Older lines are deleted once a day. The emails themselves stay in the Sent Items of the sending mailbox.') }}</div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="email-log-settings-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="email-log-settings-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#email-log-settings-save').on('click', function () { recruitSubmit('email-log-settings', @json(route('email-log.settings.save')), 'email-log-settings-save'); });
        $('#email-log-settings-cancel').on('click', function () { recruitClose(@json(route('email-log.index'))); });
    });
</script>
