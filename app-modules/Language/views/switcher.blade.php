{{-- English / Telugu / Hindi switch, first item on the right of the top bar (sections.topbar). Saves the user's own
     language, then reloads the page so the menu, the top bar and the page all come back in it. --}}
@php
    $langNative = ['en' => 'EN', 'te' => 'తెలుగు', 'hi' => 'हिंदी'];
    $langNames = ['en' => 'English', 'te' => 'Telugu', 'hi' => 'Hindi'];
    $langOn = \Illuminate\Support\Facades\Cache::remember('language-switch-enabled', 300, fn () => \Illuminate\Support\Facades\DB::table('language_settings')
        ->where('status', 'enabled')->whereIn('language_code', array_keys($langNative))->pluck('language_code')->all());
    $langNow = in_array(user()->locale, $langOn, true) ? user()->locale : 'en';
@endphp
@if (count($langOn) > 1)
    <li class="lang-switch-li">
        <div class="lang-switch" role="radiogroup" aria-label="{{ __('Language / భాష / भाषा') }}">
            <i class="bi bi-translate lang-switch-icon" aria-hidden="true"></i>
            @foreach (array_keys($langNative) as $code)
                @continue(!in_array($code, $langOn, true))
                <a href="javascript:;" role="radio" class="lang-switch-opt {{ $code === $langNow ? 'active' : '' }}" data-locale="{{ $code }}"
                   lang="{{ $code }}" aria-checked="{{ $code === $langNow ? 'true' : 'false' }}" title="{{ $langNames[$code] }}">{{ $langNative[$code] }}</a>
            @endforeach
        </div>
    </li>

    <style>
        .lang-switch-li { display: flex; align-items: center; }
        .lang-switch {
            display: inline-flex; align-items: center; gap: 2px; height: 32px; padding: 3px;
            border-radius: 8px; background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .14);
        }
        .lang-switch .lang-switch-icon { color: rgba(255, 255, 255, .6); font-size: 14px; line-height: 1; padding: 0 5px 0 7px; }
        .lang-switch-opt {
            display: inline-flex; align-items: center; justify-content: center; min-width: 44px; height: 24px; padding: 0 10px;
            border-radius: 6px; font-size: 12px; font-weight: 600; letter-spacing: .3px; line-height: 1; white-space: nowrap;
            color: rgba(255, 255, 255, .82) !important; transition: background-color .15s ease, color .15s ease;
        }
        .lang-switch .lang-switch-opt:hover, .lang-switch .lang-switch-opt:focus { color: #fff !important; background: rgba(255, 255, 255, .1); text-decoration: none; outline: none; }
        .lang-switch-opt:focus-visible { box-shadow: 0 0 0 2px rgba(255, 255, 255, .45); }
        .lang-switch .lang-switch-opt.active, .lang-switch .lang-switch-opt.active:hover {
            background: var(--epic-blue, #cb6b4f); color: #fff !important; cursor: default; box-shadow: 0 1px 2px rgba(0, 0, 0, .25);
        }
        .lang-switch-opt[lang="te"] { font-family: 'Noto Sans Telugu', 'Nirmala UI', 'Gautami', sans-serif; font-weight: 500; letter-spacing: 0; }
        .lang-switch-opt[lang="hi"] { font-family: 'Noto Sans Devanagari', 'Nirmala UI', 'Mangal', sans-serif; font-weight: 500; letter-spacing: 0; }
        .lang-switch.is-busy { pointer-events: none; }
        .lang-switch.is-busy .lang-switch-opt:not(.is-loading) { opacity: .5; }
        .lang-switch-opt.is-loading::before {
            content: ''; width: 10px; height: 10px; margin-right: 6px; border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, .35); border-top-color: #fff; animation: lang-spin .7s linear infinite;
        }
        @keyframes lang-spin { to { transform: rotate(360deg); } }

        /* the other top-bar icons (timer, bell, sign out): same 32px box as the switch */
        #header .page-header-right > ul > li { margin-left: 0; margin-right: 0; }
        #header .page-header-right .header-icon-box {
            display: flex !important; align-items: center; justify-content: center; padding: 0;
            position: relative; width: 32px; height: 32px; margin: 0 0 0 8px; border-radius: 8px;
            background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .14);
            transition: background-color .15s ease, border-color .15s ease;
        }
        #header .page-header-right .header-icon-box i { font-size: 14px !important; line-height: 1; }
        #header .page-header-right .header-icon-box:hover,
        #header .page-header-right .header-icon-box[aria-expanded="true"] { background: rgba(255, 255, 255, .16); border-color: rgba(255, 255, 255, .24); }
        #header .page-header-right .header-icon-box::after { display: none; }
        #header .page-header-right .header-icon-box .active-timer-count { left: auto; right: -6px; top: -6px; }
        #header .page-header-right > ul > li:last-child .header-icon-box { margin-right: 2px; }
        @media (max-width: 575px) {
            .lang-switch-li { margin-right: 8px; }
            .lang-switch-icon { display: none; }
            .lang-switch-opt { min-width: 36px; padding: 0 8px; }
        }
    </style>

    <script>
        window.langSwitchBound || (window.langSwitchBound = true) && document.addEventListener('click', function (e) {
            const opt = e.target.closest('.lang-switch-opt');

            if (!opt || opt.classList.contains('active')) {
                return;
            }

            const box = opt.closest('.lang-switch');
            box.classList.add('is-busy');
            opt.classList.add('is-loading');

            $.easyAjax({
                url: "{{ route('language.switch') }}",
                type: 'POST',
                data: {_token: '{{ csrf_token() }}', locale: opt.dataset.locale},
                success: function (response) {
                    if (response.status === 'success') {
                        window.location.reload();
                        return;
                    }
                    box.classList.remove('is-busy');
                    opt.classList.remove('is-loading');
                },
                error: function () {
                    box.classList.remove('is-busy');
                    opt.classList.remove('is-loading');
                }
            });
        });
    </script>
@endif
