@include('crm::partials.styles')
@php
    $r = $wa->row;
    $aiOn = $ai->exists && $ai->enabled && $ai->keyFor($ai->provider);
@endphp
<div class="crm-panel" id="wa-settings">
    <div class="crm-panel-head"><h4>{{ __t('WhatsApp connection') }}</h4><span class="crm-badge" data-v="{{ $r->enabled ? 'active' : '' }}">{{ $r->enabled ? __t('On') : __('Off') }}</span></div>
    @php $tw = $wa->isTwilio() || (!$r->enabled && !$r->phone_number_id && !$wa->hasToken()); /* nothing set up yet: Twilio, for testing */ @endphp

    <form id="wa-settings-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('whatsapp-leads.settings.save') }}', {panel: '{{ route('whatsapp-leads.settings') }}'})">
        @csrf
        <label class="d-flex align-items-center mb-3" style="gap: 8px"><input type="checkbox" name="enabled" value="1" @checked($r->enabled)> {{ __t('Take business cards from WhatsApp') }}</label>

        <div class="crm-section">{{ __t('Connect through') }}</div>
        <div class="wa-kinds mb-3">
            <label class="wa-kind"><input type="radio" name="provider" value="twilio" @checked($tw)><span><i class="fa fa-flask"></i><span><b>{{ __t('Twilio') }}</b><br><small>{{ __t('For testing now: the Twilio sandbox number') }}</small></span></span></label>
            <label class="wa-kind"><input type="radio" name="provider" value="meta" @checked(!$tw)><span><i class="fab fa-whatsapp"></i><span><b>{{ __t('Meta (WhatsApp Cloud API)') }}</b><br><small>{{ __t('For live: the company number') }}</small></span></span></label>
        </div>

        {{-- Twilio --}}
        <div data-wa-provider="twilio">
            <ol class="crm-help wa-steps-list">
                <li>{{ __t('Twilio console → Messaging → Try it out → Send a WhatsApp message: note the sandbox number and its join code.') }}</li>
                <li>{{ __t('Each employee who will test sends "join <code>" from their own WhatsApp to the sandbox number, once.') }}</li>
                <li>{{ __t('Sandbox settings → When a message comes in: paste the callback URL below, method POST.') }}</li>
                <li>{{ __t('Copy the account SID and auth token from the console home page into the fields here.') }}</li>
            </ol>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label for="wa-tw-sid">{{ __t('Account SID') }}</label>
                    <input type="text" name="twilio_account_sid" id="wa-tw-sid" class="form-control" maxlength="34" placeholder="AC…" value="{{ $r->twilio_account_sid }}">
                </div>
                <div class="col-md-6 form-group">
                    <label for="wa-tw-number">{{ __t('Twilio WhatsApp number') }}</label>
                    <input type="text" name="twilio_number" id="wa-tw-number" class="form-control" maxlength="30" value="{{ $r->twilio_number ?: '+14155238886' }}">
                    <span class="crm-help">{{ __t('The sandbox number for testing; your own Twilio sender later.') }}</span>
                </div>
            </div>
            <div class="form-group">
                <label for="wa-tw-token">{{ __t('Auth token') }}</label>
                <input type="password" name="twilio_auth_token" id="wa-tw-token" class="form-control" autocomplete="new-password" placeholder="{{ $wa->hasTwilioToken() ? __t('Saved. Leave blank to keep it.') : '' }}">
                <span class="crm-help">{{ __t('Every call to the webhook is checked with it, so only Twilio can send messages here.') }}</span>
            </div>
            <details class="wa-more" @if ($r->twilio_api_key || $r->twilio_messaging_service) open @endif>
                <summary>{{ __t('More options (live)') }}</summary>
                <div class="row mt-2">
                    <div class="col-md-6 form-group">
                        <label for="wa-tw-key">{{ __t('API key SID (optional)') }}</label>
                        <input type="text" name="twilio_api_key" id="wa-tw-key" class="form-control" maxlength="34" placeholder="SK…" value="{{ $r->twilio_api_key }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="wa-tw-key-secret">{{ __t('API key secret') }}</label>
                        <input type="password" name="twilio_api_secret" id="wa-tw-key-secret" class="form-control" autocomplete="new-password" placeholder="{{ $r->twilio_api_key && $wa->twilioApiSecret() ? __t('Saved. Leave blank to keep it.') : '' }}">
                    </div>
                </div>
                <span class="crm-help d-block mb-3">{{ __t('With an API key, messages are sent with the key instead of the auth token (Twilio console → Account → API keys). The auth token is still needed to check incoming messages.') }}</span>
                <div class="form-group">
                    <label for="wa-tw-mg">{{ __t('Messaging Service SID (optional)') }}</label>
                    <input type="text" name="twilio_messaging_service" id="wa-tw-mg" class="form-control" maxlength="34" placeholder="MG…" value="{{ $r->twilio_messaging_service }}">
                    <span class="crm-help">{{ __t('When set, replies go through this Messaging Service instead of the number above.') }}</span>
                </div>
            </details>
        </div>

        {{-- Meta --}}
        <div data-wa-provider="meta">
        <p class="crm-muted">{{ __t('Uses the WhatsApp Cloud API from Meta. In the Meta app: add WhatsApp, note the phone number ID, make a permanent access token (system user), and set the webhook below with the verify token, subscribed to messages.') }}</p>
        <div class="crm-section">{{ __t('The number') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="wa-number-id">{{ __t('Phone number ID') }}</label>
                <input type="text" name="phone_number_id" id="wa-number-id" class="form-control" inputmode="numeric" maxlength="60" value="{{ $r->phone_number_id }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="wa-display">{{ __t('Number people send to') }}</label>
                <input type="text" name="display_number" id="wa-display" class="form-control" maxlength="30" placeholder="+91 …" value="{{ $r->display_number }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="wa-waba">{{ __t('WhatsApp business account ID') }}</label>
                <input type="text" name="business_account_id" id="wa-waba" class="form-control" inputmode="numeric" maxlength="60" value="{{ $r->business_account_id }}">
            </div>
            <div class="col-md-6 form-group">
                <label for="wa-version">{{ __t('Graph API version') }}</label>
                <input type="text" name="api_version" id="wa-version" class="form-control" maxlength="10" value="{{ $r->api_version ?: 'v21.0' }}">
            </div>
        </div>

        <div class="crm-section">{{ __t('Keys') }}</div>
        <div class="form-group">
            <label for="wa-token">{{ __t('Access token') }}</label>
            <input type="password" name="access_token" id="wa-token" class="form-control" autocomplete="new-password" placeholder="{{ $wa->hasToken() ? __t('Saved. Leave blank to keep it.') : '' }}">
        </div>
        <div class="form-group">
            <label for="wa-secret">{{ __t('App secret') }}</label>
            <input type="password" name="app_secret" id="wa-secret" class="form-control" autocomplete="new-password" placeholder="{{ $wa->hasAppSecret() ? __t('Saved. Leave blank to keep it.') : '' }}">
            <span class="crm-help">{{ __t('Every call to the webhook is checked with it, so only Meta can send messages here.') }}</span>
        </div>
        </div>

        <div class="crm-section">{{ __t('Webhook') }}</div>
        <div class="form-group">
            <label for="wa-public">{{ __t('Public address of the portal') }}</label>
            <input type="url" name="public_url" id="wa-public" class="form-control" maxlength="255" placeholder="https://hrm.yourcompany.com" value="{{ $r->public_url }}">
            <span class="crm-help">{{ __t('The address the portal opens at from the internet (live domain, or an ngrok address while testing). Leave blank to use this one:') }} {{ url('/') }}</span>
        </div>
        <div class="form-group">
            <label>{{ __t('Callback URL') }}</label>
            <input type="text" class="form-control" readonly value="{{ $wa->webhookUrl() }}" onclick="this.select()">
            <span class="crm-help">{{ __t('Twilio and Meta need a public https address: this works once the portal is on its live domain (or through a tunnel such as ngrok while testing on this computer).') }}</span>
        </div>
        <div class="form-group" data-wa-provider="meta">
            <label>{{ __t('Verify token') }}</label>
            <input type="text" class="form-control" readonly value="{{ $r->verify_token }}" onclick="this.select()">
        </div>
        <label class="d-flex align-items-center mb-1" style="gap: 8px"><input type="checkbox" name="new_key" value="1"> {{ __t('Make a new callback URL (the old one stops working)') }}</label>
        <div data-wa-provider="meta"><label class="d-flex align-items-center mb-1" style="gap: 8px"><input type="checkbox" name="new_verify" value="1"> {{ __t('Make a new verify token') }}</label></div>
        <div class="mb-3"></div>

        <div class="crm-section">{{ __t('New leads') }}</div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="wa-line">{{ __t('Service line') }}</label>
                <select name="service_line" id="wa-line" class="form-control select-picker">
                    <option value="">-- {{ __t('the first in the list') }}</option>
                    @foreach ($lines as $k => $v)<option value="{{ $k }}" @selected($r->service_line === $k)>{{ $v }}</option>@endforeach
                </select>
                <span class="crm-help f-12 text-lightest">{{ __('The AI picks the line from the card; this one is used when the card does not show it.') }}</span>
            </div>
            <div class="col-md-6 form-group d-flex align-items-end">
                <label class="d-flex align-items-center mb-2" style="gap: 8px"><input type="checkbox" name="reply_enabled" value="1" @checked($r->reply_enabled)> {{ __t('Reply to the employee on WhatsApp with the lead number') }}</label>
            </div>
        </div>
        <p class="crm-help mb-3">
            <i class="fa {{ $aiOn ? 'fa-check-circle text-success' : 'fa-exclamation-circle text-warning' }} mr-1"></i>
            {{ $aiOn ? __t('Card photos are read by the AI in Settings → AI Settings. Each card is one paid AI call on that key.') : __t('Card photos need the AI: switch it on with a key in Settings → AI Settings. Shared contacts work without it.') }}
        </p>

        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
            @if ($wa->canSend())
                <button type="button" class="btn btn-outline-secondary rounded f-14" data-wa-check title="{{ $tw ? __t('One read-only call to Twilio with the saved SID and token') : __t('One read-only call to WhatsApp with the saved token') }}"><i class="fa fa-plug mr-1"></i>{{ __t('Check connection') }}</button>
            @endif
        </div>
    </form>

    @if ($wa->canSend())
        <form id="wa-test-form" class="crm-form wa-test" onsubmit="event.preventDefault(); $.easyAjax({ url: @js(route('whatsapp-leads.test-message')), container: '#wa-test-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#wa-test-form [type=submit]', data: $(this).serialize() })">
            @csrf
            <div class="crm-section">{{ __t('Send a test message') }}</div>
            <p class="crm-help">{{ $wa->isTwilio() ? __t('A real WhatsApp message through the saved connection. On the sandbox, the number must have sent "join <code>" first.') : __t('A real WhatsApp message through the saved connection. Meta only delivers it if the number wrote to you in the last 24 hours.') }}</p>
            <div class="d-flex flex-wrap" style="gap: 8px">
                <div class="form-group mb-0" style="flex: 1 1 220px">
                    <input type="text" name="to" class="form-control" maxlength="20" inputmode="tel" placeholder="91 98765 43210" value="{{ user()->mobile ? (user()->country_phonecode ?: '91') . preg_replace('/\D/', '', substr(preg_replace('/\D/', '', user()->mobile), -10)) : '' }}" aria-label="{{ __t('WhatsApp number') }}">
                </div>
                <button type="submit" class="btn btn-outline-secondary rounded f-14"><i class="fa fa-paper-plane mr-1"></i>{{ __t('Send test') }}</button>
            </div>
        </form>
    @endif
</div>
<style>
    #wa-settings .wa-kinds { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    #wa-settings .wa-kind { margin: 0; cursor: pointer; }
    #wa-settings .wa-kind input { position: absolute; opacity: 0; }
    #wa-settings .wa-kind > span { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid #d0d5dd; border-radius: 10px; font-size: 13px; color: #344054; height: 100%; line-height: 1.35; }
    #wa-settings .wa-kind > span > i { color: #98a2b3; width: 16px; text-align: center; margin-top: 2px; }
    #wa-settings .wa-kind small { color: #667085; }
    #wa-settings .wa-kind input:checked + span { border-color: #25d366; background: #f0fdf4; color: #101828; }
    #wa-settings .wa-kind input:checked + span > i { color: #16a34a; }
    #wa-settings .wa-steps-list { padding-left: 18px; margin-bottom: 14px; }
    #wa-settings .wa-more { margin: -4px 0 12px; }
    #wa-settings .wa-more summary { cursor: pointer; font-size: 13px; font-weight: 600; color: #475467; }
    #wa-settings .wa-test { margin-top: 18px; padding-top: 6px; border-top: 1px solid #eaecf0; }
    #wa-settings .wa-steps-list li { margin-bottom: 4px; }
    @media (max-width: 575px) { #wa-settings .wa-kinds { grid-template-columns: 1fr; } }
</style>
<script>
    $(function () {
        $('#wa-settings .select-picker').selectpicker();
        var $s = $('#wa-settings');
        var showProvider = function () {
            var p = $s.find('[name=provider]:checked').val();
            $s.find('[data-wa-provider]').each(function () { $(this).toggle(this.getAttribute('data-wa-provider') === p); });
        };
        $s.find('[name=provider]').on('change', showProvider);
        showProvider();
        $('#wa-settings [data-wa-check]').on('click', function () {
            $.easyAjax({ url: @json(route('whatsapp-leads.check')), type: 'POST', blockUI: true, data: { _token: @json(csrf_token()) } });
        });
    });
</script>
