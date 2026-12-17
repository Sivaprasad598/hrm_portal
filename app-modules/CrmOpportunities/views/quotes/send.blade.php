@include('crm::partials.styles')
{{-- A quote -> Send to client (QuoteSendController@show): the client's link, by email, on WhatsApp, or copied. --}}
@php
    $self = route('crm.quotes.send', $quote->id);
    $back = route('crm.quotes.show', $quote->id);
    $local = in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
@endphp
<div class="crm-panel" id="qt-send">
    <div class="crm-panel-head"><h4>{{ __('Send to client') }} · {{ $quote->number }}</h4>
        <a href="{{ $back }}" class="btn btn-outline-secondary btn-sm ml-auto qt-back"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a></div>
    <p class="crm-muted">{{ __('The client opens the link without a login, reads the quote, downloads the PDF, and accepts or declines. Costs and margins are not on it.') }}</p>
    @if ($local)<div class="crm-warn mb-3">{{ __('This portal runs on this computer only: clients can open the link once the portal is on its web address.') }}</div>@endif

    @if (!\AppModules\CrmOpportunities\Services\QuoteLinks::answerable($quote))<div class="crm-warn mb-3">{{ __('This quote is past its valid until date: the client can read it, but not accept it. Revise it first.') }}</div>@endif

    <div class="form-group">
        <label class="f-13 mb-1" for="qt-link">{{ __('Link for the client') }}</label>
        <div class="d-flex flex-wrap" style="gap: 8px">
            <input type="text" id="qt-link" class="form-control f-13" style="flex: 1 1 220px" readonly value="{{ $url }}">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-copy-link="{{ $url }}"><i class="fa fa-copy mr-1"></i>{{ __('Copy link') }}</button>
            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm no-swap"><i class="fa fa-external-link-alt mr-1"></i>{{ __('Open') }}</a>
        </div>
        <a href="#" class="f-13" id="qt-renew">{{ __('Make a new link (the old one stops)') }}</a>
    </div>

    @if (!$people)
        <div class="crm-warn">{{ __('The client has no contact with an email or mobile number. Copy the link and share it.') }}</div>
    @else
        <form id="qt-send-form" class="crm-form" onsubmit="event.preventDefault()">
            @csrf
            <input type="hidden" name="channel" value="email">
            <div class="form-group">
                <label for="qt-to">{{ __('To') }}</label>
                <select name="to" id="qt-to" class="form-control">
                    @foreach ($people as $k => $p)<option value="{{ $k }}">{{ $p['name'] }} ({{ implode(', ', array_filter([$p['email'], $p['number'] ? '+' . $p['number'] : null])) }})</option>@endforeach
                </select>
            </div>
            <div class="form-group"><label for="qt-subject">{{ __('Email subject') }}</label><input type="text" name="subject" id="qt-subject" class="form-control" maxlength="190" value="{{ $subject }}"></div>
            <div class="form-group"><label for="qt-text">{{ __('Message') }}</label><textarea name="text" id="qt-text" class="form-control" rows="11" maxlength="1400"></textarea></div>
            @if ($templates->isNotEmpty())
                <div class="form-group d-none" id="qt-template-box"><label for="qt-template">{{ __('Approved template') }}</label>
                    <select name="template_id" id="qt-template" class="form-control">@foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
            @endif
            <div class="crm-help mb-2" id="qt-why"></div>
            <div class="crm-actions">
                <button type="button" class="btn btn-primary rounded f-14" id="qt-email"><i class="fa fa-envelope mr-1"></i>{{ __('Send by email') }}</button>
                <button type="button" class="btn btn-outline-secondary rounded f-14" id="qt-wa"><i class="fab fa-whatsapp mr-1"></i>{{ __('Send on WhatsApp') }}</button>
                <a href="#" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded f-14 no-swap" id="qt-own">{{ __('Use my own WhatsApp') }}</a>
            </div>
            <span class="crm-help">{{ __('Use my own WhatsApp costs nothing: it opens with the message ready. Then press Mark as sent on the quote.') }}</span>
        </form>
    @endif
</div>
@include('recruitplus::form-links.copy-js')
<script>
    $(function () {
        var people = @js($people), text = @js($text), mail = @js($mailReady), wa = @js($waReady), templates = @js($templates->count()), last = null;
        var go = function (url) { if ($(RIGHT_MODAL).hasClass('in')) { crmReloadPanel(url); } else { window.location.href = url; } };
        var fill = function (p) { return text.replace('{name}', p.name); };
        var pick = function () {
            var p = people[$('#qt-to').val()];
            if (!p) { return; }
            // own changes to the message stay when another person is chosen; only the name changes
            var now = $('#qt-text').val();
            $('#qt-text').val(last === null ? fill(p) : now.replace(last, p.name));
            last = p.name;
            var why = [];
            if (!mail) { why.push(@js(__('No email account is connected yet, so email is off.'))); } else if (!p.email) { why.push(@js(__('This person has no email address.'))); }
            var canWa = wa && p.number && !p.stopped && (p.open || templates);
            if (!p.number) { why.push(@js(__('This person has no mobile number.'))); }
            else if (!wa) { why.push(@js(__('Sending on WhatsApp is switched off.'))); }
            else if (p.stopped) { why.push(@js(__('This person answered STOP, so nothing is sent to them.'))); }
            else if (!p.open) { why.push(@js(__('The client has not written in the last 24 hours, so WhatsApp takes only an approved template.'))); }
            $('#qt-email').prop('disabled', !mail || !p.email);
            $('#qt-wa').prop('disabled', !canWa);
            $('#qt-own').toggleClass('disabled', !p.number);
            $('#qt-template-box').toggleClass('d-none', !(canWa && !p.open));
            $('#qt-why').text(why.join(' '));
        };
        $('#qt-to').on('change', pick);
        pick();
        var send = function (channel, button) {
            $('#qt-send-form [name=channel]').val(channel);
            $.easyAjax({ url: @js($self), container: '#qt-send-form', type: 'POST', blockUI: true, disableButton: true, buttonSelector: button, data: $('#qt-send-form').serialize(),
                success: function (r) { if (r.status === 'success') { go(@js($back)); } } });
        };
        $('#qt-email').on('click', function () { send('email', '#qt-email'); });
        $('#qt-wa').on('click', function () { send('whatsapp', '#qt-wa'); });
        $('#qt-own').on('click', function (e) {
            var p = people[$('#qt-to').val()];
            if (!p || !p.number) { e.preventDefault(); return; }
            this.href = 'https://wa.me/' + p.number + '?text=' + encodeURIComponent($('#qt-text').val());
        });
        $('#qt-send').on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        $('#qt-send .qt-back').on('click', function (e) { e.preventDefault(); go(this.href); });
        $('#qt-renew').on('click', function (e) {
            e.preventDefault();
            Swal.fire({ title: @js(__('Make a new link?')), text: @js(__('The link sent before stops working.')), showCancelButton: true, confirmButtonText: @js(__('Make a new link')), cancelButtonText: @js(__('Cancel')),
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false }).then(function (res) {
                if (!res.isConfirmed) { return; }
                $.easyAjax({ url: @js(route('crm.quotes.send.renew', $quote->id)), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { go(@js($self)); } } });
            });
        });
    });
</script>
