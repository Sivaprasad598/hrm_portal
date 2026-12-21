{{-- Employees / Joining Forms -> Send Joining Form --}}
@include('crm::partials.styles')
<div class="row">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded rc-form">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Send Joining Form') }}</h4>
            <x-form id="jf-form">
                @if ($candidate)<input type="hidden" name="candidate_id" value="{{ $candidate->id }}">@endif
                <div class="p-20" id="jf-fields">
                    <div class="rc-form-intro">{{ __('First create the link. You can then copy it, or have it emailed. The new employee fills in their details and attaches their documents. You check them, add the official details and approve.') }}</div>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="jf-name">{{ __('Full name') }} <sup class="text-danger">*</sup></label>
                            <input type="text" id="jf-name" name="name" class="form-control f-14" maxlength="150" value="{{ $candidate?->name }}">
                        </div>
                        <div class="col-md-6 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="jf-email">{{ __('Personal email') }} <sup class="text-danger">*</sup></label>
                            <input type="email" id="jf-email" name="email" class="form-control f-14" maxlength="191" value="{{ $candidate?->email }}" placeholder="name@example.com">
                        </div>
                        <div class="col-12 form-group">
                            <label class="f-14 text-dark-grey mb-1" for="jf-message">{{ __('Message in the email') }}</label>
                            <textarea id="jf-message" name="message" class="form-control f-14" rows="3" maxlength="1000"></textarea>
                            <span class="rc-help">{{ __('Used only if you email the link. The link works for :n days.', ['n' => \AppModules\JoiningForms\Services\JoiningForms::DAYS]) }}</span>
                        </div>
                    </div>
                </div>
                <div class="p-20 d-none" id="jf-result" role="status"></div>
                <x-form-actions>
                    <button type="button" class="btn-primary rounded f-14 p-2 mr-3" id="jf-send"><i class="fa fa-link mr-1"></i>{{ __('Create link') }}</button>
                    <x-forms.button-secondary id="jf-close">{{ __('Close') }}</x-forms.button-secondary>
                </x-form-actions>
            </x-form>
        </div>
    </div>
</div>
@include('recruitment.partials.submit-js')
@include('recruitplus::form-links.copy-js')
@include('joiningforms::email-js')
<script>
    $(function () {
        var made = false;
        $('#jf-send').on('click', function () {
            $.easyAjax({
                url: @js(route('joining-forms.store')), container: '#jf-form', type: 'POST', blockUI: true, disableButton: true,
                buttonSelector: '#jf-send', data: $('#jf-form').serialize(),
                success: function (r) {
                    if (r.status !== 'success') { return; }
                    made = true;
                    $('#jf-fields, #jf-send').addClass('d-none');
                    $('#jf-result').html(r.html).removeClass('d-none');
                }
            });
        });
        $('#jf-result').on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        $('#jf-result').on('click', '[data-jf-email]', function () { joiningEmail(this, '#jf-result'); });
        $('#jf-close').on('click', function () {
            if (made) { PageSwap.reload(); } else { recruitClose(@js(route('joining-forms.index'))); }
        });
    });
</script>
