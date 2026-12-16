@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmai::styles')
{{-- CRM Settings -> AI helpers: which helpers may use AI, each person's daily limit, and the last 30 days of use. --}}
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="mr-auto">
                <h5><i class="fa fa-magic cai-spark mr-1"></i>{{ __('AI helpers') }}</h5>
                <p>{{ __('AI fills forms, tidies notes, writes messages and briefs. People always check before anything is saved or sent. Without AI each helper still works the plain way.') }}</p>
            </div>
            <a href="{{ route('crm.settings.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('CRM Settings') }}</a>
        </div>
        <div class="crm-card-body">
            <div class="crm-note mb-3">
                @if ($ready)
                    <i class="fa fa-info-circle mr-1"></i>{{ __($ready) }}
                @else
                    <i class="fa fa-check-circle text-success mr-1"></i>{{ __('AI is on') }}: <b>{{ ucfirst($aiSetting->provider) }}</b> · {{ $aiSetting->modelFor($aiSetting->provider) }}
                @endif
                @if (Route::has('ai-settings.index'))
                    <a href="{{ route('ai-settings.index') }}" class="ml-2">{{ __('AI Settings') }}</a>
                @endif
            </div>

            <form id="cai-settings" class="crm-form" onsubmit="event.preventDefault(); caiSaveSettings(this)">
                @csrf
                <div class="table-responsive">
                    <table class="crm-table">
                        <thead><tr><th>{{ __('Helper') }}</th><th>{{ __('Use AI') }}</th><th class="text-right">{{ __('Uses (30 days)') }}</th><th class="text-right">{{ __('Failed') }}</th><th class="text-right">{{ __('Tokens') }}</th></tr></thead>
                        <tbody>
                            @foreach (\AppModules\CrmAi\Services\Ai::HELPERS as $k => [$label, $desc])
                                @php $u = $byHelper[$k] ?? null; @endphp
                                <tr>
                                    <td><b>{{ __($label) }}</b><div class="crm-muted f-12">{{ __($desc) }}</div></td>
                                    <td>
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="cai-on-{{ $k }}" name="on_{{ $k }}" value="1" @checked($on[$k])>
                                            <label class="custom-control-label" for="cai-on-{{ $k }}"></label>
                                        </div>
                                    </td>
                                    <td class="text-right">{{ $u->n ?? 0 }}</td>
                                    <td class="text-right">{{ $u->failed ?? 0 }}</td>
                                    <td class="text-right text-nowrap">{{ $u ? number_format((int) $u->tin + (int) $u->tout) : 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="row mt-3">
                    <div class="col-md-4 form-group">
                        <label for="cai-limit">{{ __('AI uses per person per day') }}</label>
                        <input type="number" min="0" max="1000" class="form-control" id="cai-limit" name="daily_limit" value="{{ $limit }}">
                        <small class="crm-muted">{{ __('After this the helpers work without AI until tomorrow. 0 = no AI.') }}</small>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="cai-nmax">{{ __('Next steps worded by AI each night') }}</label>
                        <input type="number" min="0" max="200" class="form-control" id="cai-nmax" name="nightly_max" value="{{ $nightlyMax }}">
                        <small class="crm-muted">{{ __('The biggest leads and deals first; the rest get the plain step.') }}</small>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="cai-stale">{{ __('Suggest a push after no contact for (days)') }}</label>
                        <input type="number" min="3" max="90" class="form-control" id="cai-stale" name="stale_days" value="{{ $staleDays }}">
                    </div>
                    <div class="col-12 form-group">
                        <label for="cai-profile">{{ __('Company profile for bid / no-bid help') }}</label>
                        <textarea class="form-control" id="cai-profile" name="company_profile" rows="4" maxlength="4000" placeholder="{{ __('Turnover of the last 3 years, similar works done (value, client, year), certifications (ISO, CMMI), people, offices...') }}">{{ $profile }}</textarea>
                        <small class="crm-muted">{{ __('AI compares the tender\'s eligibility with this. Leave out anything confidential you do not want sent to the AI provider.') }}</small>
                    </div>
                </div>

                <h6 class="f-14 f-w-500 mt-3">{{ __('Enquiry mailbox') }}</h6>
                <p class="crm-muted f-13">{{ __('The sales mailbox (e.g. sales@ or info@) is read every 15 minutes; each enquiry waits on the AI desk with the lead details found. The mailbox is only read: nothing is marked read, moved or deleted.') }}</p>
                <div class="row">
                    <div class="col-12 form-group mb-2">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="cai-mail-on" name="mail_on" value="1" @checked($mail['on'])>
                            <label class="custom-control-label" for="cai-mail-on">{{ __('Read the enquiry mailbox') }}</label>
                        </div>
                    </div>
                    <div class="col-md-4 form-group"><label for="cai-mpr">{{ __('Mailbox type') }}</label>
                        <select class="form-control" id="cai-mpr" name="mail_provider">@foreach (\App\Models\RecruitSetting::MAIL_PROVIDERS as $k => $v)<option value="{{ $k }}" @selected($mailMs['on'] === ($k === 'microsoft'))>{{ __t($v) }}</option>@endforeach</select></div>
                    <div class="col-md-4 form-group cai-imap {{ $mailMs['on'] ? 'd-none' : '' }}"><label for="cai-mh">{{ __('IMAP server') }}</label><input type="text" class="form-control" id="cai-mh" name="mail_host" maxlength="191" value="{{ $mail['host'] }}" placeholder="imap.gmail.com"></div>
                    <div class="col-md-2 col-6 form-group cai-imap {{ $mailMs['on'] ? 'd-none' : '' }}"><label for="cai-mp">{{ __('Port') }}</label><input type="number" class="form-control" id="cai-mp" name="mail_port" value="{{ $mail['port'] }}"></div>
                    <div class="col-md-2 col-6 form-group cai-imap {{ $mailMs['on'] ? 'd-none' : '' }}"><label for="cai-me">{{ __('Security') }}</label>
                        <select class="form-control" id="cai-me" name="mail_encryption">@foreach (['ssl' => 'SSL', 'tls' => 'TLS', 'starttls' => 'STARTTLS', 'notls' => __('None')] as $k => $v)<option value="{{ $k }}" @selected($mail['encryption'] === $k)>{{ __t($v) }}</option>@endforeach</select></div>
                    <div class="col-md-4 form-group"><label for="cai-mf">{{ __('Folder') }}</label><input type="text" class="form-control" id="cai-mf" name="mail_folder" maxlength="120" value="{{ $mail['folder'] }}"></div>
                    <div class="col-md-4 form-group"><label for="cai-mu">{{ __('Mailbox (user name)') }}</label><input type="text" class="form-control" id="cai-mu" name="mail_username" maxlength="191" value="{{ $mail['username'] }}" autocomplete="off"></div>
                    <div class="col-md-4 form-group cai-ms {{ $mailMs['on'] ? '' : 'd-none' }}"><label for="cai-mt">{{ __('Tenant ID') }}</label><input type="text" class="form-control" id="cai-mt" name="mail_ms_tenant" maxlength="100" value="{{ $mailMs['tenant'] }}" autocomplete="off"></div>
                    <div class="col-md-4 form-group cai-ms {{ $mailMs['on'] ? '' : 'd-none' }}"><label for="cai-mc">{{ __('Client ID') }}</label><input type="text" class="form-control" id="cai-mc" name="mail_ms_client" maxlength="100" value="{{ $mailMs['client'] }}" autocomplete="off"></div>
                    <div class="col-md-4 form-group cai-ms {{ $mailMs['on'] ? '' : 'd-none' }}"><label for="cai-ms-s">{{ __('Client secret') }}</label><input type="password" class="form-control" id="cai-ms-s" name="mail_ms_secret" maxlength="500" autocomplete="new-password" placeholder="{{ $mailMs['has_secret'] ? __('Saved - leave empty to keep') : __('The Value, not the Secret ID') }}"></div>
                    <div class="col-12 crm-muted f-13 mb-3 cai-ms {{ $mailMs['on'] ? '' : 'd-none' }}">{{ __('Your Microsoft 365 admin gives these three. The app also needs the role "Application Mail.Read" in Exchange Online, for this mailbox only.') }}</div>
                    <div class="col-md-4 form-group cai-imap {{ $mailMs['on'] ? 'd-none' : '' }}"><label for="cai-mpw">{{ __('Password / app password') }}</label><input type="password" class="form-control" id="cai-mpw" name="mail_password" maxlength="191" autocomplete="new-password" placeholder="{{ $mail['has_password'] ? __('Saved - leave empty to keep') : '' }}"></div>
                    <div class="col-md-4 form-group"><label for="cai-ml">{{ __('First read goes back (days)') }}</label><input type="number" min="1" max="30" class="form-control" id="cai-ml" name="mail_lookback" value="{{ $mail['lookback'] }}"></div>
                    <div class="col-12 form-group"><label for="cai-mi">{{ __('Never treat as enquiries (comma list of addresses or domains)') }}</label><input type="text" class="form-control" id="cai-mi" name="mail_ignore" maxlength="1000" value="{{ $mail['ignore'] }}" placeholder="{{ __('e.g. our own domain, suppliers') }}"></div>
                </div>
                <h6 class="f-14 f-w-500 mt-3">{{ __('Client e-mails') }}</h6>
                <p class="crm-muted f-13">{{ __('Saves e-mails from and to known leads and clients on their activities, every 15 minutes, from the mailbox above. Everyone who can open the lead can read them. Other e-mails are not kept, and no AI is used.') }}</p>
                <div class="row">
                    <div class="col-12 form-group mb-2">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="cai-ml-on" name="mail_log_on" value="1" @checked($mailLog['on'])>
                            <label class="custom-control-label" for="cai-ml-on">{{ __('Save client e-mails on the lead') }}</label>
                        </div>
                    </div>
                    <div class="col-md-4 form-group"><label for="cai-ml-s">{{ __('Folder of sent e-mails') }}</label><input type="text" class="form-control" id="cai-ml-s" name="mail_log_sent" maxlength="120" value="{{ $mailLog['sent'] }}" placeholder="{{ __('e.g. Sent Items, Sent, [Gmail]/Sent Mail') }}">
                        <small class="crm-muted cai-imap {{ $mailMs['on'] ? 'd-none' : '' }}">{{ __('Empty = only received e-mails are saved.') }}</small></div>
                    <div class="col-md-8 form-group cai-ms {{ $mailMs['on'] ? '' : 'd-none' }}"><label for="cai-ml-m">{{ __('Salespeople\'s own mailboxes (comma list)') }}</label><input type="text" class="form-control" id="cai-ml-m" name="mail_log_more" maxlength="3000" value="{{ implode(', ', $mailLog['more']) }}">
                        <small class="crm-muted">{{ __('The Microsoft 365 admin must allow the app to read each of them (Application Mail.Read).') }}</small></div>
                </div>
                @if ($mailLog['last_result'])<p class="crm-muted f-12">{{ __('Last read:') }} {{ $mailLog['last_result'] }}</p>@endif
                @if ($mail['last_result'])<p class="crm-muted f-12">{{ __('Last read:') }} {{ $mail['last_result'] }}</p>@endif
                <div class="crm-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
                    @if ($mailLog['on'])
                        <button type="button" class="btn btn-secondary" id="cai-mail-log"><i class="fa fa-sync mr-1"></i>{{ __('Save client e-mails now') }}</button>
                    @endif
                    @if ($mail['host'] || ($mailMs['on'] && $mailMs['has_secret']))
                        <button type="button" class="btn btn-secondary" id="cai-mail-test"><i class="fa fa-plug mr-1"></i>{{ __('Test the mailbox') }}</button>
                    @endif
                </div>
            </form>

            <div class="row mt-4">
                <div class="col-md-6">
                    <h6 class="f-14 f-w-500">{{ __('Most use (30 days)') }}</h6>
                    @forelse ($byPerson as $p)
                        <div class="d-flex justify-content-between border-bottom py-1 f-13"><span>{{ $p->name ?: '--' }}</span><b>{{ $p->n }}</b></div>
                    @empty
                        <p class="crm-muted f-13">{{ __('No AI use yet.') }}</p>
                    @endforelse
                </div>
                <div class="col-md-6">
                    <h6 class="f-14 f-w-500">{{ __('Last problems') }}</h6>
                    @forelse ($aiErrors as $e)
                        <div class="border-bottom py-1 f-13"><span class="crm-muted">{{ \Carbon\Carbon::parse($e->created_at)->timezone(company()->timezone)->format(company()->date_format . ' H:i') }} · {{ $e->helper }}</span><br>{{ $e->error }}</div>
                    @empty
                        <p class="crm-muted f-13">{{ __('None.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    window.caiSaveSettings = function (form) {
        $.easyAjax({ url: @json(route('crm-ai.settings.save')), container: '#cai-settings', type: 'POST', blockUI: true, disableButton: true,
            buttonSelector: '#cai-settings [type="submit"]', data: $(form).serialize() });
    };
    $(function () {
        $('#cai-mpr').on('change', function () {
            var ms = this.value === 'microsoft';
            $('.cai-ms').toggleClass('d-none', !ms);
            $('.cai-imap').toggleClass('d-none', ms);
        });
        $('#cai-mail-log').on('click', function () {
            $.easyAjax({ url: @json(route('crm-ai.mail-log.run')), type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#cai-mail-log', data: { _token: '{{ csrf_token() }}' } });
        });
        $('#cai-mail-test').on('click', function () {
            $.easyAjax({ url: @json(route('crm-ai.inbox.test')), type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#cai-mail-test', data: { _token: '{{ csrf_token() }}' } });
        });
    });
</script>
@endsection
