{{-- "Tidy my notes" on "How did it go?". Needs $type ('lead' | 'account') and $record.
     Rough notes -> summary, outcome, next step and date in the form; for a lead, the changes the notes mention, to tick and save. --}}
@include('crmai::styles')
@php
    $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('tidy');
    $caiRid = $type === 'lead' ? $record->id : $record->user_id;
@endphp
<div class="cai-box" id="cai-tidy">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Type rough notes in "What was discussed", then tidy them') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI: next step and date from the words') : __('AI') }}</span>
        <button type="button" class="btn btn-sm btn-outline-secondary ml-auto cai-mic" style="display: none" title="{{ __('Speak your notes: the words are typed into the box') }}"><i class="fa fa-microphone mr-1"></i><span>{{ __('Speak') }}</span></button>
        <button type="button" class="btn btn-sm cai-btn cai-go"><i class="fa fa-magic mr-1"></i>{{ __('Tidy my notes') }}</button>
    </div>
    <div class="cai-done" style="display: none"></div>
    <div class="cai-changes" style="display: none">
        <div class="f-13 mb-1"><b>{{ __('The notes also say - update the lead?') }}</b></div>
        <div class="cai-list"></div>
        <button type="button" class="btn btn-sm btn-primary mt-2 cai-apply"><i class="fa fa-check mr-1"></i>{{ __('Update the lead') }}</button>
    </div>
</div>
<script>
    $(function () {
        var $box = $('#cai-tidy'), esc = function (s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
        // speak the notes (the browser's own speech-to-text: Chrome, Edge, Safari); the words go into "What was discussed"
        var Rec = window.SpeechRecognition || window.webkitSpeechRecognition, rec = null;
        if (Rec) {
            var $mic = $box.find('.cai-mic').show();
            $mic.on('click', function () {
                if (rec) { rec.stop(); return; }
                rec = new Rec(); rec.lang = @json(['te' => 'te-IN', 'hi' => 'hi-IN'][app()->getLocale()] ?? 'en-IN'); rec.continuous = true; rec.interimResults = false;
                rec.onresult = function (e) { var t = ''; for (var i = e.resultIndex; i < e.results.length; i++) { if (e.results[i].isFinal) { t += e.results[i][0].transcript; } }
                    if (t) { var $s = $('#ql-summary'); $s.val(($.trim($s.val()) ? $.trim($s.val()) + ' ' : '') + $.trim(t)).trigger('input'); } };
                rec.onend = function () { rec = null; $mic.removeClass('btn-danger').addClass('btn-outline-secondary').find('span').text(@json(__('Speak'))); };
                rec.onerror = function (e) { if (e.error === 'not-allowed') { Swal.fire({ icon: 'info', text: @json(__('Allow the microphone for this site to speak your notes.')) }); } };
                rec.start(); $mic.removeClass('btn-outline-secondary').addClass('btn-danger').find('span').text(@json(__('Stop')));
            });
        }
        $box.find('.cai-go').on('click', function () {
            var notes = $('#ql-summary').val();
            caiPost(@json(route('crm-ai.tidy', [$type, $caiRid])), { notes: notes.replace(/</g, '\u2039').replace(/>/g, '\u203a') }, function (r) {
                var was = notes;
                $('#ql-summary').val(r.summary).addClass('cai-hit');
                if (r.next_action && !$('#ql-next').val()) { $('#ql-next').val(r.next_action).addClass('cai-hit'); }
                if (r.next_action_date && !$('#ql-next-date').val()) { $('#ql-next-date').val(r.next_action_date).addClass('cai-hit'); }
                if (r.outcome && !$('#eg-quick-log [name="outcome"]:checked').length) { $('#eg-quick-log [name="outcome"][value="' + r.outcome + '"]').prop('checked', true).closest('.ql-outcome').trigger('click'); }
                $box.find('.cai-done').html('<i class="fa fa-check text-success mr-1"></i>' + esc(r.mode === 'ai' ? @json(__('Tidied by AI - read it before saving.')) : @json(__('Next step and date picked from the notes - read before saving.')))
                    + ' <a href="javascript:;" class="cai-link cai-undo">' + @json(__('Undo')) + '</a>' + (r.note ? '<div class="crm-muted f-12 mt-1">' + esc(r.note) + '</div>' : '')).show()
                    .find('.cai-undo').on('click', function () { $('#ql-summary').val(was).removeClass('cai-hit'); $box.find('.cai-done').hide(); });
                var $list = $box.find('.cai-list').empty();
                (r.updates || []).forEach(function (u) {
                    $list.append($('<label>').append($('<input type="checkbox" checked>').attr('name', 'changes[' + u.field + ']').val(u.value))
                        .append($('<span>').html('<b>' + esc(u.label) + '</b>: ' + (u.from ? '<s>' + esc(u.from) + '</s> → ' : '') + esc(u.to))));
                });
                $box.find('.cai-changes').toggle(!!(r.updates || []).length);
            }, $(this));
        });
        $box.find('.cai-apply').on('click', function () {
            var data = {};
            $box.find('.cai-list :checkbox:checked').each(function () { data[this.name] = this.value; });
            if (!Object.keys(data).length) { return; }
            caiPost(@json($type === 'lead' ? route('crm-ai.apply', $caiRid) : ''), data, function (r) {
                $box.find('.cai-changes').html('<i class="fa fa-check text-success mr-1"></i>' + esc(r.message));
            }, $(this));
        });
    });
</script>
