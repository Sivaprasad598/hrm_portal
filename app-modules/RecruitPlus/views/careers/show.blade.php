@extends('recruitplus::careers.layout')
@section('title', $position->title)
@section('description', \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $position->description)) ?: 'Apply for ' . $position->title . ' at ' . $company->company_name, 150))
@section('head')
    <link rel="canonical" href="{{ route('careers.show', $position->code) }}">
    {{-- < and & as \u escapes: the text can never close the script --}}
    <script type="application/ld+json">{!! json_encode($json, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('content')
    @php
        $field = fn ($name) => is_scalar($old[$name] ?? null) ? $old[$name] : '';
        $inputs = [['name', 'Full name *', 'text', 'name'], ['email', 'Email *', 'email', 'email'], ['mobile', 'Mobile number *', 'tel', 'tel'], ['current_location', 'Current location', 'text', 'address-level2'],
            ['total_experience', 'Experience (years)', 'number', 'off'], ['notice_period_days', 'Notice period (days)', 'number', 'off'], ['current_company', 'Current company', 'text', 'organization'], ['current_designation', 'Current designation', 'text', 'organization-title']];
    @endphp
    <p><a href="{{ route('careers.index', array_filter(['src' => $src])) }}">&larr; All open positions</a></p>

    @if ($done)
        <div class="card" role="status">
            <h1>Thank you for applying</h1>
            <p class="muted">We have received your application for {{ $position->title }}. If your profile fits, our HR team will contact you.</p>
            <a class="btn" href="{{ route('careers.index') }}">See the other positions</a>
        </div>
    @else
        <div class="card">
            <h1>{{ $position->title }}</h1>
            <div class="facts">
                @foreach (array_filter([$position->location ?: $position->branch?->branch_name, \App\Models\JobPosition::TYPES[$position->employment_type] ?? null, $position->experienceText(),
                    $setting->careers_show_salary ? $position->salaryText() : null, $position->openings > 1 ? $position->openings . ' openings' : null,
                    $position->closing_date ? 'Apply by ' . $position->closing_date->format('d M Y') : null]) as $fact)<span>{{ $fact }}</span>@endforeach
            </div>
            @if ($position->description)<div class="pre" style="margin-top: 18px">{{ $position->description }}</div>@endif
            @if ($position->skills)<p style="margin: 18px 0 0"><b>Skills:</b> {{ $position->skills }}</p>@endif
        </div>

        <div class="card" id="apply">
            <h2>Apply for this position</h2>
            @if ($errors_list)
                <div class="errors" role="alert">{{ $errors_list['form'] ?? 'Please correct the marked fields.' }}@if (!isset($errors_list['form'])) Attach your resume again: the browser does not keep it.@endif</div>
            @endif
            <form method="POST" action="{{ route('careers.apply', $position->code) }}#apply" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="stamp" value="{{ $stamp }}">
                <input type="hidden" name="src" value="{{ $src }}">
                <div class="off" aria-hidden="true"><label>Website <input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
                <div class="grid">
                    @foreach ($inputs as [$name, $label, $type, $auto])
                        <div>
                            <label for="{{ $name }}">{{ $label }}</label>
                            <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ $field($name) }}" autocomplete="{{ $auto }}" maxlength="150" @required(str_ends_with($label, '*'))
                                @if ($type === 'number') min="0" max="{{ $name === 'total_experience' ? 60 : 365 }}" step="{{ $name === 'total_experience' ? '0.5' : '1' }}" @endif
                                @isset($errors_list[$name]) aria-invalid="true" aria-describedby="{{ $name }}-error" @endisset>
                            @isset($errors_list[$name])<div class="error" id="{{ $name }}-error">{{ $errors_list[$name] }}</div>@endisset
                        </div>
                    @endforeach
                    <div class="wide">
                        <label for="resume">Resume (PDF or Word, up to 5 MB) *</label>
                        <input type="file" id="resume" name="resume" accept=".pdf,.doc,.docx" required>
                        @isset($errors_list['resume'])<div class="error">{{ $errors_list['resume'] }}</div>@endisset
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
                    <div class="wide"><button type="submit" class="btn">Send application</button></div>
                </div>
            </form>
        </div>
        <script>
            document.querySelector('#apply form').addEventListener('submit', function () {
                var b = this.querySelector('button');
                b.disabled = true;
                b.textContent = 'Sending …';
                // Back in the browser brings the page back with the button as it was left
                window.addEventListener('pageshow', function () { b.disabled = false; b.textContent = 'Send application'; });
            });
        </script>
    @endif
@endsection
