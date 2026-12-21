{{-- One joining form (side panel): what was filled in, the documents, and the decision --}}
@include('crm::partials.styles')
@php
    use AppModules\JoiningForms\Models\JoiningForm;
    use AppModules\JoiningForms\Services\FormFields;
    $fmt = company()->date_format; $tz = company()->timezone; $data = $form->data ?? [];
    [$label, $colour] = JoiningForm::STATUSES[$state];
    $byKind = $form->files->groupBy('kind');
    $when = fn ($d) => $d->tz($tz)->format($fmt . ' h:i A');
@endphp
<style>
    .jf-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px 18px; margin: 0; }
    .jf-grid dt { font-size: 12px; font-weight: 500; color: #667085; margin: 0; } .jf-grid dd { font-size: 14px; margin: 0; overflow-wrap: anywhere; }
    .jf-wide { grid-column: 1 / -1; }
    .jf-sec { padding: 16px 0; border-top: 1px solid var(--epic-line, #eaecf0); } .jf-sec h5 { font-size: 15px; font-weight: 600; margin: 0 0 12px; }
    .jf-doc { display: inline-flex; align-items: center; gap: 6px; margin: 2px 6px 2px 0; padding: 4px 10px; border-radius: 8px; background: #f2f4f7; font-size: 13px; overflow-wrap: anywhere; }
    .jf-photo { width: 84px; height: 100px; object-fit: cover; border-radius: 8px; border: 1px solid var(--epic-line, #eaecf0); }
</style>
<div class="crm-panel" id="jf-panel">
    <div class="crm-panel-head">
        @if ($photo = $byKind->get('photo')?->first())<a href="{{ route('joining-forms.file', [$form->id, $photo->id]) }}" target="_blank" rel="noopener"><img class="jf-photo" src="{{ route('joining-forms.file', [$form->id, $photo->id]) }}" alt="{{ __('Photo') }}"></a>@endif
        <div>
            <h4>{{ $form->name }}</h4>
            <div class="crm-muted">{{ $form->email }}</div>
            <span class="badge badge-{{ $colour }} mt-1">{{ __t($label) }}</span>
            @if ($employee)<a href="{{ route('employees.show', $employee->id) }}" class="f-13 ml-2">{{ __('Open employee') }}</a>@endif
        </div>
    </div>

    <p class="crm-muted mb-2">
        {{ __('Link created by :v1 on :v2', ['v1' => $form->sender?->name ?? '--', 'v2' => $when($form->created_at)]) }}
        @if ($form->sent_at) · {{ __('Emailed on :v1', ['v1' => $when($form->sent_at)]) }}@elseif ($form->isLive()) · {{ __('Not emailed') }}@endif
        @if ($form->submitted_at) · {{ __('Filled in on :v1', ['v1' => $when($form->submitted_at)]) }}
        @elseif ($form->saved_at) · {{ __('Last saved on :v1, not sent yet', ['v1' => $when($form->saved_at)]) }}@endif
        @if ($form->approved_at) · {{ __('Approved by :v1 on :v2', ['v1' => $form->decider?->name ?? '--', 'v2' => $when($form->approved_at)]) }}@endif
        @if ($form->rejected_at) · {{ __('Rejected by :v1 on :v2', ['v1' => $form->decider?->name ?? '--', 'v2' => $when($form->rejected_at)]) }}@endif
    </p>
    @if ($form->note)<div class="crm-note mb-2"><b>{{ $form->rejected_at ? __('Reason') : __('Asked to correct') }}:</b> {!! nl2br(e($form->note)) !!}</div>@endif
    @if ($form->send_error && $form->isLive())<div class="crm-warn mb-2"><b>{{ __('Not emailed') }}:</b> {{ __m($form->send_error) }}</div>@endif

    @if ($same)
        <div class="crm-warn mb-2"><b>{{ __('Already on file with the same details:') }}</b>
            @foreach ($same as $d)
                <div><a href="{{ route('employees.show', $d['id']) }}" target="_blank" rel="noopener">{{ $d['name'] }}{{ $d['code'] ? ' (' . $d['code'] . ')' : '' }}</a>: {{ implode(', ', array_map(fn ($s) => __t($s), $d['same'])) }}{{ $d['left'] ? ' · ' . __('not active now: use Rejoin if it is the same person') : '' }}</div>
            @endforeach
        </div>
    @endif

    @if ($state === 'submitted')
        <div class="crm-actions mb-3">
            <a href="{{ route('employees.create', array_filter(['joining_form' => $form->id, 'candidate' => $form->candidate_id])) }}" class="btn btn-primary no-swap"><i class="fa fa-check mr-1"></i>{{ __('Approve and add employee') }}</a>
            <button type="button" class="btn btn-secondary" data-jf-ask="back"><i class="fa fa-undo mr-1"></i>{{ __('Send back') }}</button>
            <button type="button" class="btn btn-secondary" data-jf-ask="reject"><i class="fa fa-times mr-1"></i>{{ __('Reject') }}</button>
        </div>
        @foreach (['back' => [route('joining-forms.send-back', $form->id), __('What should they correct? They see it on their form, with a new link. You choose whether to email it.'), __('Send back')],
            'reject' => [route('joining-forms.reject', $form->id), __('Reason for rejecting (only HR sees it)'), __('Reject')]] as $key => [$url, $ask, $button])
            <form id="jf-{{ $key }}" class="crm-form mb-3 d-none">
                @csrf
                <div class="form-group"><label for="jf-note-{{ $key }}">{{ $ask }}</label><textarea id="jf-note-{{ $key }}" name="note" class="form-control f-14" rows="3" maxlength="1000"></textarea></div>
                <button type="button" class="btn btn-primary" id="jf-do-{{ $key }}" data-jf-send="#jf-{{ $key }}" data-url="{{ $url }}">{{ $button }}</button>
            </form>
        @endforeach
        <p class="crm-muted mb-3">{{ __('Approve opens Add Employee with everything below filled in. Add the official details there and save: only then is the employee added.') }}</p>
    @elseif ($form->isLive() || $state === 'expired' || $state === 'cancelled')
        <div class="crm-actions mb-3">
            @if ($link)<button type="button" class="btn btn-secondary" data-copy-link="{{ $link }}"><i class="fa fa-copy mr-1"></i>{{ __('Copy link') }}</button>@endif
            @if ($link)<button type="button" class="btn btn-secondary" data-jf-act="{{ route('joining-forms.email', $form->id) }}" data-result="1" data-ask="{{ __('Email this link to :email?', ['email' => $form->email]) }}"><i class="fa fa-paper-plane mr-1"></i>{{ $form->sent_at ? __('Email again') : __('Email this link') }}</button>@endif
            <button type="button" class="btn btn-secondary" data-jf-act="{{ route('joining-forms.resend', $form->id) }}" data-result="1" data-ask="{{ __('Make a new link? The old link stops working. Nothing is emailed yet.') }}"><i class="fa fa-redo mr-1"></i>{{ __('New link') }}</button>
            @if ($link)<button type="button" class="btn btn-secondary" data-jf-act="{{ route('joining-forms.cancel', $form->id) }}" data-ask="{{ __('Cancel this link? They can no longer use it.') }}"><i class="fa fa-ban mr-1"></i>{{ __('Cancel link') }}</button>@endif
        </div>
    @endif
    @if (in_array($state, ['rejected', 'cancelled', 'expired'], true))
        <button type="button" class="btn btn-secondary mb-3" data-jf-act="{{ route('joining-forms.delete', $form->id) }}" data-ask="{{ __('Delete this form and its documents? This cannot be undone.') }}"><i class="fa fa-trash mr-1"></i>{{ __('Delete') }}</button>
    @endif

    @if ($form->saved_at || $form->submitted_at)
        @foreach ($steps as $step => [$title, $fields])
            @continue($step === 'declare')
            <div class="jf-sec">
                <h5>{{ __t($title) }}</h5>
                @if ($step === 'documents')
                    @forelse (array_intersect_key(FormFields::DOCUMENTS, $byKind->all()) as $kind => [$docLabel])
                        <div class="mb-2"><span class="crm-muted">{{ __t($docLabel) }}:</span>
                            @foreach ($byKind[$kind] as $f)<a class="jf-doc" href="{{ route('joining-forms.file', [$form->id, $f->id]) }}" target="_blank" rel="noopener"><i class="fa fa-paperclip"></i>{{ $f->filename }}</a>@endforeach</div>
                    @empty
                        <span class="crm-muted">{{ __('No documents yet.') }}</span>
                    @endforelse
                    @continue
                @endif
                <dl class="jf-grid">
                    @if ($step === 'work')
                        @forelse ($data['experience'] ?? [] as $e)
                            <div class="jf-wide"><dt>{{ FormFields::date($e['joining'], $fmt) }} – {{ FormFields::date($e['leaving'], $fmt) ?: __('Now') }}</dt><dd>{{ implode(', ', array_filter([$e['designation'], $e['company'], $e['location']])) }}</dd></div>
                        @empty
                            <div class="jf-wide"><dt>{{ __('Experience') }}</dt><dd>{{ __('None given') }}</dd></div>
                        @endforelse
                    @endif
                    @foreach ($fields as $key => [$fieldLabel, $type])
                        @continue(in_array($key, ['personal_account_number_confirmation', 'country_phonecode'], true))
                        @php $value = FormFields::shown($key, $data[$key] ?? null, $fmt); @endphp
                        @continue($value === '' && $step === 'work')
                        <div class="{{ $type === 'textarea' ? 'jf-wide' : '' }}"><dt>{{ __t($fieldLabel) }}</dt><dd>{{ $key === 'mobile' && $value !== '' ? '+' . ($data['country_phonecode'] ?? '') . ' ' : '' }}{{ $value !== '' ? ($type === 'select' ? __t($value) : $value) : '--' }}</dd></div>
                    @endforeach
                    @if ($step === 'contact')
                        @foreach ($data['contacts'] ?? [] as $c)
                            <div><dt>{{ __('Emergency contact') }}</dt><dd>{{ $c['name'] }}{{ $c['relation'] ? ' (' . __t($c['relation']) . ')' : '' }}<br>{{ $c['number'] }}</dd></div>
                        @endforeach
                    @endif
                </dl>
            </div>
        @endforeach
        @if (!empty($data['candidate_signature']))<div class="jf-sec crm-muted">{{ __('Signed as :v1', ['v1' => $data['candidate_signature']]) }}</div>@endif
    @endif
</div>
@include('recruitplus::form-links.copy-js')
@include('joiningforms::email-js')
<script>
    (function () {
        var panel = $('#jf-panel');
        panel.on('click', '[data-copy-link]', function () { recruitCopyLink(this); });
        panel.on('click', '[data-jf-email]', function () { joiningEmail(this, '#jf-link'); });
        panel.on('click', '[data-jf-done]', function () { PageSwap.reload(); });
        // a new link, or an email: the link and how it went, in place of the form
        var showLink = function (html) {
            panel.html('<div id="jf-link">' + html + '</div><button type="button" class="btn btn-secondary mt-3" data-jf-done>' + @js(__('Close')) + '</button>');
        };
        panel.on('click', '[data-jf-ask]', function () {
            var key = this.dataset.jfAsk;
            $('#jf-back').toggleClass('d-none', key !== 'back'); $('#jf-reject').toggleClass('d-none', key !== 'reject');
            $('#jf-note-' + key).trigger('focus');
        });
        panel.on('click', '[data-jf-send]', function () {
            if (this.dataset.jfSend !== '#jf-back') { crmSubmit(this.dataset.jfSend, this.dataset.url, { button: '#' + this.id }); return; }
            $.easyAjax({ url: this.dataset.url, container: '#jf-back', type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#' + this.id, data: $('#jf-back').serialize(),
                success: function (r) { if (r.status === 'success') { showLink(r.html); } } });
        });
        panel.on('click', '[data-jf-act]', function () {
            var url = this.dataset.jfAct, result = this.dataset.result;
            Swal.fire({ text: this.dataset.ask, icon: 'question', showCancelButton: true, confirmButtonText: @js(__('Yes')), cancelButtonText: @js(__('No')) }).then(function (answer) {
                if (!answer.isConfirmed) { return; }
                $.easyAjax({ url: url, container: '#jf-panel', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
                    success: function (r) { if (r.status !== 'success') { return; } if (result) { showLink(r.html); } else { PageSwap.reload(); } } });
            });
        });
    })();
</script>
