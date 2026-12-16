{{-- The public careers pages (CareersController): stand-alone, English, nobody is signed in --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ $company->company_name }}</title>
    <meta name="description" content="@yield('description')">
    <meta property="og:title" content="@yield('title') - {{ $company->company_name }}">
    <meta property="og:description" content="@yield('description')">
    <meta property="og:type" content="website">
    @if ($company->logo_url)<meta property="og:image" content="{{ $company->logo_url }}">@endif
    @yield('head')
    <style>
        :root { --accent: {{ preg_match('/^#[0-9a-f]{3,8}$/i', (string) $company->header_color) ? $company->header_color : '#cb6b4f' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background: #f4f5f7; color: #1d2939; font-size: 15px; line-height: 1.55; }
        a { color: var(--accent); }
        .wrap { max-width: 820px; margin: 0 auto; padding: 28px 16px 48px; }
        .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; color: inherit; text-decoration: none; }
        .brand img { max-height: 44px; max-width: 180px; }
        .brand span { font-weight: 600; font-size: 17px; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 2px 10px rgba(16, 24, 40, .06); padding: 24px; margin-bottom: 16px; overflow-wrap: anywhere; }
        h1 { font-size: 24px; line-height: 1.3; margin: 0 0 6px; } h2 { font-size: 18px; margin: 0 0 10px; }
        .muted { color: #667085; } .pre { white-space: pre-line; }
        .job { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .job h2 { margin: 0 0 2px; } .job h2 a { color: inherit; text-decoration: none; }
        .btn { display: inline-block; padding: 11px 20px; border: 0; border-radius: 10px; background: var(--accent); color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; white-space: nowrap; }
        .facts { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 0; }
        .facts span { background: #f2f4f7; border-radius: 999px; padding: 4px 12px; font-size: 13.5px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 16px; }
        .wide { grid-column: 1 / -1; }
        label { display: block; font-size: 14px; font-weight: 600; margin: 0 0 5px; }
        input:not([type=checkbox]), textarea { width: 100%; padding: 10px 12px; border: 1px solid #d0d5dd; border-radius: 8px; font: inherit; background: #fff; }
        input:focus-visible, textarea:focus-visible, .btn:focus-visible, a:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .error { color: #b42318; font-size: 13.5px; margin-top: 4px; }
        .errors { background: #fef3f2; border: 1px solid #fecdca; color: #b42318; border-radius: 10px; padding: 10px 14px; margin-bottom: 16px; }
        .check { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; }
        .check input { width: 18px; height: 18px; margin: 3px 0 0; flex: none; accent-color: var(--accent); }
        .off { position: absolute; left: -5000px; }
        @media (max-width: 560px) { .grid { grid-template-columns: 1fr; } .job { flex-direction: column; align-items: flex-start; } .card { padding: 18px; } h1 { font-size: 21px; } }
    </style>
</head>
<body>
<div class="wrap">
    <a class="brand" href="{{ $brandLink ?? route('careers.index') }}">
        @if ($company->logo_url)<img src="{{ $company->logo_url }}" alt="">@endif
        <span>{{ $company->company_name }}</span>
    </a>
    @yield('content')
</div>
</body>
</html>
