@include('crm::partials.styles')
{{-- WhatsApp Leads -> Portal messages (PortalController@settings): a switch and the text of each message to employees,
     candidates and clients, what is waiting, and the last ones. --}}
@php
    use AppModules\WhatsappLeads\Services\Chat;
    use AppModules\WhatsappLeads\Services\PortalMessages;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $self = route('whatsapp-chat.portal');
    $about = [
        'meetsoon' => __('To the lead or client, also outside the hours below. They can answer 1 (coming), 2 (another time) or 3 (call me).'),
        'meetset' => __('When a meeting is scheduled, moved or cancelled.'),
        'payslip' => __('When a payslip is approved. The salary is not in the message.'),
        'leave' => __('When a leave request gets its final answer.'),
        'correction' => __('When an attendance correction gets its final answer.'),
        'task' => __('When somebody else gives a task. Several new tasks go as one message.'),
        'formlink' => __('When a form link is sent. Give the mobile number with the link.'),
        'interview' => __('When the candidate is told by email too, or has no email.'),
        'offer' => __('When the offer is emailed. The message has the link to answer.'),
        'invoice' => __('When an invoice is issued.'),
        'reminder' => __('Once for each unpaid invoice, after the due date.'),
        'payment' => __('When a payment is recorded.'),
    ];
