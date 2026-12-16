{{-- The form behind a form link (FormLinkPageController): English, nobody is signed in --}}
@extends('recruitplus::careers.layout')
@section('title', 'Your details')
@section('description', 'Candidate details form')
@section('head')<meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">
    <style>input[readonly] { background: #f2f4f7 !important; color: #475467; } .btn:disabled { opacity: .65; }</style>@endsection

@section('content')
    @php
        $field = fn ($name) => is_scalar($old[$name] ?? null) ? $old[$name] : '';
        // name, label, type, autocomplete, highest, step
        $inputs = [['name', 'Full name *', 'text', 'name'], ['email', 'Email', 'email', 'email'], ['mobile', 'Mobile number *', 'tel', 'tel'], ['current_location', 'Current location', 'text', 'address-level2'],
            ['qualification', 'Highest qualification', 'text', 'off'], ['total_experience', 'Experience (years)', 'number', 'off', 60, '0.1'], ['current_company', 'Current company', 'text', 'organization'],
            ['current_designation', 'Current designation', 'text', 'organization-title'], ['current_ctc', 'Current CTC (rupees per year)', 'number', 'off', 999999999, 'any'],
            ['expected_ctc', 'Expected CTC (rupees per year)', 'number', 'off', 999999999, 'any'], ['notice_period_days', 'Notice period (days)', 'number', 'off', 365, '1'], ['skills', 'Skills (with commas)', 'text', 'off']];
    @endphp
    <div class="card">
        <h1>{{ $position ? $position->title : 'Your details' }}</h1>
        @if ($position)
            <div class="facts">
                @foreach (array_filter([$position->location ?: $position->branch?->branch_name, \App\Models\JobPosition::TYPES[$position->employment_type] ?? null, $position->experienceText()]) as $fact)<span>{{ $fact }}</span>@endforeach
            </div>
            @if ($position->description)<div class="pre" style="margin-top: 18px">{{ $position->description }}</div>@endif
        @endif
        <p class="muted" style="margin-bottom: 0">Fill in your details and attach your resume. Fields marked * are needed.</p>
    </div>

    <div class="card" id="apply">
        @if ($errors_list)
            <div class="errors" role="alert">{{ $errors_list['form'] ?? 'Please correct the marked fields.' }} Attach your resume again: the browser does not keep it.</div>
        @endif
        <form method="POST" action="{{ route('form-link.submit', $token) }}#apply" enctype="multipart/form-data">
            <div class="grid">
                @foreach ($inputs as $input)
                    @php [$name, $label, $type, $auto] = $input; @endphp
                    <div>
                        <label for="{{ $name }}">{{ $label }}</label>
                        @if ($name === 'email')
                            <input type="email" id="email" value="{{ $link->email }}" readonly>
                        @else
                            <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ $field($name) }}" autocomplete="{{ $auto }}" maxlength="{{ $name === 'skills' ? 1000 : 150 }}" @required(str_ends_with($label, '*'))
                                @if ($type === 'number') min="0" max="{{ $input[4] }}" step="{{ $input[5] }}" inputmode="decimal" @endif
                                @isset($errors_list[$name]) aria-invalid="true" aria-describedby="{{ $name }}-error" @endisset>
                        @endif
                        @isset($errors_list[$name])<div class="error" id="{{ $name }}-error">{{ $errors_list[$name] }}</div>@endisset
                    </div>
                @endforeach
                <div class="wide">
                    <label for="resume">Resume (PDF or Word, up to 5 MB) *</label>
                    <input type="file" id="resume" name="resume" accept=".pdf,.doc,.docx" required>
                    <div class="error" id="resume-error">{{ $errors_list['resume'] ?? '' }}</div>
                </div>
                <div class="wide">
                    <label for="message">Anything you would like to add</label>
                    <textarea id="message" name="message" rows="4" maxlength="5000">{{ $field('message') }}</textarea>
                    @isset($errors_list['message'])<div class="error">{{ $errors_list['message'] }}</div>@endisset
                </div>
                <div class="wide">
                    <label class="check"><input type="checkbox" name="consent" value="1" required>
                        <span>I agree that {{ $company->company_name }} keeps these details and my resume to consider me for this and similar positions.</span></label>
                    @isset($errors_list['consent'])<div class="error">{{ $errors_list['consent'] }}</div>@endisset
                </div>
                <div class="wide"><button type="submit" class="btn">Send my details</button></div>
            </div>
        </form>
    </div>
    <script>
        (function () {
            var form = document.querySelector('#apply form'), file = document.getElementById('resume'), button = form.querySelector('button');
            // Too large is said before anything is sent, so what was typed stays
            var fits = function () {
                var bad = file.files[0] && file.files[0].size > 5 * 1024 * 1024;
                document.getElementById('resume-error').textContent = bad ? 'The resume can be at most 5 MB.' : '';
                return !bad;
            };
            file.addEventListener('change', fits);
            form.addEventListener('submit', function (e) {
                if (!fits()) { e.preventDefault(); file.focus(); return; }
                button.disabled = true;
                button.textContent = 'Sending …';
            });
            window.addEventListener('pageshow', function () { button.disabled = false; button.textContent = 'Send my details'; });
        })();
    </script>
@endsection
