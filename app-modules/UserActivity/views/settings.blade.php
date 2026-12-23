{{-- HR -> User Activity -> Settings (side panel). --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="user-activity-settings" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('User activity settings') }}</h4>
                <div class="p-20">
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="ua-keep">{{ __('Keep activity for (days)') }}<sup>*</sup></label>
                            <input type="number" id="ua-keep" name="keep_days" class="form-control f-14" min="7" max="1095" value="{{ $settings->keep_days }}"></div>
                        <div class="col-md-6 form-group d-flex align-items-end">
                            <div class="custom-control custom-checkbox mb-2">
                                <input type="checkbox" class="custom-control-input" id="ua-clicks" name="track_clicks" value="1" @checked($settings->track_clicks)>
                                <label class="custom-control-label f-14" for="ua-clicks">{{ __('Record button and link clicks') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="rc-form-intro mb-0">{{ __('Older activity is deleted once a day. Sign-ins, pages, saves, deletes and downloads are always recorded; clicks can be switched off to keep less. What people type is never recorded.') }}</div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="user-activity-settings-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="user-activity-settings-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#user-activity-settings-save').on('click', function () { recruitSubmit('user-activity-settings', @json(route('user-activity.settings.save')), 'user-activity-settings-save'); });
        $('#user-activity-settings-cancel').on('click', function () { recruitClose(@json(route('user-activity.index'))); });
    });
</script>
