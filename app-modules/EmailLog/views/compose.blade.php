{{-- Admin -> Email Log -> Send email / alert (side panel): employees, clients, divisions, other addresses; one email or alert to each. --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="email-log-compose" method="POST" enctype="multipart/form-data">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Send email / alert') }}</h4>
                <div class="p-20">
                    @if (!$sendingOn)
                        <div class="alert alert-warning f-13">{{ __('Email sending is switched off on this server (MAIL_SENDING_ENABLED). Only alerts can be sent until it is switched on.') }}</div>
                    @endif
                    <div class="form-group">
                        <label data-label>{{ __('Send as') }}</label>
                        <div class="d-flex flex-wrap" style="gap: 6px 22px">
                            @foreach (['email' => __('Email only'), 'alert' => __('Alert (bell + mobile app)'), 'both' => __('Email + alert')] as $key => $label)
                                <div class="custom-control custom-radio">
                                    <input type="radio" class="custom-control-input" id="el-channel-{{ $key }}" name="channel" value="{{ $key }}" @checked($channel === $key)>
                                    <label class="custom-control-label f-14" for="el-channel-{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="rc-form-intro el-for-email">{{ __('Each person gets their own email, so nobody sees who else got it. It goes from :v1; answers come to you.', ['v1' => smtp_setting()->mail_from_email ?? config('mail.from.address')]) }}</div>
                    <div class="rc-form-intro el-for-alert">{{ __('An alert shows in the bell at the top of the portal and in the mobile app notices.') }}</div>
                    <div class="row">
                        <div class="col-md-6 form-group"><label data-label for="el-people">{{ __('Employees') }}</label>
                            <select id="el-people" name="people[]" class="form-control select-picker" multiple data-live-search="true" data-size="8" data-actions-box="true"
                                    title="{{ __('Pick employees') }}" data-selected-text-format="count > 3">
                                @foreach ($people as $p)<option value="{{ $p->id }}" data-subtext="{{ $p->code }}" data-tokens="{{ $p->email }} {{ $p->code }}" @selected(in_array($p->id, $picked))>{{ $p->name }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6 form-group"><label data-label for="el-clients">{{ __('Clients') }}</label>
                            <select id="el-clients" name="clients[]" class="form-control select-picker" multiple data-live-search="true" data-size="8" data-actions-box="true"
                                    title="{{ __('Pick clients') }}" data-selected-text-format="count > 3">
                                @foreach ($clients as $c)<option value="{{ $c->id }}" data-subtext="{{ $c->company_name }}" data-tokens="{{ $c->email }} {{ $c->company_name }}" @selected(in_array($c->id, $pickedClients))>{{ $c->name }}</option>@endforeach
                            </select></div>
                        <div class="col-md-12 form-group"><label data-label for="el-divisions">{{ __('Divisions') }}</label>
                            <select id="el-divisions" name="divisions[]" class="form-control select-picker" multiple data-live-search="true" data-size="8"
                                    title="{{ __('Everyone in these divisions') }}" data-selected-text-format="count > 2">
                                @foreach ($divisions as $d)<option value="{{ $d->id }}" @if ($d->depth) data-content="{{ str_repeat('&nbsp;&nbsp;&nbsp;', $d->depth) }}↳ {{ e($d->name) }}" @endif>{{ $d->name }}</option>@endforeach
                            </select>
                            <span class="rc-help">{{ __('A division also covers its sub divisions.') }}</span></div>
                        <div class="col-md-12 form-group el-for-email"><label data-label for="el-emails">{{ __('Other email addresses') }}</label>
                            <textarea id="el-emails" name="emails" class="form-control f-14" rows="2" placeholder="{{ __('Separate with commas or new lines') }}"></textarea></div>
                        <div class="col-md-12 form-group"><label data-label for="el-subject">{{ __('Subject / title') }}<sup>*</sup></label>
                            <input type="text" id="el-subject" name="subject" class="form-control f-14" maxlength="191"></div>
                        <div class="col-md-12 form-group"><label data-label for="el-message">{{ __('Message') }}<sup>*</sup></label>
                            <textarea id="el-message" name="message" class="form-control f-14" rows="9" maxlength="20000"></textarea>
                            <span class="rc-help el-for-email">{{ __('Plain text. The email starts with "Hello <name>!" and ends with the company name.') }}</span></div>
                        <div class="col-md-12 form-group el-for-email"><label data-label for="el-files">{{ __('Attachments') }}</label>
                            <input type="file" id="el-files" name="attachments[]" class="form-control f-14" multiple
                                   accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.gif,.zip">
                            <span class="rc-help">{{ __('Up to 5 files, 10 MB each, 20 MB together. Attachments go with emails only.') }}</span></div>
                    </div>
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="email-log-send" class="mr-3" icon="paper-plane">{{ __('Send') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="email-log-compose-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var $form = $('#email-log-compose');
        $form.find('.select-picker').selectpicker();
        // show only the boxes that matter for the chosen way of sending
        function showFor() {
            var how = $form.find('input[name=channel]:checked').val();
            $form.find('.el-for-email').toggle(how !== 'alert');
            $form.find('.el-for-alert').toggle(how !== 'email');
        }
        $form.find('input[name=channel]').on('change', showFor);
        showFor();
        $('#email-log-send').on('click', function () { recruitSubmit('email-log-compose', @json(route('email-log.send')), 'email-log-send'); });
        $('#email-log-compose-cancel').on('click', function () { recruitClose(@json(route('email-log.index'))); });
    });
</script>
