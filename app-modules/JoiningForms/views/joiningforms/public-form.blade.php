{{-- The joining form behind its link (JoiningFormPageController): English, nobody is signed in. Saved as it goes. --}}
@extends('joiningforms::layout')
@section('title', 'Joining form')
@section('head')@include('joiningforms::public-form-css')@endsection

@section('content')
    @php
        use AppModules\JoiningForms\Services\FormFields;
        $val = fn ($key) => (string) ($data[$key] ?? '');
        $stepKeys = array_keys($steps);
        $codes = $countries->filter(fn ($c) => $c->phonecode)->sortBy('nicename')->unique('phonecode');
        // How it looks only: the fields and their rules are in FormFields
        $intro = ['personal' => 'As written on your PAN and Aadhaar.', 'contact' => 'How we reach you, and who to call in an emergency.', 'bank' => 'Your salary is paid into this account.',
            'work' => 'Optional. Leave it empty if it does not apply to you.', 'documents' => 'PDF, JPG or PNG, up to 5 MB each. Photos from your phone are fine.', 'declare' => 'Look through your answers, then sign and send.'];
        $groups = ['salutation' => 'Your name', 'date_of_birth' => 'About you', 'pan_number' => 'Identity', 'about_me' => 'In your own words', 'personal_email' => 'How to reach you', 'address' => 'Where you live',
            'personal_account_number' => 'Salary account', 'pf_account_number' => 'PF and ESI'];
        $span = ['salutation' => 2, 'first_name' => 4, 'middle_name' => 3, 'last_name' => 3, 'about_me' => 12, 'candidate_signature' => 12]
            + array_fill_keys(['pan_number', 'aadhar_card_number', 'address', 'permanent_address', 'personal_account_number', 'personal_account_number_confirmation', 'ifsc_code', 'pf_account_number', 'esi_number',
                'passport_number', 'passport_date_of_issue', 'passport_place_of_issue', 'passport_valid_up_to', 'joining', 'leaving'], 6);
        $docIcons = ['photo' => 'personal', 'bank_proof' => 'bank', 'experience_letter' => 'work', 'relieving_letter' => 'work'];
    @endphp
    <div class="hero"><div class="wide-wrap">
        <small>Employee joining form</small>
        <h1>Welcome, {{ $form->name }}</h1>
        <p>We are glad you are joining {{ $company->company_name }}. Please fill in your details and attach your documents. Fields marked * are needed.</p>
        <div class="facts"><span>@include('joiningforms::icon', ['i' => 'save']) Your answers are saved as you go</span><span>@include('joiningforms::icon', ['i' => 'clock']) The link works until {{ $until }}</span></div>
        @if ($form->returned_at && $form->note)<div class="note"><b>HR asked you to correct this:</b><br>{!! nl2br(e($form->note)) !!}</div>@endif
    </div></div>

    <div class="wide-wrap"><div class="cols">
    <nav class="card side" aria-label="Steps">
        <div class="prog"><div><span>Needed details</span><span id="jf-percent">0%</span></div><span class="bar"><i id="jf-bar"></i></span></div>
        <ol class="steps">
            @foreach ($steps as $key => [$title])<li><button type="button" data-go="{{ $key }}"><span class="dot">@include('joiningforms::icon', ['i' => $key])</span><span><strong>{{ $title }}</strong><em></em></span></button></li>@endforeach
        </ol>
    </nav>

    <form id="jf" class="card main" novalidate autocomplete="on">
        <div class="errors" role="alert" id="jf-errors" hidden></div>
        @foreach ($steps as $step => [$title, $fields])
            <section class="step" data-step="{{ $step }}" @if (!$loop->first) hidden @endif>
                <div class="step-head"><span class="badge">@include('joiningforms::icon', ['i' => $step])</span><div><h2 tabindex="-1">{{ $title }}</h2><p>{{ $intro[$step] ?? '' }}</p></div></div>
                <div class="body">

                @if ($step === 'work')
                    <div class="sub gap first"><h3>Where you have worked</h3><p>Newest first. Leave this out if this is your first job.</p></div>
                    <div data-rows="experience"></div>
                    <button type="button" class="link add" data-add="experience">+ Add a company</button>
                    <div class="sub gap"><h3>Passport</h3><p>Only if you have one.</p></div>
                @endif

                @if ($step === 'declare')<div id="jf-summary"></div><div class="sign">@endif

                <div class="g">
                    @foreach ($fields as $key => [$label, $type, $required, $opt])
                        @continue($key === 'country_phonecode')
                        @isset($groups[$key])<div class="sub {{ $loop->first ? 'first' : '' }}"><h3>{{ $groups[$key] }}</h3></div>@endisset
                        <div class="s{{ $span[$key] ?? 4 }}" data-box="{{ $key }}">
                            <label for="{{ $key }}">{{ $label }}@if ($required || $key === 'marriage_anniversary_date') <span class="req" aria-hidden="true">*</span>@endif</label>
                            @if ($type === 'select')
                                <select id="{{ $key }}" name="{{ $key }}"><option value="">Choose</option>@foreach ($opt as $v => $text)<option value="{{ $v }}" @selected($val($key) === (string) $v)>{{ $text }}</option>@endforeach</select>
                            @elseif ($type === 'country')
                                <select id="{{ $key }}" name="{{ $key }}" autocomplete="country-name"><option value="">Choose</option>@foreach ($countries->sortBy('nicename') as $c)<option value="{{ $c->id }}" @selected($val($key) === (string) $c->id)>{{ $c->nicename }}</option>@endforeach</select>
                            @elseif ($type === 'textarea')
                                <textarea id="{{ $key }}" name="{{ $key }}" rows="3" maxlength="{{ $opt['max'] }}">{{ $val($key) }}</textarea>
                                @if ($key === 'permanent_address')<label class="check"><input type="checkbox" id="same-address"><span>Same as communication address</span></label>@endif
                            @elseif ($key === 'mobile')
                                <div class="phone">
                                    <select id="country_phonecode" name="country_phonecode" aria-label="Country code">@foreach ($codes as $c)<option value="{{ $c->phonecode }}" @selected(($val('country_phonecode') ?: '91') === (string) $c->phonecode)>+{{ $c->phonecode }}</option>@endforeach</select>
                                    <input type="tel" id="mobile" name="mobile" value="{{ $val($key) }}" maxlength="15" inputmode="numeric" autocomplete="tel-national">
                                </div>
                            @else
                                <input type="{{ $type }}" id="{{ $key }}" name="{{ $key }}" value="{{ $val($key) }}" autocomplete="{{ $opt['auto'] ?? 'off' }}"
                                    @isset($opt['max']) maxlength="{{ $opt['max'] }}" @endisset @if (!empty($opt['digits'])) inputmode="numeric" data-digits @endif @if (!empty($opt['upper'])) data-upper autocapitalize="characters" spellcheck="false" @endif
                                    @if ($key === 'personal_account_number_confirmation') onpaste="return false" @endif>
                            @endif
                            @if (!empty($opt['hint']))<div class="hint">{{ $opt['hint'] }}</div>@endif
                            @if ($key === 'ifsc_code')<div id="ifsc-result" role="status"></div>@endif
                            <div class="error" data-error="{{ $key }}"></div>
                        </div>
                    @endforeach
                </div>

                @if ($step === 'contact')
                    <div class="sub gap"><h3>Emergency contacts <span class="req">*</span></h3><p>Someone we can call if something happens to you at work.</p></div>
                    <div data-rows="contacts"></div>
                    <div class="error" data-error="contacts"></div>
                    <button type="button" class="link add" data-add="contacts">+ Add another person</button>
                @endif

                @if ($step === 'documents')
                    @foreach (['Needed' => true, 'If you have them' => false] as $heading => $need)
                    <div class="sub gap {{ $need ? 'first' : '' }}"><h3>{{ $heading }}</h3></div>
                    <div class="docs">
                        @foreach (array_filter(FormFields::DOCUMENTS, fn ($d) => $d[1] === $need) as $kind => [$label, $required, , $hint])
                            <div class="doc" data-doc="{{ $kind }}">
                                <div class="doc-top"><span class="dot">@include('joiningforms::icon', ['i' => $docIcons[$kind] ?? 'documents'])</span>
                                    <div><b>{{ $label }}</b>@if ($required) <span class="req">*</span>@endif
                                    @if ($hint)<div class="hint">{{ $hint }}</div>@endif</div></div>
                                <ul>@foreach ($files->get($kind, []) as $f)<li data-file="{{ $f->id }}">@if ($kind === 'photo')<img src="{{ route('joining-form.file', [$token, $f->id]) }}" alt="">@endif<a href="{{ route('joining-form.file', [$token, $f->id]) }}" target="_blank" rel="noopener">{{ $f->filename }}</a><button type="button" class="link" data-remove="{{ $f->id }}" aria-label="Remove {{ $f->filename }}">Remove</button></li>@endforeach</ul>
                                <label class="pick">@include('joiningforms::icon', ['i' => 'upload'])<span>{{ $kind === 'photo' ? 'Choose a photo' : 'Choose files' }}</span><input type="file" data-kind="{{ $kind }}" aria-label="{{ $label }}" accept="{{ $kind === 'photo' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png' }}" @if ($kind !== 'photo') multiple @endif></label>
                                <div class="error" data-error="file_{{ $kind }}" role="status"></div>
                            </div>
                        @endforeach
                    </div>
                    @endforeach
                @endif

                @if ($step === 'declare')
                    <label class="check" style="margin-top: 16px"><input type="checkbox" name="consent" id="consent" value="1">
                        <span>The details and documents I have given are true. I agree that {{ $company->company_name }} keeps them to employ and pay me.</span></label>
                    <div class="error" data-error="consent"></div></div>
                @endif
                </div>

                <div class="foot">
                    @if ($loop->first)<span></span>@else<button type="button" class="btn plain" data-go="{{ $stepKeys[$loop->index - 1] }}">Back</button>@endif
                    <span class="muted" data-saved role="status"></span>
                    @if ($loop->last)<button type="submit" class="btn" id="jf-submit">Send to HR</button>
                    @else<button type="button" class="btn" data-go="{{ $stepKeys[$loop->index + 1] }}">Save and continue</button>@endif
                </div>
            </section>
        @endforeach
    </form>
    </div></div>

    @foreach (['contacts' => FormFields::CONTACT, 'experience' => FormFields::EXPERIENCE] as $list => $columns)
        <template id="row-{{ $list }}">
            <div class="row">
                <div class="row-head"><b>{{ $list === 'contacts' ? 'Person' : 'Company' }}</b><button type="button" class="link" data-drop>Remove</button></div>
                <div class="g">
                    @foreach ($columns as $key => [$label, $type, $required, $max])
                        <div class="s{{ $span[$key] ?? 4 }}"><label>{{ $label }}@if ($required) <span class="req" aria-hidden="true">*</span>@endif
                            @if ($type === 'select')<select data-col="{{ $key }}"><option value="">Choose</option>@foreach (FormFields::RELATIONS as $r)<option>{{ $r }}</option>@endforeach</select>
                            @else<input type="{{ $type }}" data-col="{{ $key }}" maxlength="{{ $max }}">@endif</label>
                            <div class="error"></div></div>
                    @endforeach
                </div>
            </div>
        </template>
    @endforeach

    <script>
    (function () {
        var base = @js(route('joining-form.show', $token)), start = @js(['contacts' => $data['contacts'] ?? [], 'experience' => $data['experience'] ?? []]);
        var maxRows = {{ FormFields::MAX_ROWS }}, steps = @js($stepKeys), form = document.getElementById('jf');
        var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
        var current = steps[0], dirty = false, saving = null, sent = false, uploads = 0;

        /* ---- rows that repeat ---- */
        function addRow(list, values) {
            var box = $('[data-rows=' + list + ']');
            if (box.children.length >= maxRows) { return; }
            var row = $('#row-' + list).content.firstElementChild.cloneNode(true);
            $$('[data-col]', row).forEach(function (el) { el.value = (values || {})[el.dataset.col] || ''; });
            $('[data-drop]', row).addEventListener('click', function () { row.remove(); changed(); if (list === 'contacts' && !box.children.length) { addRow(list); } });
            box.appendChild(row);
            return row;
        }
        ['contacts', 'experience'].forEach(function (list) {
            start[list].forEach(function (v) { addRow(list, v); });
            $('[data-add=' + list + ']').addEventListener('click', function () { var r = addRow(list); if (r) { $('[data-col]', r).focus(); } });
        });
        if (!start.contacts.length) { addRow('contacts'); }

        /* ---- what is filled in ---- */
        function collect() {
            var out = {};
            $$('input[name], select[name], textarea[name]', form).forEach(function (el) { out[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; });
            ['contacts', 'experience'].forEach(function (list) {
                out[list] = $$('[data-rows=' + list + '] > .row').map(function (row) { var r = {}; $$('[data-col]', row).forEach(function (el) { r[el.dataset.col] = el.value; }); return r; });
            });
            return out;
        }
        function post(path, body) {
            var files = body instanceof FormData;
            return fetch(base + path, { method: 'POST', headers: files ? { Accept: 'application/json' } : { Accept: 'application/json', 'Content-Type': 'application/json' }, body: files ? body : JSON.stringify(body || {}) })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { d.status_code = r.status; return d; }); });
        }
        function say(text) { $$('[data-saved]').forEach(function (el) { el.textContent = text; }); }
        function problem(d) { return d.message && d.status_code !== 429 && d.status_code < 500 ? d.message : 'This did not go through. Please try again in a minute.'; }
        function save() {
            if (sent || !dirty) { return Promise.resolve(); }
            dirty = false; say('Saving …');
            return saving = post('/save', collect()).then(function (d) {
                if (d.ok) { say('Saved'); } else { dirty = true; say(problem(d)); }
            }, function () { dirty = true; say('Not saved: no connection.'); });
        }
        var timer;
        function changed() { progress(); dirty = true; clearTimeout(timer); timer = setTimeout(save, 4000); }
        form.addEventListener('input', function (e) {
            var el = e.target;
            if (el.type === 'file') { return; }
            if (el.hasAttribute('data-digits') || el.name === 'mobile') { var d = el.value.replace(/[^0-9]/g, ''); if (d !== el.value) { el.value = d; } }
            if (el.hasAttribute('data-upper')) { var at = el.selectionStart; el.value = el.value.toUpperCase().replace(/\s/g, ''); try { el.setSelectionRange(at, at); } catch (x) {} }
            mark(el, '');
            changed();
        });
        window.addEventListener('beforeunload', function (e) { if (!sent && (dirty || uploads)) { e.preventDefault(); e.returnValue = ''; } });

        /* ---- how far: the needed answers that are there (whether they are right is checked on sending) ---- */
        function needed(step) {
            var s = $('[data-step=' + step + ']'), all = 0, have = 0, count = function (there) { all++; if (there) { have++; } };
            $$('[data-box]', s).forEach(function (b) { if (!b.hidden && $('label .req', b)) { count($('#' + b.dataset.box).value.trim()); } });
            if (step === 'contact') { $$('[data-rows=contacts] > .row [data-col]', s).forEach(function (el) { count(el.value.trim()); }); }
            $$('.doc', s).forEach(function (d) { if ($('.req', d)) { count($('li', d)); } });
            return { all: all, left: all - have };
        }
        function progress() {
            var all = 0, left = 0;
            steps.forEach(function (step) {
                var n = needed(step), b = $('.steps [data-go=' + step + ']');
                if (step === 'declare') { $('em', b).textContent = 'Sign and submit'; return; }
                all += n.all; left += n.left;
                b.classList.toggle('full', n.all > 0 && !n.left);
                $('em', b).textContent = !n.all ? 'Optional' : (n.left ? (n.all - n.left) + ' of ' + n.all + ' filled in' : 'Filled in');
            });
            var p = all ? Math.floor((all - left) * 100 / all) : 100;
            $('#jf-percent').textContent = p + '%'; $('#jf-bar').style.width = p + '%';
            return left;
        }

        /* ---- steps ---- */
        function go(step, quiet) {
            current = step;
            $$('.step').forEach(function (s) { s.hidden = s.dataset.step !== step; });
            $$('.steps button').forEach(function (b) { if (b.dataset.go === step) { b.setAttribute('aria-current', 'step'); b.scrollIntoView({ block: 'nearest', inline: 'center' }); } else { b.removeAttribute('aria-current'); } });
            if (step === 'declare') { summary(); }
            if (!quiet) { (window.innerWidth > 960 ? form : $('.side')).scrollIntoView({ block: 'start' }); $('[data-step=' + step + '] h2').focus({ preventScroll: true }); }
        }
        $$('[data-go]').forEach(function (b) { b.addEventListener('click', function () { save(); go(b.dataset.go); }); });

        /* ---- messages at the fields ---- */
        function mark(el, text) {
            var box = el.closest('[data-box]') || el.parentNode.parentNode, spot = $('.error', box);
            if (text) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); }
            if (spot && (el.dataset.col || el.closest('[data-box]') || el.name === 'consent')) { spot.textContent = text; }
            if (el.name === 'consent') { $('[data-error=consent]').textContent = text; }
        }
        function clear() {
            $$('.error', form).forEach(function (e) { e.textContent = ''; }); $$('[aria-invalid]', form).forEach(function (e) { e.removeAttribute('aria-invalid'); });
            $$('.bad').forEach(function (e) { e.classList.remove('bad'); }); $('#jf-errors').hidden = true;
        }
        function showErrors(errors) {
            var first = null, count = 0;
            clear();
            Object.keys(errors).forEach(function (key) {
                var p = key.split('.'), el = null, section;
                if (p.length === 3) { var row = $$('[data-rows=' + p[0] + '] > .row')[p[1]]; el = row && $('[data-col=' + p[2] + ']', row); }
                else { el = form.elements[key] || null; }
                if (el) { mark(el, errors[key]); section = el.closest('.step'); }
                else {
                    var spot = $('[data-error="' + key + '"]');
                    if (!spot) { return; }
                    spot.textContent = errors[key]; section = spot.closest('.step');
                    var doc = spot.closest('.doc'); if (doc) { doc.classList.add('bad'); }
                }
                count++;
                $('.steps [data-go=' + section.dataset.step + ']').classList.add('bad');
                if (first === null || steps.indexOf(section.dataset.step) < steps.indexOf(first)) { first = section.dataset.step; }
            });
            if (first) {
                go(first);
                $('#jf-errors').textContent = count === 1 ? 'One thing still needs your attention. It is marked below.' : count + ' things still need your attention. The steps in red have them.';
                $('#jf-errors').hidden = false;
                var bad = $('[data-step=' + first + '] [aria-invalid]'); if (bad) { bad.focus(); }
            }
        }

        /* ---- small helps ---- */
        var married = function () { $('[data-box=marriage_anniversary_date]').hidden = $('#marital_status').value !== 'married'; progress(); };
        $('#marital_status').addEventListener('change', married); married();
        var same = $('#same-address');
        same.addEventListener('change', function () { if (same.checked) { $('#permanent_address').value = $('#address').value; mark($('#permanent_address'), ''); changed(); } });
        $('#address').addEventListener('input', function () { if (same.checked) { $('#permanent_address').value = this.value; } });
        $('#permanent_address').addEventListener('input', function () { same.checked = false; });
        var ifsc = $('#ifsc_code'), bank = $('#ifsc-result'), asked = '';
        function lookup() {
            var code = ifsc.value;
            if (!/^[A-Z]{4}0[A-Z0-9]{6}$/.test(code)) { bank.textContent = ''; asked = ''; return; }
            if (asked === code) { return; }
            asked = code; bank.className = 'hint'; bank.textContent = 'Checking …';
            fetch(base + '/ifsc/' + code, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
                if (ifsc.value !== code) { return; }
                bank.className = d.status === 'valid' ? 'ok' : (d.status === 'invalid' ? 'error' : 'hint'); bank.textContent = d.status === 'valid' || d.status === 'invalid' ? d.message : '';
            }, function () { bank.textContent = ''; });
        }
        ifsc.addEventListener('input', lookup); lookup();

        /* ---- documents: sent one by one as they are chosen ---- */
        // A large photo is made smaller first: phones take 5-10 MB ones
        function smaller(file) {
            if (!/^image\/(jpeg|png)$/.test(file.type) || file.size < 1200 * 1024 || !window.createImageBitmap) { return Promise.resolve(file); }
            return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
                var k = Math.min(1, 2000 / Math.max(img.width, img.height)), c = document.createElement('canvas');
                c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
                var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
                return new Promise(function (done) { c.toBlob(function (b) { done(b && b.size < file.size ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', .85); });
            }).catch(function () { return file; });
        }
        function listed(kind, d) {
            var ul = $('[data-doc=' + kind + '] ul'), li = document.createElement('li'), a = document.createElement('a'), b = document.createElement('button');
            if (kind === 'photo') { ul.textContent = ''; }
            li.dataset.file = d.id; a.href = d.url; a.target = '_blank'; a.rel = 'noopener'; a.textContent = d.name;
            b.type = 'button'; b.className = 'link'; b.dataset.remove = d.id; b.textContent = 'Remove'; b.setAttribute('aria-label', 'Remove ' + d.name);
            if (kind === 'photo') { var img = document.createElement('img'); img.src = d.url; img.alt = ''; li.append(img); }
            li.append(a, b); ul.append(li); progress();
        }
        $$('input[type=file]', form).forEach(function (input) {
            input.addEventListener('change', function () {
                var kind = input.dataset.kind, box = input.closest('.doc'), spot = $('.error', box), text = $('.pick span', box), bad = [];
                var files = Array.prototype.slice.call(input.files);
                if (!files.length) { return; }
                var was = text.textContent; input.disabled = true; uploads++; text.textContent = 'Uploading …'; spot.textContent = ''; box.classList.remove('bad');
                files.reduce(function (before, file) {
                    return before.then(function () { return smaller(file); }).then(function (f) {
                        if (f.size > 5 * 1024 * 1024) { bad.push(file.name + ': a file can be at most 5 MB.'); return; }
                        var body = new FormData(); body.append('kind', kind); body.append('file', f, f.name);
                        return post('/files', body).then(function (d) { if (d.id) { listed(kind, d); } else { bad.push(file.name + ': ' + (d.status_code === 413 ? 'this file is too large.' : problem(d))); } },
                            function () { bad.push(file.name + ': no connection, please try again.'); });
                    });
                }, Promise.resolve()).then(function () { spot.textContent = bad.join(' '); input.value = ''; input.disabled = false; uploads--; text.textContent = was; });
            });
            // a file dropped on the card is the same as choosing it
            var card = input.closest('.doc');
            ['dragover', 'dragleave', 'drop'].forEach(function (name) {
                card.addEventListener(name, function (e) {
                    e.preventDefault(); card.classList.toggle('over', name === 'dragover');
                    if (name !== 'drop' || input.disabled || !e.dataTransfer.files.length) { return; }
                    if (!input.multiple && e.dataTransfer.files.length > 1) { $('.error', card).textContent = 'Please drop one photo only.'; return; }
                    input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change'));
                });
            });
        });
        form.addEventListener('click', function (e) {
            var b = e.target.closest('[data-remove]');
            if (!b) { return; }
            b.disabled = true;
            post('/files/' + b.dataset.remove + '/remove').then(function (d) { if (d.ok) { b.closest('li').remove(); progress(); } else { b.disabled = false; say(problem(d)); } }, function () { b.disabled = false; });
        });

        /* ---- a look at everything before sending ---- */
        function summary() {
            var box = $('#jf-summary'), left = progress(), top = document.createElement('div');
            box.textContent = ''; top.className = left ? 'state miss' : 'state';
            top.textContent = left ? (left === 1 ? 'One needed answer is still missing. Please add it before you send.' : left + ' needed answers are still missing. Please add them before you send.') : 'Everything needed is filled in. Please read it once more, then sign below.';
            box.append(top);
            $$('.step').forEach(function (s) {
                if (s.dataset.step === 'declare') { return; }
                var card = document.createElement('div'), head = document.createElement('div'), dl = document.createElement('dl'), h = document.createElement('h3'), tag = document.createElement('span'), edit = document.createElement('button'), n = needed(s.dataset.step);
                card.className = 'sum-card'; head.className = 'sum-head'; dl.className = 'sum'; h.textContent = $('h2', s).textContent;
                tag.className = 'tag' + (n.left ? ' miss' : (n.all ? '' : ' opt')); tag.textContent = n.left ? n.left + ' missing' : (n.all ? 'Filled in' : 'Optional');
                edit.type = 'button'; edit.className = 'link'; edit.textContent = 'Change'; edit.setAttribute('aria-label', 'Change ' + h.textContent); edit.addEventListener('click', function () { go(s.dataset.step); });
                var put = function (label, value) { var d = document.createElement('div'), t = document.createElement('dt'), v = document.createElement('dd'); t.textContent = label.replace('*', '').trim(); v.textContent = value || 'Missing'; if (!value) { v.className = 'miss'; } d.append(t, v); dl.append(d); };
                if (s.dataset.step === 'documents') {
                    $$('.doc', s).forEach(function (d) { var names = $$('li a', d).map(function (a) { return a.textContent; }); if (names.length || $('.req', d)) { put($('b', d).textContent, names.join(', ')); } });
                } else {
                    $$('[data-box]', s).forEach(function (b) {
                        var el = $('#' + b.dataset.box);
                        if (b.hidden || (b.dataset.box === 'personal_account_number_confirmation' && el.value)) { return; }
                        var v = el.tagName === 'SELECT' ? (el.value ? el.selectedOptions[0].textContent : '') : (el.type === 'date' && el.value ? el.value.split('-').reverse().join('-') : el.value.trim());
                        if (v || $('label .req', b)) { put($('label', b).textContent, b.dataset.box === 'mobile' && v ? '+' + $('#country_phonecode').value + ' ' + v : v); }
                    });
                    $$('[data-rows] > .row', s).forEach(function (r) {
                        var contact = r.parentNode.dataset.rows === 'contacts', v = $$('[data-col]', r).map(function (el) { return el.type === 'date' && el.value ? el.value.split('-').reverse().join('-') : el.value.trim(); }).filter(Boolean);
                        if (v.length || contact) { put(contact ? 'Emergency contact' : 'Worked at', v.join(', ')); }
                    });
                }
                if (!dl.children.length) { var none = document.createElement('p'); none.textContent = 'Nothing added.'; dl.append(none); }
                head.append(h, tag, edit); card.append(head, dl); box.append(card);
            });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (current !== 'declare') { save(); go(steps[steps.indexOf(current) + 1]); return; }   // Enter in a field
            var button = $('#jf-submit');
            if (uploads) { say('Please wait until the files are uploaded.'); return; }
            button.disabled = true; button.textContent = 'Sending …'; clearTimeout(timer); say('');
            Promise.resolve(saving).then(function () { return post('', collect()); }).then(function (d) {
                if (d.ok) { sent = true; location.replace(base); return; }
                if (d.errors) { showErrors(d.errors); } else { say(problem(d)); }
                button.disabled = false; button.textContent = 'Send to HR';
            }, function () { say('Not sent: no connection. Please try again.'); button.disabled = false; button.textContent = 'Send to HR'; });
        });
        progress(); go(steps[0], true);
    })();
    </script>
@endsection
