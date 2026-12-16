@include('crm::partials.styles')
{{-- WhatsApp with one person of a lead / account (ChatController@show): the messages both ways, and sending.
     Own words within 24 hours of the client's last message; at other times an approved template. --}}
@php
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('whatsapp-chat.show', [$type, $type === 'lead' ? $record->id : $record->user_id]);
@endphp
<div class="crm-panel" id="wa-chat">
    <div class="crm-panel-head">
        <h4><i class="fab fa-whatsapp mr-1" style="color: #25d366"></i>{{ $who }}</h4>
        <a href="{{ $backUrl }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a>
    </div>

    @if (count($people) > 1)
        <div class="form-group mb-2">
            <label class="f-13 mb-1" for="wa-chat-to">{{ __('To') }}</label>
            <select id="wa-chat-to" class="form-control form-control-sm" onchange="crmReloadPanel(@js($self) + '?to=' + this.value)">
                @foreach ($people as $n => $name)<option value="{{ $n }}" @selected((string) $n === $number)>{{ $name }} (+{{ $n }})</option>@endforeach
            </select>
        </div>
    @elseif ($number !== '')
        <p class="crm-muted mb-2">{{ $people[$number] }} · +{{ $number }}</p>
    @endif

    <div class="wa-thread" id="wa-thread">
        @forelse ($messages as $m)
            <div class="wa-bubble is-{{ $m->direction }} {{ $m->status === 'failed' ? 'is-failed' : '' }}">
                <div class="wa-text">{{ $m->body }}</div>
                <div class="wa-meta">
                    {{ \Carbon\Carbon::parse($m->created_at)->timezone($tz)->format($fmt . ' H:i') }}
                    @if ($m->direction === 'out') · {{ $m->auto_key ? __('Automatic') : $m->by_name }} · <b>{{ __t(\AppModules\WhatsappLeads\Services\Chat::STATUSES[$m->status] ?? $m->status) }}</b>@endif
                </div>
                @if ($m->error)<div class="wa-error">{{ __($m->error) }}</div>@endif
            </div>
        @empty
            <p class="crm-muted text-center my-3">{{ $number === '' ? __('No mobile number on this record.') : __('No WhatsApp messages yet.') }}</p>
        @endforelse
    </div>

    @if ($stopped)
        <div class="crm-warn">{{ __('This person answered STOP, so nothing is sent to them.') }}</div>
    @elseif (!$ready)
        <div class="crm-note">{{ __('Sending on WhatsApp is switched off.') }}</div>
    @elseif ($canSend)
        <form id="wa-chat-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, @js(route('whatsapp-chat.send', [$type, $type === 'lead' ? $record->id : $record->user_id])), {panel: @js($self . '?to=' . $number)})">
            @csrf
            <input type="hidden" name="to" value="{{ $number }}">
            @if ($open)
                @if ($texts->isNotEmpty())
                    <select class="form-control mb-2" id="wa-chat-ready" aria-label="{{ __('Start from a template') }}">
                        <option value="">{{ __('Start from a template') }}</option>
                        @foreach ($texts as $i => $t)<option value="{{ $i }}">{{ $t['name'] }}</option>@endforeach
                    </select>
                @endif
                <textarea name="text" id="wa-chat-text" class="form-control mb-2" rows="4" maxlength="1500" placeholder="{{ __('Write the message') }}" aria-label="{{ __('Message') }}"></textarea>
            @elseif ($approved->isNotEmpty())
                <div class="crm-note mb-2">{{ __('The client has not written in the last 24 hours, so WhatsApp takes only an approved template.') }}</div>
                <select name="template_id" id="wa-chat-template" class="form-control mb-2" aria-label="{{ __('Template') }}">
                    @foreach ($approved as $i => $t)<option value="{{ $t['id'] }}" data-i="{{ $i }}">{{ $t['name'] }}</option>@endforeach
                </select>
                <div class="wa-preview mb-2" id="wa-chat-preview"></div>
            @else
                <div class="crm-warn">{{ __('The client has not written in the last 24 hours, so WhatsApp takes only an approved template.') }} {{ __('A Sales Manager adds approved templates in WhatsApp Leads → Client messages.') }}</div>
            @endif
            <div class="crm-actions">
                @if ($open || $approved->isNotEmpty())<button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send on WhatsApp') }}</button>@endif
                <a href="https://wa.me/{{ $number }}" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded f-14" id="wa-chat-own">{{ __('Use my own WhatsApp') }}</a>
            </div>
        </form>
    @endif
</div>
<style>
    .wa-thread { max-height: 46vh; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; padding: 12px; margin-bottom: 12px; border-radius: 10px; background: #f6f7f9; }
    .wa-bubble { max-width: 85%; padding: 8px 12px; border-radius: 10px; background: #fff; align-self: flex-start; box-shadow: 0 1px 2px rgba(16, 24, 40, .06); }
    .wa-bubble.is-out { align-self: flex-end; background: #dcf8e6; }
    .wa-bubble.is-failed { background: #fef3f2; }
    .wa-text { font-size: 13.5px; white-space: pre-line; overflow-wrap: anywhere; color: #101828; }
    .wa-meta { margin-top: 3px; font-size: 11px; color: #667085; }
    .wa-error { margin-top: 3px; font-size: 12px; color: #b42318; }
    .wa-preview { padding: 10px 12px; border-radius: 8px; background: #dcf8e6; font-size: 13.5px; white-space: pre-line; overflow-wrap: anywhere; }
</style>
<script>
    $(function () {
        var texts = @json($texts), approved = @json($approved), thread = document.getElementById('wa-thread');
        thread.scrollTop = thread.scrollHeight;
        // a message written in "Write a message" comes here to be sent
        var draft = null;
        try { draft = sessionStorage.getItem('waChatText'); sessionStorage.removeItem('waChatText'); } catch (e) {}
        if (draft) { $('#wa-chat-text').val(draft.slice(0, 1500)); }
        $('#wa-chat-ready').on('change', function () { if (this.value !== '') { $('#wa-chat-text').val(texts[this.value].text); } });
        var preview = function () { var t = approved[$('#wa-chat-template option:selected').data('i')]; $('#wa-chat-preview').text(t ? t.text : ''); };
        $('#wa-chat-template').on('change', preview);
        preview();
        $('#wa-chat-own').on('click', function () {
            var text = $('#wa-chat-text').val() || draft || $('#wa-chat-preview').text();
            this.href = 'https://wa.me/{{ $number }}' + (text ? '?text=' + encodeURIComponent(text) : '');
        });
    });
</script>
