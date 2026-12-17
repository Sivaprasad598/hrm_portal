{{-- Meetings of a CRM record: schedule one, then each with its result / cancel. Needs $meetings, $canEdit, $subjectType, $subjectId, $panelUrl, $staffList. --}}
@php
    use AppModules\Crm\Support\Options;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $formId = 'crm-meeting-form-' . $subjectType;
    $start = now($tz)->addHour()->startOfHour();
@endphp
@if ($canEdit)
    <details class="crm-card p-3 mb-4" {{ $meetings->where('status', 'planned')->isEmpty() ? 'open' : '' }}>
        <summary class="f-14 font-weight-600" style="cursor: pointer">{{ __('Schedule a meeting') }}</summary>
        <form id="{{ $formId }}" class="crm-form mt-3" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.meetings.store') }}', {panel: '{{ $panelUrl }}'})">
            @csrf
            <input type="hidden" name="subject_type" value="{{ $subjectType }}">
            <input type="hidden" name="subject_id" value="{{ $subjectId }}">
            <div class="row">
                <div class="col-md-8 form-group"><label>{{ __('Title') }} <sup>*</sup></label><input type="text" name="title" class="form-control" maxlength="191" placeholder="{{ __('e.g. Discovery call with Craig') }}"></div>
                <div class="col-md-4 form-group">
                    <label>{{ __('Purpose') }}</label>
                    <select name="purpose" class="form-control select-picker" data-dropup-auto="false"><option value="">--</option>
                        @foreach (Options::choices('meeting_purpose') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </div>
                <div class="col-md-4 col-12 form-group"><label>{{ __('Date') }} <sup>*</sup></label><input type="date" name="date" class="form-control" min="{{ now($tz)->toDateString() }}" value="{{ $start->toDateString() }}"></div>
                <div class="col-md-4 col-6 form-group"><label>{{ __('Start') }} <sup>*</sup></label><input type="time" name="start" class="form-control" value="{{ $start->format('H:i') }}"></div>
                <div class="col-md-4 col-6 form-group"><label>{{ __('End') }} <sup>*</sup></label><input type="time" name="end" class="form-control" value="{{ $start->copy()->addMinutes(45)->format('H:i') }}"></div>
                <div class="col-md-4 form-group">
                    <label>{{ __('Where') }}</label>
                    <select name="mode" class="form-control crm-meeting-mode"><option value="online">{{ __('Online') }}</option><option value="offline">{{ __('In person') }}</option></select>
                </div>
                <div class="col-md-8 form-group crm-mode-online"><label>{{ __('Meeting link') }}</label><input type="url" name="meeting_link" class="form-control" maxlength="500" placeholder="https://meet.google.com/... / Teams / Zoom"></div>
                <div class="col-md-8 form-group crm-mode-offline" style="display: none"><label>{{ __('Place') }} <sup>*</sup></label><input type="text" name="location" class="form-control" maxlength="255"></div>
                <div class="col-md-6 form-group">
                    <label>{{ __('Invite colleagues') }}</label>
                    <select name="attendee_ids[]" class="form-control select-picker" multiple title="--" data-live-search="true" data-size="8" data-dropup-auto="false">
                        @foreach ($staffList as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-6 form-group"><label>{{ __('From the client') }}</label><input type="text" name="client_attendees" class="form-control" maxlength="255" placeholder="{{ __('Names / roles') }}"></div>
                <div class="col-12 form-group"><label>{{ __('Agenda') }}</label><textarea name="agenda" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-calendar-plus mr-1"></i>{{ __('Schedule') }}</button></div>
        </form>
    </details>
@endif

@if ($meetings->isEmpty())
    <x-cards.no-record icon="calendar" message="{{ __('No meetings yet.') }}" />
@else
    @foreach ($meetings as $m)
        @php
            $s = \Carbon\Carbon::parse($m->starts_at)->timezone($tz);
            $e = \Carbon\Carbon::parse($m->ends_at)->timezone($tz);
            $past = $s->isPast();
        @endphp
        <div class="crm-card p-3 mb-2">
            <div class="d-flex flex-wrap align-items-center" style="gap: 8px">
                <b class="f-14">{{ $m->title }}</b>
                <span class="crm-badge {{ $m->status === 'cancelled' ? 'is-off' : '' }}" data-v="{{ $m->status === 'done' ? 'active' : ($m->status === 'planned' ? 'prospect' : '') }}">{{ ['planned' => 'Planned', 'done' => 'Done', 'cancelled' => 'Cancelled'][$m->status] }}</span>
                @if ($m->status === 'planned' && isset(\AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply]))<span class="crm-badge" data-v="{{ \AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply][1] }}"><i class="fab fa-whatsapp mr-1"></i>{{ __t(\AppModules\Crm\Services\Meetings::CLIENT_REPLIES[$m->client_reply][0]) }}</span>@endif
                @if ($m->purpose)<span class="crm-muted">{{ Options::show('meeting_purpose', $m->purpose) }}</span>@endif
                @if ($m->subject_type !== $subjectType)<span class="crm-badge">{{ ucfirst($m->subject_type) }}</span>@endif
            </div>
            <div class="crm-muted mt-1">{{ $s->format($fmt . ' · H:i') }}–{{ $e->format('H:i') }} · {{ $m->organiser_name }}
                · @if ($m->mode === 'online'){!! $m->meeting_link ? '<a href="' . e($m->meeting_link) . '" target="_blank" rel="noopener">Join link</a>' : 'Online (no link yet)' !!}@else{{ $m->location }}@endif
                @if ($m->client_attendees) · Client: {{ $m->client_attendees }}@endif</div>
            @if ($m->agenda)<div class="f-13 mt-1" style="white-space: pre-line">{{ $m->agenda }}</div>@endif
            @if ($m->status === 'done')
                <div class="f-13 mt-2"><b>{{ __('Result:v1:', ['v1' => $m->outcome ? ' (' . Options::show('activity_outcome', $m->outcome) . ')' : '']) }}</b> {{ $m->result_notes }}</div>
            @elseif ($m->status === 'cancelled')
                <div class="f-13 mt-2 text-danger">{{ __('Cancelled: :v1', ['v1' => $m->cancel_reason]) }}</div>
            @elseif ($canEdit)
                <div class="mt-2 d-flex flex-wrap" style="gap: 8px">
                    @if ($past)
                        <button type="button" class="btn btn-primary btn-sm crm-meet-result" data-id="{{ $m->id }}">{{ __('Record result') }}</button>
                    @endif
                    <button type="button" class="btn btn-outline-secondary btn-sm crm-meet-move" data-id="{{ $m->id }}">{{ __('Change time') }}</button>
                    @php $chatOf = $m->subject_type === 'lead' ? ['lead', $m->subject_id] : ($m->client_id && in_array($m->subject_type, ['account', 'opportunity'], true) ? ['account', $m->client_id] : null); @endphp
                    @if (!$past && $chatOf && \AppModules\WhatsappLeads\Services\Chat::on())
                        <a href="{{ route('whatsapp-chat.show', $chatOf) }}" class="btn btn-outline-secondary btn-sm crm-meet-wa" data-text="{{ 'Hello, your meeting with ' . company()->company_name . ' is on ' . $s->format('D, d M Y') . ' at ' . $s->format('h:i A') . '.' . ($m->mode === 'online' ? ($m->meeting_link ? ' Join here: ' . $m->meeting_link : '') : ($m->location ? ' Place: ' . $m->location . '.' : '')) }}"><i class="fab fa-whatsapp mr-1"></i>{{ __('WhatsApp') }}</a>
                    @endif
                    <button type="button" class="btn btn-outline-secondary btn-sm crm-meet-cancel" data-id="{{ $m->id }}">{{ __('Cancel') }}</button>
                </div>
                <form class="crm-form mt-3" id="crm-meet-move-{{ $m->id }}" style="display: none"
                      onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.meetings.move', $m->id) }}', {panel: '{{ $panelUrl }}'})">
                    @csrf
                    <div class="row">
                        <div class="col-md-4 col-12 form-group"><label>{{ __('Date') }} <sup>*</sup></label><input type="date" name="date" class="form-control" min="{{ now($tz)->toDateString() }}" value="{{ $past ? now($tz)->toDateString() : $s->toDateString() }}"></div>
                        <div class="col-md-4 col-6 form-group"><label>{{ __('Start') }} <sup>*</sup></label><input type="time" name="start" class="form-control" value="{{ $s->format('H:i') }}"></div>
                        <div class="col-md-4 col-6 form-group"><label>{{ __('End') }} <sup>*</sup></label><input type="time" name="end" class="form-control" value="{{ $e->format('H:i') }}"></div>
                        <div class="col-12 form-group"><label>{{ $m->mode === 'online' ? __('Meeting link') : __('Place') }}</label><input type="text" name="where" class="form-control" maxlength="{{ $m->mode === 'online' ? 500 : 255 }}" value="{{ $m->mode === 'online' ? $m->meeting_link : $m->location }}"></div>
                    </div>
                    <div class="crm-actions"><button type="submit" class="btn btn-primary btn-sm">{{ __('Save') }}</button></div>
                </form>
                @if ($past)
                    <form class="crm-form crm-meet-result-form mt-3" id="crm-meet-result-{{ $m->id }}" style="display: none"
                          onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.meetings.complete', $m->id) }}', {panel: '{{ $panelUrl }}'})">
                        @csrf
                        <div class="row">
                            <div class="col-12 form-group"><label>{{ __('What came out of it') }} <sup>*</sup></label><textarea name="result_notes" class="form-control" rows="3"></textarea></div>
                            <div class="col-md-4 form-group">
                                <label>{{ __('Outcome') }}</label>
                                <select name="outcome" class="form-control"><option value="">--</option>
                                    @foreach (Options::choices('activity_outcome') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                            </div>
                            <div class="col-md-5 form-group"><label>{{ __('Next action') }}</label><input type="text" name="next_action" class="form-control" maxlength="191"></div>
                            <div class="col-md-3 form-group"><label>{{ __('Next date') }}</label><input type="date" name="next_action_date" class="form-control" min="{{ now($tz)->toDateString() }}"></div>
                        </div>
                        <div class="crm-actions"><button type="submit" class="btn btn-primary btn-sm">{{ __('Save result') }}</button></div>
                    </form>
                @endif
            @endif
        </div>
    @endforeach
@endif
<script>
    $(function () {
        $('#{{ $formId }} .select-picker').selectpicker();
        $('#{{ $formId }} .crm-meeting-mode').on('change', function () {
            var off = this.value === 'offline';
            $('#{{ $formId }} .crm-mode-offline').toggle(off);
            $('#{{ $formId }} .crm-mode-online').toggle(!off);
        });
        $('.crm-meet-result').off('click').on('click', function () { $('#crm-meet-result-' + $(this).data('id')).toggle(); });
        $('.crm-meet-move').off('click').on('click', function () { $('#crm-meet-move-' + $(this).data('id')).toggle(); });
        // the chat opens with the text ready; nothing goes until Send is pressed
        $('.crm-meet-wa').off('click').on('click', function (ev) {
            ev.preventDefault();
            try { sessionStorage.setItem('waChatText', $(this).data('text')); } catch (x) {}
            if ($(RIGHT_MODAL).hasClass('in')) { crmReloadPanel(this.href); } else { window.location.href = this.href; }
        });
        $('.crm-meet-cancel').off('click').on('click', function () {
            var id = $(this).data('id');
            Swal.fire({ title: {!! json_encode(__('Cancel this meeting?')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('Why? The invited people are told.')) !!}, showCancelButton: true,
                confirmButtonText: {!! json_encode(__('Cancel meeting')) !!}, cancelButtonText: {!! json_encode(__('Keep it')) !!}, customClass: { confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false,
                preConfirm: function (v) { if (!v || !v.trim()) { Swal.showValidationMessage('Give the reason'); return false; } return v; } })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    $.easyAjax({ url: '{{ url('account/crm/meetings') }}/' + id + '/cancel', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', reason: res.value },
                        success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $panelUrl }}'); } } });
                });
        });
    });
</script>
