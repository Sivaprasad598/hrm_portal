{{-- Arowana Assist in the top bar (sections.topbar): an icon on every page that opens the chat drawer.
     Only for people holding Dashboard -> Arowana Assist (Settings -> Assign Menus). The drawer lives here, in the
     top bar, so it stays put when the page content is swapped; any [data-aa-launch] button (the Executive
     Dashboard's "Ask Arowana") opens it too. --}}
@if (class_exists(\AppModules\ArowanaAssist\Services\AssistAccess::class) && \AppModules\ArowanaAssist\Services\AssistAccess::allowed())
    <li data-toggle="tooltip" data-placement="bottom" title="{{ __('Arowana Assist') }}" class="aa-nav-li">
        <div class="d-flex align-items-center">
            <a href="javascript:;" class="d-block header-icon-box aa-nav-btn" data-aa-launch aria-label="{{ __('Arowana Assist') }}">
                <i class="bi bi-stars"></i>
            </a>
        </div>

        <div class="aa-drawer-wrap" data-aa-drawer aria-hidden="true">
            <div class="aa-drawer-shade" data-aa-shade></div>
            <div class="aa-drawer-panel">
                @include('arowanaassist::chat', ['aaMode' => 'drawer',
                    'aaChats' => \AppModules\ArowanaAssist\Http\Controllers\AssistController::recent(),
                    'aaNotReady' => \AppModules\ArowanaAssist\Services\Assistant::notReady()])
            </div>
        </div>
    </li>

    <style>
        #header .page-header-right .header-icon-box.aa-nav-btn i { color: #f0a58c !important; font-size: 15px; }
        #header .page-header-right .header-icon-box.aa-nav-btn:hover i { color: #fff !important; }
        /* the top bar styles its own icons and text: keep them out of the drawer */
        #header .aa-drawer-wrap { color: #1d2939; font-size: 14px; line-height: 1.5; font-weight: 400; }
        #header .aa-drawer-wrap .aa-icon-btn i { color: #344054 !important; font-size: 14px !important; }
        #header .aa-drawer-wrap .aa-send i { color: #fff !important; font-size: 15px !important; }
        #header .aa-drawer-wrap .aa-logo i, #header .aa-drawer-wrap .aa-welcome-icon i { color: inherit !important; }
        #header .aa-drawer-wrap .aa-bubble ul, #header .aa-drawer-wrap .aa-bubble ol { display: block; margin: 4px 0 8px; padding-left: 20px; float: none; }
        #header .aa-drawer-wrap .aa-bubble ul { list-style: disc outside !important; } #header .aa-drawer-wrap .aa-bubble ol { list-style: decimal outside !important; }
        #header .aa-drawer-wrap .aa-bubble li { display: list-item; float: none; margin: 0; padding: 0; color: inherit; }
        #header .aa-drawer-wrap .aa-bubble table { display: block; } #header .aa-drawer-wrap .aa-bubble thead { display: table-header-group; }
        #header .aa-drawer-wrap .aa-bubble tbody { display: table-row-group; } #header .aa-drawer-wrap .aa-bubble tr { display: table-row; }
        #header .aa-drawer-wrap .aa-bubble th, #header .aa-drawer-wrap .aa-bubble td { display: table-cell; color: #1d2939 !important; visibility: visible; }
        #header .aa-drawer-wrap .is-me .aa-bubble { color: #fff; }
        #header .aa-drawer-wrap .aa-history .dropdown-item { display: block; color: #344054; }
        .aa-drawer-wrap { position: fixed; inset: 0; z-index: 1050; visibility: hidden; text-align: left; }
        .aa-drawer-wrap.is-open { visibility: visible; }
        .aa-drawer-shade { position: absolute; inset: 0; background: rgba(16, 24, 40, .35); opacity: 0; transition: opacity .2s; }
        .aa-drawer-wrap.is-open .aa-drawer-shade { opacity: 1; }
        .aa-drawer-panel { position: absolute; top: 0; right: 0; bottom: 0; width: 560px; max-width: 100%; background: #fff;
            box-shadow: -8px 0 24px rgba(16, 24, 40, .15); transform: translateX(100%); transition: transform .22s ease; }
        .aa-drawer-wrap.is-open .aa-drawer-panel { transform: none; }
    </style>
    <script>
        window.aaDrawerBound || (window.aaDrawerBound = true) && (function () {
            const drawer = () => document.querySelector('[data-aa-drawer]');
            // a parent with its own z-index (the sticky top bar) would keep the drawer under the sidebar and
            // pop-ups: lift those parents while the drawer is open, and put them back after
            const lift = (on) => {
                let el = drawer().parentElement;
                while (el && el !== document.body) {
                    if (on) {
                        const c = getComputedStyle(el);
                        if (el.dataset.aaZ === undefined && c.position !== 'static' && c.zIndex !== 'auto') {
                            el.dataset.aaZ = el.style.zIndex || '';
                            el.style.zIndex = '1060';
                        }
                    } else if (el.dataset.aaZ !== undefined) {
                        el.style.zIndex = el.dataset.aaZ;
                        delete el.dataset.aaZ;
                    }
                    el = el.parentElement;
                }
            };
            let restore = null;
            const open = (on) => {
                const d = drawer();
                if (!d) {
                    return;
                }
                clearTimeout(restore);
                if (on) {
                    lift(true);
                    $('.aa-nav-li').tooltip('hide');
                    setTimeout(() => { const q = d.querySelector('[data-aa-q]'); q && q.focus(); }, 230);
                } else {
                    restore = setTimeout(() => lift(false), 240);   // after the slide-out
                }
                d.classList.toggle('is-open', on);
                d.setAttribute('aria-hidden', on ? 'false' : 'true');
            };
            document.addEventListener('click', function (e) {
                if (e.target.closest('[data-aa-launch]')) {
                    e.preventDefault();
                    open(true);
                } else if (e.target.closest('[data-aa-shade], [data-aa-drawer] [data-aa-close]')) {
                    e.preventDefault();
                    open(false);
                }
            });
            document.addEventListener('keydown', function (e) {
                const d = drawer();
                if (e.key === 'Escape' && d && d.classList.contains('is-open')) {
                    open(false);
                }
            });
        })();
    </script>
@endif
