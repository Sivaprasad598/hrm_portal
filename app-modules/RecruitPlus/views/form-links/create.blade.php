{{-- Resumes / Form Links -> Send Form Link (FormLinkController) --}}
<div class="row">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded rc-form" id="fl-box">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Send Form Link') }}</h4>
            <x-form id="fl-form">
                <div class="p-20" id="fl-fields">
                    <div class="rc-form-intro">{{ __('Each person gets an email with their own link. They fill in their details and attach their resume, and then appear under Resumes and Applicants.') }}</div>
                    <div class="row">
                        <div class="col-12 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="fl-emails">{{ __('app.email') }} <sup class="text-danger">*</sup></label>
                            <textarea id="fl-emails" name="emails" class="form-control f-14" rows="2" maxlength="5000" placeholder="name@example.com"></textarea>
                            <span class="rc-help">{{ __('Several emails: one per line or with commas, up to :n.', ['n' => \AppModules\RecruitPlus\Http\Controllers\FormLinkController::MAX]) }}</span>
                        </div>
                        <div class="col-md-6 form-group" id="fl-name-box">
                            <label class="f-14 text-dark-grey mb-1" for="fl-name">{{ __('Name') }}</label>
                            <input type="text" id="fl-name" name="name" class="form-control f-14" maxlength="150">
                        </div>
                        @if (\AppModules\WhatsappLeads\Services\PortalMessages::settings()['formlink']['on'])
                        <div class="col-md-6 form-group" id="fl-mobile-box">
                            <label class="f-14 text-dark-grey mb-1" for="fl-mobile">{{ __('Mobile') }}</label>
                            <input type="tel" id="fl-mobile" name="mobile" class="form-control f-14" maxlength="30">
                            <span class="rc-help">{{ __('For the link on WhatsApp, when that is switched on.') }}</span>
                        </div>
                        @endif
                        <div class="col-md-6 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="fl-position">{{ __('Position') }}</label>
                            <select id="fl-position" name="job_position_id" class="form-control height-35 f-14">
                                <option value="">{{ __('No position yet') }}</option>
                                @foreach ($positions as $position)
                                    <option value="{{ $position->id }}">{{ $position->title }} ({{ $position->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="fl-days">{{ __('Link works for') }}</label>
                            <select id="fl-days" name="days" class="form-control height-35 f-14">
                                @foreach (\AppModules\RecruitPlus\Services\FormLinks::DAYS as $days)
                                    <option value="{{ $days }}" @selected($days === 7)>{{ __(':n days', ['n' => $days]) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="fl-message">{{ __('Message in the email') }}</label>
                            <textarea id="fl-message" name="message" class="form-control f-14" rows="3" maxlength="1000"></textarea>
                        </div>
                    </div>
                </div>
                <div class="p-20 d-none" id="fl-result" role="status"></div>
                <x-form-actions>
                    <button type="button" class="btn-primary rounded f-14 p-2 mr-3" id="fl-send"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send') }}</button>
                    <x-forms.button-secondary id="fl-close">{{ __('Close') }}</x-forms.button-secondary>
                </x-form-actions>
            </x-form>
        </div>
    </div>
</div>
@include('recruitment.partials.submit-js')
@include('recruitplus::form-links.copy-js')
<script>
    $(function () {
        var sent = false;
        // A name and a number go with one email only
        $('#fl-emails').on('input', function () {
            $('#fl-name-box, #fl-mobile-box').toggleClass('d-none', $.trim(this.value).split(/[\s,;]+/).filter(Boolean).length > 1);
        });
        $('#fl-send').on('click', function () {
            $.easyAjax({
                url: '{{ route('recruitment.form-links.store') }}', container: '#fl-form', type: 'POST', blockUI: true, disableButton: true,
                buttonSelector: '#fl-send', data: $('#fl-form').serialize(),
                success: function (r) {
                    if (r.status !== 'success') { return; }
                    sent = true;
                    $('#fl-fields, #fl-send').addClass('d-none');
                    $('#fl-result').html(r.html).removeClass('d-none');
                }
            });
        });
        $('#fl-result').on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        $('#fl-close').on('click', function () {
            if (sent) { PageSwap.reload(); } else { recruitClose('{{ route('recruitment.form-links') }}'); }
        });
        if (typeof init === 'function') { init(RIGHT_MODAL); }
    });
</script>
