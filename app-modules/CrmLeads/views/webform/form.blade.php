<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?: __('Enquiry') }} · {{ $company->company_name ?? '' }}</title>
    <style>
        :root { --brand: #cb6b4f; --text: #1d2939; --muted: #667085; --line: #d0d5dd; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; color: var(--text); background: #f6f7f9; }
        .wrap { max-width: 640px; margin: 0 auto; padding: 24px 16px; }
        .card { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; padding: 24px; }
        h1 { font-size: 22px; margin: 0 0 6px; }
        p.lead { color: var(--muted); margin: 0 0 20px; font-size: 14px; }
        label { display: block; font-size: 13.5px; margin: 0 0 6px; font-weight: 600; }
        input, select, textarea { width: 100%; font: inherit; font-size: 14px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #fff; }
        textarea { min-height: 110px; resize: vertical; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .f { margin-bottom: 14px; }
        .err { color: #d92d20; font-size: 12.5px; margin-top: 4px; }
        .hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        button { background: var(--brand); color: #fff; border: 0; border-radius: 8px; padding: 12px 20px; font-size: 15px; font-weight: 600; cursor: pointer; width: 100%; }
        .done { text-align: center; padding: 40px 10px; }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; color: var(--muted); font-size: 14px; }
        @media (max-width: 560px) { .row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">{{ $company->company_name ?? '' }}</div>
    <div class="card">
        @if ($done)
            <div class="done">
                <h1>{{ __('Thank you') }}</h1>
                <p class="lead">{{ __('We have your enquiry and will get back to you within one working day.') }}</p>
            </div>
        @else
            @php $old = $old ?? []; $err = $errors_list ?? []; @endphp
            <h1>{{ $title }}</h1>
            <p class="lead">{{ __('Share a few details and our team will contact you.') }}</p>
            <form method="POST" action="{{ route('crm.enquiry.submit', $key) }}" novalidate>
                <input type="hidden" name="stamp" value="{{ $stamp }}">
                @foreach (($track ?? []) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <input type="hidden" name="referrer" id="wf-referrer" value="{{ $referrer ?? '' }}">
                <script>(function () { var r = document.getElementById('wf-referrer'); if (r && !r.value && document.referrer) { r.value = document.referrer.slice(0, 255); } })();</script>
                <div class="hp" aria-hidden="true"><label>{{ __('Leave this empty') }}<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
                <div class="row">
                    <div class="f"><label for="w-name">{{ __('Your name *') }}</label><input id="w-name" name="name" value="{{ $old['name'] ?? '' }}" maxlength="150" autocomplete="name">
                        @isset($err['name'])<div class="err">{{ $err['name'] }}</div>@endisset</div>
                    <div class="f"><label for="w-company">{{ __('Company *') }}</label><input id="w-company" name="company" value="{{ $old['company'] ?? '' }}" maxlength="191" autocomplete="organization">
                        @isset($err['company'])<div class="err">{{ $err['company'] }}</div>@endisset</div>
                </div>
                <div class="row">
                    <div class="f"><label for="w-email">{{ __('Email *') }}</label><input id="w-email" type="email" name="email" value="{{ $old['email'] ?? '' }}" maxlength="191" autocomplete="email">
                        @isset($err['email'])<div class="err">{{ $err['email'] }}</div>@endisset</div>
                    <div class="f"><label for="w-phone">{{ __('Phone') }}</label><input id="w-phone" name="phone" value="{{ $old['phone'] ?? '' }}" maxlength="30" autocomplete="tel"></div>
                </div>
                <div class="row">
                    <div class="f"><label for="w-line">{{ __('Service *') }}</label>
                        <select id="w-line" name="service_line"><option value="">{{ __('Choose…') }}</option>
                            @foreach ($lines as $k => $v)<option value="{{ $k }}" @selected(($old['line'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
                        @isset($err['service_line'])<div class="err">{{ $err['service_line'] }}</div>@endisset</div>
                    <div class="f"><label for="w-country">{{ __('Country') }}</label><input id="w-country" name="country" value="{{ $old['country'] ?? '' }}" maxlength="120" autocomplete="country-name"></div>
                </div>
                <div class="f"><label for="w-message">{{ __('About the project *') }}</label><textarea id="w-message" name="message" maxlength="3000">{{ $old['message'] ?? '' }}</textarea>
                    @isset($err['message'])<div class="err">{{ $err['message'] }}</div>@endisset</div>
                <button type="submit">{{ __('Send enquiry') }}</button>
            </form>
        @endif
    </div>
</div>
</body>
</html>
