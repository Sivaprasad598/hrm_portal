{{-- "Fill from text or file" on a form. Needs $kind (lead | tender | opportunity | po | empanelment | corrigendum), $form (the form's
     selector) and, for po / corrigendum, $ref (the opportunity / tender id).
     Pasted text or a file goes to CrmAiController::fill; the found values go into the EMPTY fields, highlighted, with Undo. --}}
@include('crmai::styles')
@php
    $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('fill');
    $caiId = 'cai-fill-' . $kind;
    $caiText = [
        'lead' => [__('Fill from an e-mail, chat, card or notes'), __('Paste an e-mail, a WhatsApp chat, a signature or your notes...'), __('or a business card photo, an RFQ PDF, an e-mail / vCard file')],
        'tender' => [__('Fill from the tender notice or document'), __('Paste the tender notice text...'), __('or the tender PDF')],
        'opportunity' => [__('Fill from an RFQ, e-mail or meeting notes'), __('Paste the RFQ, the client\'s e-mail or your meeting notes...'), __('or the RFQ / scope PDF, an e-mail file')],
        'po' => [__('Fill from the client\'s purchase order'), __('Paste the PO or award letter text...'), __('or the PO PDF / photo')],
        'empanelment' => [__('Fill from the registration notice or e-mail'), __('Paste the vendor registration notice, the portal e-mail or the approval letter...'), __('or the notice PDF')],
        'corrigendum' => [__('Fill from the corrigendum'), __('Paste the corrigendum / addendum text...'), __('or the corrigendum PDF')],
    ][$kind];
    $caiUrl = route('crm-ai.fill', $kind) . (!empty($ref) ? '?ref=' . (int) $ref : '');
    // opened from an enquiry e-mail on the AI desk: its fields go straight into the form
    $caiInbox = $kind === 'lead' && request('ai_inbox') ? \Illuminate\Support\Facades\DB::table('crm_ai_inbox')->where('company_id', company()->id)->where('id', (int) request('ai_inbox'))->first() : null;
@endphp
<div class="cai-box" id="{{ $caiId }}">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ $caiText[0] }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI: contact details, amounts and dates from text') : __('AI') }}</span>
        <a href="javascript:;" class="cai-link ml-auto cai-open">{{ __('Open') }}</a>
    </div>
    <div class="cai-body" style="display: none">
        <textarea class="form-control cai-text" rows="4" placeholder="{{ $caiText[1] }}"></textarea>
        <div class="cai-row">
            <input type="file" class="cai-file" accept="image/*,.pdf,.txt,.eml,.vcf,.csv">
            <span class="crm-muted f-12">{{ $caiText[2] }}</span>
            @include('crmai::sample', ['sample' => $kind])
            <button type="button" class="btn btn-sm cai-btn ml-auto cai-go"><i class="fa fa-magic mr-1"></i>{{ __('Fill the form') }}</button>
        </div>
        <div class="cai-done" style="display: none"></div>
    </div>
</div>
<script>
    $(function () {
        var $box = $('#{{ $caiId }}'), $form = $(@json($form)), filled = [], added = [], removed = null;
        // PO milestones as the page opened them (the default stage); PO stages replace them only while unchanged
        var msStart = $('#po-ms tbody').find('input, select').serialize();
        $box.find('.cai-open').on('click', function () { $box.find('.cai-body').slideToggle(120); $box.find('.cai-text').trigger('focus'); });
        $box.find('.cai-go').on('click', function () {
            var fd = new FormData(), file = $box.find('.cai-file')[0].files[0];
            fd.append('text', $box.find('.cai-text').val().replace(/</g, '\u2039').replace(/>/g, '\u203a'));
            if (file) { fd.append('file', file); }
            caiPost(@json($caiUrl), fd, apply, $(this));
        });
        function apply(r) {
                filled = []; added = []; removed = null;
                var force = r.force || [];
                // the service line first: it shows its questions
                var keys = Object.keys(r.fields).sort(function (a, b) { return (a.indexOf('service_line') === 0 ? -1 : 0) - (b.indexOf('service_line') === 0 ? -1 : 0); });
                keys.forEach(function (name) { if (caiSet($form, name, r.fields[name], force.indexOf(name) !== -1)) { filled.push(name); } });
                // PO payment milestones: added as rows, only when the table is still empty
                if (r.rows && r.rows.length && $('#po-ms-add').length && $('#po-ms tbody').find('input, select').serialize() === msStart) {
                    removed = $('#po-ms tbody tr').detach();
                    r.rows.forEach(function (m) {
                        $('#po-ms-add').trigger('click');
                        var $tr = $('#po-ms tbody tr').last();
                        $tr.find('input[name$="[name]"]').val(m.name); $tr.find('input[name$="[percent]"]').val(m.percent).trigger('input');
                        $tr.find('select[name$="[trigger]"]').val(m.trigger); $tr.find('input[name$="[due_date]"]').val(m.due_date);
                        $tr.find('input, select').addClass('cai-hit'); added.push($tr[0]);
                    });
                    filled.push('milestones');
                }
                if (filled.length && $('#po-value').length) { $('#po-value').trigger('input'); }
                var labels = filled.map(function (n) { if (n === 'milestones') { return @json(__('Payment milestones')); } var $l = $form.find('[name="' + n + '"]').first().closest('.form-group').find('label').first(); return $.trim($l.clone().children().remove().end().text()) || n; });
                $box.find('.cai-done').html(filled.length
                    ? '<i class="fa fa-check text-success mr-1"></i>' + $('<div>').text(r.message).html() + ' (' + filled.length + '): ' + $('<div>').text(labels.slice(0, 12).join(', ') + (labels.length > 12 ? '...' : '')).html()
                        + ' <a href="javascript:;" class="cai-link cai-undo">' + @json(__('Undo')) + '</a>'
                    : '<i class="fa fa-info-circle mr-1"></i>' + $('<div>').text(Object.keys(r.fields).length ? @json(__('The fields it found are already filled in.')) : r.message).html())
                    .append(r.note ? '<div class="crm-muted f-12 mt-1">' + $('<div>').text(r.note).html() + '</div>' : '').show();
        }
        @if ($caiInbox)
            $box.find('.cai-body').show();
            $box.find('.cai-text').val(@json(trim('From: ' . trim(($caiInbox->from_name ?? '') . ' <' . $caiInbox->from_email . '>') . "\nSubject: " . $caiInbox->subject . "\n\n" . mb_substr((string) $caiInbox->body, 0, 4000))));
            setTimeout(function () { apply({ fields: @json((object) (json_decode((string) $caiInbox->fields, true) ?: [])), message: @json(__('Filled from the enquiry e-mail - check the highlighted fields.')), note: null }); }, 300);
        @endif
        $box.on('click', '.cai-undo', function () {
            $(added).remove(); added = [];
            if (removed) { $('#po-ms tbody').append(removed); removed = null; }
            $('#po-value').trigger('input');
            filled.forEach(function (n) {
                if (n === 'milestones') { return; }
                var $f = $form.find('[name="' + n + '"]');
                if ($f.first().is(':checkbox')) { $f.prop('checked', false).closest('label').removeClass('cai-hit'); return; }
                $f.val($f.data('caiWas') || '').removeClass('cai-hit');
                if ($f.parent().hasClass('bootstrap-select')) { $f.selectpicker('refresh'); $f.closest('.bootstrap-select').removeClass('cai-hit'); }
                $f.trigger('change');
            });
            filled = [];
            $box.find('.cai-done').html('<i class="fa fa-undo mr-1"></i>' + @json(__('Undone.')));
        });
    });
</script>