@endphp
<div class="crm-panel">
    <div class="crm-panel-head"><h4>{{ __('Portal messages') }}</h4></div>
    <p class="crm-muted">{{ __('News from the portal for employees, candidates and clients on WhatsApp. Only news from after a switch goes on is sent, each message once. Meta or Twilio charges for them.') }}</p>
    @if (!$config->canSend())
        <div class="crm-warn mb-3">{{ __('Save the WhatsApp connection first.') }}</div>
    @elseif (!$on)
        <div class="crm-warn mb-3">{{ __('Nothing is sent until client messages are switched on, under Client messages.') }}</div>
    @endif
    @if ($portal['last_error'])<div class="crm-warn mb-3">{{ __('Last problem:') }} {{ $portal['last_error'] }}</div>@endif
    <p class="crm-help mb-3">{{ __('WhatsApp takes our own words only within 24 hours of the person\'s last message. For all other people choose an approved template; without one the message waits up to 3 days.') }}</p>

    <form id="wa-portal-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, @js(route('whatsapp-chat.portal.save')), {panel: @js($self)})">
        @csrf
        @foreach (PortalMessages::GROUPS as $group => $kinds)
            <div class="crm-section d-flex flex-wrap align-items-center" style="gap: 10px">
                <label class="d-flex align-items-center mb-0" style="gap: 8px"><input type="checkbox" name="group_{{ strtolower($group) }}" value="1" @checked($portal['groups'][$group]) data-wa-group="{{ $group }}"> {{ __t($group) }}</label>
                <span class="crm-muted ml-auto" style="text-transform: none; letter-spacing: 0">{{ __('Sent this month: :n', ['n' => $sent[$group]]) }}</span></div>
            @if ($group === 'Candidates')<p class="crm-help mb-2">{{ __('Candidates already get the form link, interviews and offers by email. Switch this on only to send them on WhatsApp too.') }}</p>@endif
            <div class="{{ $portal['groups'][$group] ? '' : 'd-none' }}" data-wa-group-box="{{ $group }}">
            @foreach ($kinds as $k => $label)
                <div class="border rounded p-3 mb-2">
                    <label class="d-flex align-items-center mb-1" style="gap: 8px"><input type="checkbox" name="{{ $k }}_on" value="1" @checked($portal[$k]['ticked']) data-wa-kind="{{ $k }}"> <b>{{ __t($label) }}</b></label>
                    <span class="crm-help">{{ $about[$k] }}</span>
                    @foreach ($waiting[$k] ?? [] as $why => $names)
                        <div class="text-warning f-13 mt-1"><i class="fa fa-clock mr-1"></i>{{ __(':n waiting', ['n' => count($names)]) }}: {{ __t(PortalMessages::REASONS[$why]) }} ({{ implode(', ', array_slice($names, 0, 4)) }}{{ count($names) > 4 ? ', ...' : '' }})</div>
                    @endforeach
                    <div class="mt-2 {{ $portal[$k]['ticked'] ? '' : 'd-none' }}" data-wa-more="{{ $k }}">
                        <div class="form-group mb-2">
                            <label for="wa-p-{{ $k }}">{{ __('Message') }}</label>
                            <textarea name="{{ $k }}_text" id="wa-p-{{ $k }}" class="form-control" rows="3" maxlength="1000">{{ $portal[$k]['text'] }}</textarea>
                            <span class="crm-help">{{ __('Fields:') }} {{ implode(' ', array_map(fn ($f) => '{' . $f . '}', PortalMessages::fieldsOf($k))) }}</span>
                        </div>
                        <div class="row">
                            <div class="col-md-8 form-group mb-1">
                                <label for="wa-pt-{{ $k }}">{{ __('Approved template') }}</label>
                                <select name="{{ $k }}_template" id="wa-pt-{{ $k }}" class="form-control">
                                    <option value="">--</option>
                                    @foreach ($templates as $t)<option value="{{ $t->id }}" @selected($portal[$k]['template'] === (int) $t->id)>{{ $t->name }}</option>@endforeach
                                </select>
                            </div>
                            @if ($k === 'meetsoon')
                                <div class="col-md-4 form-group mb-1"><label for="wa-pmm">{{ __('Minutes before') }}</label><input type="number" min="10" max="240" name="meet_minutes" id="wa-pmm" class="form-control" value="{{ $portal['meet_minutes'] }}"></div>
                            @endif
                            @if ($k === 'reminder')
                                <div class="col-md-4 form-group mb-1"><label for="wa-prd">{{ __('Days after the due date') }}</label><input type="number" min="1" max="60" name="reminder_days" id="wa-prd" class="form-control" value="{{ $portal['reminder_days'] }}"></div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
            @if ($group === 'Meetings')
                <label class="d-flex align-items-center mb-2" style="gap: 8px"><input type="checkbox" name="meet_thanks" value="1" @checked($portal['meet_thanks'])> {{ __('Thank the client for the answer (one more message)') }}</label>
            @endif
            </div>
        @endforeach
        <div class="row mt-3">
            <div class="col-md-6 form-group"><label for="wa-pdm">{{ __('Most per day') }}</label><input type="number" min="1" max="2000" name="daily_max" id="wa-pdm" class="form-control" value="{{ $portal['daily_max'] }}">
                <span class="crm-help">{{ __('The hours are the ones under Client messages. Who answers STOP gets nothing more.') }}</span></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
    </form>

    @if ($last->isNotEmpty())
        <div class="crm-section mt-4">{{ __('Last messages') }}</div>
        @foreach ($last as $m)
            <div class="border-bottom py-2 f-13">
                <div class="d-flex flex-wrap" style="gap: 8px"><i class="fa {{ $m->direction === 'in' ? 'fa-arrow-down text-success' : 'fa-arrow-up text-primary' }} mt-1"></i>
                    <a href="{{ PortalMessages::url($m->subject_type, (int) $m->subject_id) }}"><b>{{ $m->name }}</b></a>
                    <span class="ml-auto crm-muted">{{ \Carbon\Carbon::parse($m->created_at)->timezone($tz)->format($fmt . ' H:i') }} · {{ __t(Chat::STATUSES[$m->status] ?? $m->status) }}</span></div>
                <div class="crm-muted">{{ \Illuminate\Support\Str::limit($m->body, 160) }}</div>
                @if ($m->error)<div class="text-danger">{{ __($m->error) }}</div>@endif
            </div>
        @endforeach
    @endif
</div>
<script>
    $('#wa-portal-form').on('change', '[data-wa-group]', function () {
        $('#wa-portal-form [data-wa-group-box="' + $(this).data('wa-group') + '"]').toggleClass('d-none', !this.checked);
    });
    $('#wa-portal-form').on('change', '[data-wa-kind]', function () {
        $('#wa-portal-form [data-wa-more="' + $(this).data('wa-kind') + '"]').toggleClass('d-none', !this.checked);
    });
</script>
