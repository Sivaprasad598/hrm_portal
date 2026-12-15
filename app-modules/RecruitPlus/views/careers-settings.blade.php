{{-- Recruitment Settings -> Careers Page (CareersSettingController) --}}
<div class="bg-white rounded border mb-4" id="careers-page">
    <div class="p-20 border-bottom-grey d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <h5 class="f-16 font-weight-600 mb-1"><i class="fa fa-bullhorn mr-1"></i>{{ __('Careers Page') }}</h5>
            <p class="f-13 text-dark-grey mb-0">{{ __('A public web page with the open positions, each with its own link and an application form. Applications come in like the ones from the website.') }}</p>
        </div>
        <span class="badge badge-{{ $setting->careers_enabled ? 'success' : 'secondary' }}">{{ $setting->careers_enabled ? __('On') : __('Off') }}</span>
    </div>
    <x-form id="careers-form">
        <div class="p-20">
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" name="careers_enabled" id="careers_enabled" value="1" @checked($setting->careers_enabled)>
                <label class="form-check-label f-14" for="careers_enabled">{{ __('Show the careers page to everyone') }}</label>
            </div>
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" name="careers_show_salary" id="careers_show_salary" value="1" @checked($setting->careers_show_salary)>
                <label class="form-check-label f-14" for="careers_show_salary">{{ __('Show the salary of each position') }}</label>
            </div>
            <label class="f-14 text-dark-grey" for="careers_intro">{{ __('Text at the top of the page') }}</label>
            <textarea class="form-control f-14" rows="3" name="careers_intro" id="careers_intro" maxlength="3000">{{ $setting->careers_intro }}</textarea>
            @if ($setting->careers_enabled)
                <p class="f-13 mt-3 mb-1">{{ __('Page:') }} <a href="{{ route('careers.index') }}" target="_blank" rel="noopener">{{ route('careers.index') }}</a></p>
                <p class="f-13 mb-0">{{ __('Job feed (XML) for job sites that ask for one:') }} <a href="{{ route('careers.feed') }}" target="_blank" rel="noopener">{{ route('careers.feed') }}</a></p>
            @endif
        </div>
        <x-form-actions>
            <x-forms.button-primary id="save-careers" icon="check">{{ __('Save') }}</x-forms.button-primary>
        </x-form-actions>
    </x-form>
</div>
@push('scripts')
    <script>
        $(function () {
            $('#save-careers').on('click', function () {
                $.easyAjax({
                    url: '{{ route('recruitment.careers-page.save') }}', container: '#careers-form', type: 'POST', blockUI: true,
                    disableButton: true, buttonSelector: '#save-careers', data: $('#careers-form').serialize(),
                    success: function (response) { if (response.status === 'success') { PageSwap.reload(); } }
                });
            });
        });
    </script>
@endpush
