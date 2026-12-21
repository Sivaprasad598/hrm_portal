{{-- The joining form pages a new employee sees (JoiningFormPageController): stand-alone, English, nobody is signed in --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ $company->company_name }}</title>
    <meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">
    <link rel="icon" href="{{ asset('img/arowana_fav_icon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/epic/fonts.css') }}">
    <style>
        :root { --accent: #b9573a; --accent-dark: #9c452b; --soft: #fbf1ed; --ink: #1f1b1c; --text: #344054; --mute: #667085; --line: #e6e3e1; --good: #027a48; --bad: #b42318; }
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { margin: 0; font-family: 'Plus Jakarta Sans', -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f6f4f3; color: var(--text); font-size: 15px; line-height: 1.55; -webkit-font-smoothing: antialiased; }
        a { color: var(--accent); }
        h1, h2, h3 { color: var(--ink); line-height: 1.3; margin: 0; }
        .ic { flex: none; }
        .muted { color: var(--mute); }
        .wide-wrap { max-width: 1160px; margin: 0 auto; padding: 0 24px; }
        .top { background: #fff; border-bottom: 1px solid var(--line); }
        .top .wide-wrap { display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 72px; }
        .top img { display: block; max-height: 42px; max-width: 190px; }
        .top b { color: var(--ink); font-size: 17px; }
        .safe { display: flex; align-items: center; gap: 8px; font-size: 13.5px; font-weight: 600; color: var(--mute); }
        .safe .ic { width: 17px; height: 17px; color: var(--good); }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 16px; box-shadow: 0 1px 2px rgba(31, 27, 28, .04), 0 8px 24px rgba(31, 27, 28, .05); overflow-wrap: anywhere; }
        .page-foot { text-align: center; color: var(--mute); font-size: 13px; padding: 28px 24px 36px; }
        @media (max-width: 600px) { .wide-wrap { padding: 0 16px; } .top .wide-wrap { min-height: 60px; } .top img { max-height: 34px; max-width: 150px; } }
    </style>
    @yield('head')
</head>
<body>
<header class="top"><div class="wide-wrap">
    @if ($company->logo_url)<img src="{{ $company->logo_url }}" alt="{{ $company->company_name }}">@else<b>{{ $company->company_name }}</b>@endif
    <span class="safe">@include('joiningforms::icon', ['i' => 'lock']) Private link</span>
</div></header>
@yield('content')
<footer class="page-foot">{{ $company->company_name }} · Questions about this form? Please ask your HR contact.</footer>
</body>
</html>
