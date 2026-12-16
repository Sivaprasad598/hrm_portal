@include('crm::partials.styles')
{{-- WhatsApp Leads -> Client messages (ChatController@settings): the switch, the automatic messages, the approved
     templates and the last messages. --}}
@php
    use AppModules\WhatsappLeads\Services\AutoMessages;
    use AppModules\WhatsappLeads\Services\Chat;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('whatsapp-chat.settings');
    $about = [
        'welcome' => __('To leads added after you switch this on, from the sources you choose.'),
        'meeting' => __('The day before a planned meeting. If the time changes, the new time is sent.'),
        'quote' => __('When a quote was sent and the client has not written on WhatsApp since.'),
    ];
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ __('Client messages') }}</h4><span class="crm-badge" data-v="{{ $on ? 'active' : '' }}">{{ $on ? __t('On') : __('Off') }}</span></div>
    <p class="crm-muted">{{ __('Send WhatsApp messages to clients from a lead or account, and keep their answers there. Messages go through the saved WhatsApp connection; Meta or Twilio charges for them.') }}</p>
    @if (!$config->canSend())<div class="crm-warn mb-3">{{ __('Save the WhatsApp connection first.') }}</div>@endif

    <form id="wa-client-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, @js(route('whatsapp-chat.settings.save')), {panel: @js($self)})">
        @csrf
        <div class="form-group"><label class="d-flex align-items-center mb-0" style="gap: 8px"><input type="checkbox" name="on" value="1" @checked($on)> <b>{{ __('Send and receive client messages in the CRM') }}</b></label></div>

        <div class="border rounded p-3 mb-3">
            <label class="d-flex align-items-center mb-1" style="gap: 8px"><input type="checkbox" name="answer_on" value="1" @checked($answer['on'])> <b>{{ __('Answer a client\'s message at once') }}</b></label>
            <span class="crm-help mb-2">{{ __('Needs no template. Not sent when we wrote to the client in the last 12 hours.') }}</span>
            <textarea name="answer_text" class="form-control" rows="2" maxlength="500" aria-label="{{ __('Message') }}">{{ $answer['text'] }}</textarea>
        </div>

        <div class="crm-section">{{ __('Automatic messages') }}</div>
        @if ($auto['last_error'])<div class="crm-warn mb-3">{{ __('Last problem:') }} {{ $auto['last_error'] }}</div>@endif
        @foreach (AutoMessages::KINDS as $k => $label)
            <div class="border rounded p-3 mb-2">
                <label class="d-flex align-items-center mb-1" style="gap: 8px"><input type="checkbox" name="{{ $k }}_on" value="1" @checked($auto[$k]['on'])> <b>{{ __($label) }}</b></label>
                <span class="crm-help mb-2">{{ $about[$k] }}</span>
                <div class="row">
                    <div class="col-md-8 form-group mb-1">
                        <label for="wa-{{ $k }}-t">{{ __('Approved template') }}</label>
                        <select name="{{ $k }}_template" id="wa-{{ $k }}-t" class="form-control">
                            <option value="">--</option>
                            @foreach ($templates->where('is_active', 1) as $t)<option value="{{ $t->id }}" @selected($auto[$k]['template'] === (int) $t->id)>{{ $t->name }}</option>@endforeach
                        </select>
                    </div>
                    @if ($k === 'quote')
                        <div class="col-md-4 form-group mb-1"><label for="wa-qd">{{ __('Days after the quote') }}</label><input type="number" min="1" max="60" name="quote_days" id="wa-qd" class="form-control" value="{{ $auto['quote_days'] }}"></div>
                    @endif
                    @if ($k === 'welcome')
                        <div class="col-12 form-group mb-1">
                            <label for="wa-sources">{{ __('Lead sources') }}</label>
                            <select name="sources[]" id="wa-sources" class="form-control select-picker" multiple data-size="8">
                                @foreach ($sources as $v => $l)<option value="{{ $v }}" @selected(in_array($v, $auto['sources'], true))>{{ $l }}</option>@endforeach
                            </select>
                            <span class="crm-help">{{ __('WhatsApp allows messages only to people who agreed to get them, so choose sources where the person wrote to us.') }}</span>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
        <div class="row mt-3">
            <div class="col-4 form-group"><label for="wa-hf">{{ __('From (hour)') }}</label><input type="number" min="0" max="23" name="hour_from" id="wa-hf" class="form-control" value="{{ $auto['from'] }}"></div>
            <div class="col-4 form-group"><label for="wa-ht">{{ __('Until (hour)') }}</label><input type="number" min="1" max="24" name="hour_to" id="wa-ht" class="form-control" value="{{ $auto['to'] }}"></div>
            <div class="col-4 form-group"><label for="wa-dm">{{ __('Most per day') }}</label><input type="number" min="1" max="1000" name="daily_max" id="wa-dm" class="form-control" value="{{ $auto['daily_max'] }}"></div>
        </div>
        <span class="crm-help mb-3">{{ __('Hours and the daily number are for automatic messages only. A client who answers STOP gets nothing more.') }}</span>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
    </form>

    <div class="crm-section d-flex align-items-center mt-4" style="gap: 10px">{{ __('Approved templates') }}
        <a href="{{ route('whatsapp-chat.template') }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-plus mr-1"></i>{{ __('Add template') }}</a></div>
    <p class="crm-help mb-2">{{ __('Unless the client wrote in the last 24 hours, WhatsApp takes only messages it has approved. Get each one approved in Meta or Twilio, then add it here.') }}</p>
    @forelse ($templates as $t)
        <div class="border rounded p-2 mb-2">
            <div class="d-flex flex-wrap align-items-center" style="gap: 8px"><b>{{ $t->name }}</b>
                @if ($t->meta_name)<span class="crm-badge">Meta</span>@endif @if ($t->twilio_sid)<span class="crm-badge">Twilio</span>@endif
                @if (!$t->is_active)<span class="crm-badge is-off">{{ __('Not in use') }}</span>@endif
                <a href="{{ route('whatsapp-chat.template', $t->id) }}" class="ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Edit') }}</a>
                <a href="#" class="text-danger" title="{{ __('Remove') }}" onclick="event.preventDefault(); crmDelete(@js(route('whatsapp-chat.template.delete', $t->id)), @js(__('Remove this template?')), @js($self))"><i class="fa fa-trash-alt"></i></a></div>
            <div class="crm-muted" style="white-space: pre-line">{{ $t->body }}</div>
        </div>
    @empty
        <p class="crm-muted">{{ __('No templates yet.') }}</p>
    @endforelse

    @if ($last->isNotEmpty())
        <div class="crm-section mt-4">{{ __('Last messages') }}</div>
        @foreach ($last as $m)
            <div class="border-bottom py-2 f-13">
                <div class="d-flex flex-wrap" style="gap: 8px"><i class="fa {{ $m->direction === 'in' ? 'fa-arrow-down text-success' : 'fa-arrow-up text-primary' }} mt-1"></i>
                    <a href="{{ route('whatsapp-chat.show', [$m->subject_type, $m->subject_id]) }}?to={{ $m->number }}" onclick="event.preventDefault(); crmReloadPanel(this.href)"><b>{{ $m->name }}</b></a>
                    @if ($m->auto_key)<span class="crm-muted">{{ __('Automatic') }}</span>@endif
                    <span class="ml-auto crm-muted">{{ \Carbon\Carbon::parse($m->created_at)->timezone($tz)->format($fmt . ' H:i') }} · {{ __t(Chat::STATUSES[$m->status] ?? $m->status) }}</span></div>
                <div class="crm-muted">{{ \Illuminate\Support\Str::limit($m->body, 110) }}</div>
                @if ($m->error)<div class="text-danger">{{ __($m->error) }}</div>@endif
            </div>
        @endforeach
    @endif
</div>
<script>$(function () { $('#wa-client-form .select-picker').selectpicker(); });</script>
