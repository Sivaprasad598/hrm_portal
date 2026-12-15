{{-- Resumes -> Import (ImportController): choose, check, import - all in the one side panel --}}
<div class="row">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded rc-form" id="rp-import">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Import Candidates') }}</h4>

            <div class="p-20" data-step="choose">
                <div class="rc-form-intro">{{ __('Download the applicants from the job board (its Excel or CSV export, the resumes, or both) and add them here. You see every candidate before anything is saved.') }}</div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="rp-source">{{ __('Where they come from') }} <sup class="text-danger">*</sup></label>
                        <select id="rp-source" class="form-control height-35 f-14">
                            @foreach (\AppModules\RecruitPlus\Services\JobBoards::CHOICES as $key => $label)
                                <option value="{{ $key }}">{{ __t($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="rp-position">{{ __('Position') }}</label>
                        <select id="rp-position" class="form-control height-35 f-14">
                            <option value="">{{ __('As the sheet says') }}</option>
                            @foreach ($positions as $position)
                                <option value="{{ $position->id }}">{{ $position->title }} ({{ $position->code }})</option>
                            @endforeach
                        </select>
                        <span class="rc-help">{{ __('Chosen here, it is used for everyone in this import.') }}</span>
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="rp-sheet">{{ __('Sheet (Excel or CSV)') }}</label>
                        <input type="file" id="rp-sheet" class="form-control f-14 p-1" accept=".xlsx,.xls,.csv">
                        <span class="rc-help">{{ __('The board\'s own export works as it is.') }}
                            <a href="{{ route('recruitment.import.template') }}">{{ __('Download our template') }}</a></span>
                    </div>
                    <div class="col-md-6 form-group">
                        <label class="f-14 text-dark-grey mb-1" for="rp-resumes">{{ __('Resumes (PDF or Word)') }}</label>
                        <input type="file" id="rp-resumes" class="form-control f-14 p-1" accept=".pdf,.doc,.docx" multiple>
                        <span class="rc-help">{{ __('Up to :v1. Each is joined to its row by the name, email or mobile in the file name.', ['v1' => \AppModules\RecruitPlus\Services\Importer::MAX_RESUMES]) }}</span>
                    </div>
                </div>
            </div>

            <div class="p-20 d-none" data-step="check"></div>
            <div class="p-20 d-none" data-step="done"></div>

            <div class="px-4 pb-2 f-13 text-dark-grey" id="rp-progress" role="status" aria-live="polite"></div>
            <x-form-actions>
                <button type="button" class="btn-primary rounded f-14 p-2 mr-3" id="rp-check"><i class="fa fa-search mr-1"></i>{{ __('Check') }}</button>
                <button type="button" class="btn-primary rounded f-14 p-2 mr-3 d-none" id="rp-run"><i class="fa fa-check mr-1"></i>{{ __('Import') }}</button>
                <button type="button" class="btn-secondary rounded f-14 p-2 mr-3 d-none" id="rp-back">{{ __('Back') }}</button>
                <x-forms.button-secondary id="rp-close">{{ __('Close') }}</x-forms.button-secondary>
            </x-form-actions>
        </div>
    </div>
</div>

@include('recruitment.partials.submit-js')

<script>
    $(function () {
        var root = $('#rp-import'), token = null, saved = false, busy = false;
        var text = {
            sending: @js(__('Uploading resume :v1 of :v2 …')), reading: @js(__('Reading …')), importing: @js(__('Importing :v1 of :v2 …')),
            choose: @js(__('Choose the sheet, the resumes, or both.')), tick: @js(__('Tick at least one candidate.')), failed: @js(__('Something went wrong. Try again.')),
            unused: @js(__('Not used:')), imported: @js(__('New candidates')), updated: @js(__('Added to existing candidates')), seen: @js(__('Already imported before')), bad: @js(__('Could not be saved')),
            see: @js(__('See them under Incoming Applications'))
        };
        var fill = function (t, a, b) { return t.replace(':v1', a).replace(':v2', b); };
        var say = function (t) { $('#rp-progress').text(t || ''); };
        var problem = function (message) { Swal.fire({ icon: 'error', text: message || text.failed, toast: true, position: 'top-end', timer: 5000, showConfirmButton: false }); };

        function step(name) {
            root.find('[data-step]').addClass('d-none').filter('[data-step="' + name + '"]').removeClass('d-none');
            $('#rp-check').toggleClass('d-none', name !== 'choose');
            $('#rp-run, #rp-back').toggleClass('d-none', name !== 'check');
        }

        function setBusy(on) {
            busy = on;
            root.find('#rp-check, #rp-run, #rp-back').prop('disabled', on);
            if (!on) { say(''); }
        }

        // One request; a refusal is shown and ends the chain
        function send(url, data) {
            data.append('_token', '{{ csrf_token() }}');
            return $.ajax({ url: url, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json' }).then(function (r) {
                if (r.status !== 'success') { return $.Deferred().reject({ shown: r.message }); }
                return r;
            });
        }

        function ended(e) {
            setBusy(false);
            problem((e && e.shown) || (e && e.responseJSON && e.responseJSON.message));
        }

        $('#rp-check').on('click', function () {
            var sheet = $('#rp-sheet')[0].files[0], resumes = Array.prototype.slice.call($('#rp-resumes')[0].files, 0, {{ \AppModules\RecruitPlus\Services\Importer::MAX_RESUMES }});
            if (busy) { return; }
            if (!sheet && !resumes.length) { problem(text.choose); return; }

            var start = new FormData(), unused = [];
            start.append('source', $('#rp-source').val());
            start.append('position_id', $('#rp-position').val());
            start.append('has_resumes', resumes.length ? 1 : 0);
            if (sheet) { start.append('sheet', sheet); }
            setBusy(true);
            say(text.reading);

            send('{{ route('recruitment.import.start') }}', start).then(function (r) {
                token = r.token;
                var chain = $.Deferred().resolve();
                resumes.forEach(function (file, i) {
                    chain = chain.then(function () {
                        var one = new FormData();
                        one.append('token', token);
                        one.append('resume', file);
                        say(fill(text.sending, i + 1, resumes.length));
                        return send('{{ route('recruitment.import.resume') }}', one).then(function (answer) {
                            if (answer.problem) { unused.push(file.name + ' — ' + answer.problem); }
                        }, function (e) {
                            // too large for the server: this file only
                            if (e && e.status === 413) { unused.push(file.name); return $.Deferred().resolve(); }
                            return $.Deferred().reject(e);
                        });
                    });
                });
                return chain;
            }).then(function () {
                var data = new FormData();
                data.append('token', token);
                say(text.reading);
                return send('{{ route('recruitment.import.preview') }}', data);
            }).then(function (r) {
                setBusy(false);
                var box = root.find('[data-step="check"]').html(r.html);
                if (unused.length) { box.prepend($('<div class="alert alert-warning f-13"></div>').append($('<b></b>').text(text.unused), $('<div style="white-space: pre-line"></div>').text(unused.join('\n')))); }
                step('check');
                count();
            }, ended);
        });

        function ticked() { return root.find('.rp-tick:checked').map(function () { return this.value; }).get(); }
        function count() { $('#rp-run').html('<i class="fa fa-check mr-1"></i>' + @js(e(__('Import'))) + ' (' + ticked().length + ')'); }

        root.on('change', '.rp-tick', count);
        root.on('change', '#rp-all', function () { root.find('.rp-tick:not(:disabled)').prop('checked', this.checked); count(); });
        $('#rp-back').on('click', function () { step('choose'); });

        $('#rp-run').on('click', function () {
            var rows = ticked(), total = rows.length, sum = { imported: 0, updated: 0, seen: 0, failed: 0 }, done = 0;
            if (busy) { return; }
            if (!total) { problem(text.tick); return; }
            setBusy(true);

            (function next() {
                var part = rows.splice(0, {{ \AppModules\RecruitPlus\Http\Controllers\ImportController::BATCH }}), data = new FormData();
                say(fill(text.importing, Math.min(done + part.length, total), total));
                data.append('token', token);
                data.append('rows', part.join(','));
                data.append('last', rows.length ? 0 : 1);

                send('{{ route('recruitment.import.run') }}', data).then(function (r) {
                    $.each(r.result, function (k, n) { sum[k] += n; });
                    saved = true;
                    done += part.length;
                    if (rows.length) { next(); return; }
                    setBusy(false);

                    var list = $('<div></div>');
                    [['imported', text.imported], ['updated', text.updated], ['seen', text.seen], ['failed', text.bad]].forEach(function (x) {
                        if (sum[x[0]] || x[0] === 'imported') { list.append($('<div class="d-flex justify-content-between border-bottom py-2 f-14"></div>').append($('<span></span>').text(x[1]), $('<b></b>').text(sum[x[0]]))); }
                    });
                    @if ($canSettings)
                        list.append($('<a class="d-inline-block mt-3 f-13"></a>').attr('href', '{{ route('recruitment-settings.inbox', ['channel' => 'import']) }}').text(text.see));
                    @endif
                    root.find('[data-step="done"]').empty().append(list);
                    step('done');
                }, ended);
            })();
        });

        $('#rp-close').on('click', function () {
            if (saved) { PageSwap.reload(); } else { recruitClose('{{ route('candidates.index') }}'); }
        });
        if (typeof init === 'function') { init(RIGHT_MODAL); }
    });
</script>
