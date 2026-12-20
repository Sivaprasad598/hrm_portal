{{-- Add Employee opened from a joining form (?joining_form=id): everything the person filled in goes into the page.
     Included at the end of the page's $(document).ready(), after the recruitment prefill. Their documents stay on the
     server: shown here as files on record, and carried over on save (CarryJoiningForm). --}}
@php
    $jfForm = request()->route()?->getName() === 'employees.create' && request('joining_form') && \AppModules\JoiningForms\Services\JoiningForms::can()
        ? \AppModules\JoiningForms\Models\JoiningForm::with('files')->find((int) request('joining_form')) : null;
@endphp
@if ($jfForm && $jfForm->status() === 'submitted')
    (function (jf) {
        var form = $(onboardingForm);
        form.append($('<input type="hidden" name="joining_form_id">').val(jf.id));
        $('#save-more-employee-form').addClass('d-none');

        $.each(jf.fields, function (id, value) {
            var el = $('#' + id);
            if (!el.length || (value === '' && id !== 'middle_name')) { return; }
            el.val(value);
            if ($.fn.selectpicker && el.hasClass('select-picker')) { el.selectpicker('refresh'); }
            el.addClass('ai-filled').each(function () { $(this).triggerHandler('input'); $(this).triggerHandler('change'); });
        });
        // the country list sets the code by itself: theirs last
        if (jf.fields.country_phonecode) { $('#country_phonecode').val(jf.fields.country_phonecode).selectpicker('refresh'); }
        if (typeof generateAutoPassword === 'function') { generateAutoPassword(); }
        $('#candidate_signature').each(function () { this.dispatchEvent(new Event('input')); });

        jf.contacts.forEach(function (c, i) {
            if (i >= $('#emergencyContactRows tr').length) { $('#ecAddRow').trigger('click'); }
            var row = $('#emergencyContactRows tr').eq(i);
            row.find('.ec-name').val(c.name); row.find('.ec-relation').val(c.relation); row.find('.ec-number').val(c.number);
        });

        if (jf.experience.length) {
            $('#experienceCards .experience-card').remove();
            jf.experience.forEach(function (e) {
                addExpCard();
                var card = $('#experienceCards .experience-card').last();
                card.find('.exp-company').val(e.company); card.find('.exp-location').val(e.location); card.find('.exp-designation').val(e.designation);
                card.find('.exp-joining-date').val(e.joining); card.find('.exp-leaving-date').val(e.leaving);
                updateExpCardDuration(card);
            });
            renumberExpCards(); calcTotalExperience();
        }

        var link = function (f, cls) {
            return $('<a target="_blank" rel="noopener"></a>').addClass(cls).attr({ href: f.url, 'data-mime': f.mime, 'data-name': f.name }).append('<i class="fa fa-paperclip mr-1"></i>', document.createTextNode(f.name));
        };
        var top = $('<div class="jf-top-docs"></div>'), photo = null;
        jf.files.forEach(function (f) {
            var item = f.key ? $('.checklist-item[data-key="' + f.key + '"]') : $();
            if (item.length) {
                $('<span class="doc-chip existing-doc"></span>').attr({ 'data-doc-id': f.id, 'data-key': f.key })
                    .append(link(f, 'text-reset ob-doc-link'), $('<a href="javascript:;" class="text-danger remove-existing-doc ml-1">&times;</a>').attr('title', @js(__('Remove'))))
                    .insertBefore(item.find('.checklist-file'));
                document.getElementById(f.key).checked = true;
                item.addClass('is-ticked');
            }
            if (f.kind === 'photo') { photo = f; return; }
            if (!item.length || f.kind === 'bank_proof') { top.append($('<span class="jf-top-doc"></span>').append($('<b></b>').text(f.label + ': '), link(f, 'ob-doc-link'))); }
        });

        var card = $('<div class="jf-top"></div>');
        if (photo) { card.append($('<img alt="">').attr('src', photo.url)); }
        card.append($('<div></div>').append(
            $('<div class="f-15 f-w-500"></div>').text(@js(__('Joining form of :v1', ['v1' => '%n'])).replace('%n', jf.name)),
            $('<div class="f-13 text-dark-grey mt-1"></div>').text(@js(__('Filled in by the employee. Check the highlighted details, add the official ones (codes, official email, designation, division, pay, shift) and save to approve.'))),
            top,
            photo ? $('<div class="f-12 text-dark-grey mt-1"></div>').text(@js(__('This photo is used unless you choose another one.'))) : ''
        ));
        $('<style>.jf-top{display:flex;gap:14px;align-items:flex-start;background:#fff;border:1px solid #eaecf0;border-radius:10px;padding:14px 18px;margin:0 0 16px;box-shadow:inset 4px 0 0 var(--epic-blue,#cb6b4f)}'
            + '.jf-top img{width:64px;height:78px;object-fit:cover;border-radius:8px}.jf-top-docs{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:8px;font-size:13px}.jf-top-doc{overflow-wrap:anywhere}</style>').appendTo(card);
        form.prepend(card);
    })(@js(app(\AppModules\JoiningForms\Services\JoiningForms::class)->prefill($jfForm)));
@elseif (request('joining_form') && request()->route()?->getName() === 'employees.create')
    Swal.fire({ icon: 'info', text: @js(__('This joining form can no longer be approved. Open it again from Joining Forms.')) });
@endif
