@include('crm::partials.styles')
@include('crmengage::styles')
{{-- One-click contact: each person's call / WhatsApp / email, with the templates filled in; then "How did it go?". --}}
<div class="crm-panel" id="eg-contact">
    <div class="crm-panel-head">
        <h4>{{ __('Contact :v1', ['v1' => $type === 'lead' ? $record->company_name : ($record->company_name ?: $record->name)]) }}</h4>
        <a href="{{ $backUrl }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a>
    </div>
    @php $waChat = Route::has('whatsapp-chat.show') && \AppModules\WhatsappLeads\Services\Chat::ready((int) company()->id); /* sent from the CRM */ @endphp
    @if (Route::has('crm-ai.draft'))@include('crmai::draft')@endif
    <p class="crm-muted mb-3">{{ __('Choose how to reach them. WhatsApp and email open with the message ready to send; after the call or message, log how it went.') }}</p>

    @foreach ($people as $i => $p)
        <div class="eg-contact">
            <div><b>{{ $p['name'] ?: '--' }}</b> @if ($p['role'])<span class="crm-muted">· {{ $p['role'] }}</span>@endif</div>
            <div class="crm-muted">{{ trim(implode(' · ', array_filter([$p['mobile'], $p['phone'], $p['email']]))) ?: __('No phone or email on record') }}</div>
            <div class="btns">
                @if ($p['tel'])
                    <a href="{{ $p['tel'] }}" class="btn btn-outline-secondary eg-go" data-channel="call" data-summary="Call with {{ $p['name'] }}"><i class="fa fa-phone-alt mr-1"></i>{{ __('Call') }}</a>
                @endif
                @if ($waChat && !empty($p['wa_plain']))
                    <a href="{{ route('whatsapp-chat.show', [$type, $type === 'lead' ? $record->id : $record->user_id]) }}?to={{ \AppModules\Crm\Services\ContactMatch::digits($p['mobile'] ?: $p['phone']) }}" class="btn eg-wa" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fab fa-whatsapp mr-1"></i>{{ __('WhatsApp') }}</a>
                @elseif (!empty($p['wa_plain']))
                    <div class="btn-group">
                        <a href="{{ $p['wa_plain'] }}" target="_blank" rel="noopener" class="btn eg-wa eg-go" data-channel="whatsapp" data-summary="WhatsApp to {{ $p['name'] }}"><i class="fab fa-whatsapp mr-1"></i>{{ __('WhatsApp') }}</a>
                        @if ($p['wa'])
                            <button type="button" class="btn eg-wa dropdown-toggle dropdown-toggle-split" data-toggle="dropdown" aria-label="{{ __('Templates') }}"></button>
                            <div class="dropdown-menu">
                                @foreach ($p['wa'] as $t)
                                    <a class="dropdown-item eg-go" href="{{ $t['link'] }}" target="_blank" rel="noopener" data-channel="whatsapp" data-summary="WhatsApp to {{ $p['name'] }}: {{ $t['name'] }}" title="{{ \Illuminate\Support\Str::limit($t['text'], 200) }}">{{ $t['name'] }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
                @if ($p['mail_plain'])
                    <div class="btn-group">
                        <a href="{{ $p['mail_plain'] }}" class="btn btn-outline-secondary eg-go" data-channel="email" data-summary="Email to {{ $p['name'] }}"><i class="fa fa-envelope mr-1"></i>{{ __('app.email') }}</a>
                        @if ($p['mail'])
                            <button type="button" class="btn btn-outline-secondary dropdown-toggle dropdown-toggle-split" data-toggle="dropdown" aria-label="{{ __('Templates') }}"></button>
                            <div class="dropdown-menu">
                                @foreach ($p['mail'] as $t)
                                    <a class="dropdown-item eg-go" href="{{ $t['link'] }}" data-channel="email" data-summary="Email to {{ $p['name'] }}: {{ $t['subject'] }}">{{ $t['name'] }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endforeach

    @if ($canLog)
        <a href="{{ $logUrl }}" class="btn btn-primary" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-pen mr-1"></i>{{ __('Log without contacting') }}</a>
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json('Contact')); @endif
        // after the call / message opens, the panel asks how it went (only for those who may log)
        $('#eg-contact .eg-go').on('click', function () {
            @if ($canLog)
                var url = '{{ $logUrl }}?channel=' + encodeURIComponent($(this).data('channel')) + '&summary=' + encodeURIComponent($(this).data('summary'))
                    + '&back={{ urlencode($backUrl) }}';
                setTimeout(function () { crmReloadPanel(url); }, 600);
            @endif
        });
    });
</script>
