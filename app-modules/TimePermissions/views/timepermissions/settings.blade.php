{{-- Permission Requests -> Limits (side panel). --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="permission-settings" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Permission limits') }}</h4>
                <div class="p-20">
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="ps-hours">{{ __('Permission hours a month') }}<sup>*</sup></label>
                            <input type="number" id="ps-hours" name="max_hours" class="form-control f-14" min="0.5" max="24" step="0.5" value="{{ rtrim(rtrim(number_format($limits->max_minutes / 60, 2), '0'), '.') }}"></div>
                        <div class="col-md-6 form-group"><label data-label for="ps-times">{{ __('Permissions a month') }}<sup>*</sup></label>
                            <input type="number" id="ps-times" name="max_per_month" class="form-control f-14" min="1" max="31" value="{{ $limits->max_per_month }}"></div>
                    </div>
                    <div class="rc-form-intro mb-0">{{ __('For every employee. Pending and approved requests count; rejected and withdrawn ones do not.') }}</div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="permission-settings-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="permission-settings-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#permission-settings-save').on('click', function () { recruitSubmit('permission-settings', @json(route('time-permissions.settings.save')), 'permission-settings-save'); });
        $('#permission-settings-cancel').on('click', function () { recruitClose(@json(route('time-permissions.index'))); });
    });
</script>
