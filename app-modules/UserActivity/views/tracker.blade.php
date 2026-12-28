{{-- HR -> User Activity: clicks, reloads and leaving a page, sent in small batches. Added once per full page load
     (it stays through content swaps). Only the button / link text is sent, never what is typed in a field. --}}
<script>
(function () {
    if (window.__uaTrack) { return; }
    window.__uaTrack = 1;
    var url = @json($url), q = [], last = '', lastAt = 0;
    var pick = 'a,button,[role=button],[role=tab],input[type=submit],input[type=button],input[type=checkbox],input[type=radio],.dropdown-item,[data-toggle],[onclick],.btn';

    function token() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }

    function push(kind, label) {
        q.push({ k: kind, t: Date.now(), p: location.pathname + location.search, l: String(label || '').slice(0, 200) });
        if (q.length >= 40) { send(false); }
    }

    function send(leaving) {
        if (!q.length) { return; }
        var fd = new FormData();
        fd.append('_token', token());
        fd.append('n', Date.now());
        fd.append('e', JSON.stringify(q.splice(0, 200)));
        if (leaving && navigator.sendBeacon) { navigator.sendBeacon(url, fd); return; }
        try { fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(function () {}); } catch (e) {}
    }

    function words(s) { return String(s || '').replace(/\s+/g, ' ').trim(); }

    function label(el) {
        var text = words(el.getAttribute('aria-label') || el.getAttribute('data-original-title') || el.getAttribute('title'))
            || words(el.innerText || el.textContent).slice(0, 80)
            || (el.matches('input[type=submit],input[type=button]') ? words(el.value) : '');
        if (!text && el.matches('input[type=checkbox],input[type=radio]')) {
            var lab = el.id ? document.querySelector('label[for="' + el.id + '"]') : el.closest('label');
            text = lab ? words(lab.innerText).slice(0, 80) : '';
            text = (el.checked ? '\u2611 ' : '\u2610 ') + (text || el.name || '');
        }
        // a bare close (x) of a side panel or pop-up has no words: call it Close
        if (!text && (el.matches('[data-dismiss],.close,.close-task-detail,.btn-close') || /close/i.test(el.id || ''))) { text = 'Close'; }
        if (!text) { var i = el.querySelector('i[class*="fa-"]'); text = i ? '(' + (i.className.match(/fa-[a-z0-9-]+/g) || []).filter(function (c) { return c !== 'fa-fw'; }).pop() + ')' : (el.id || el.name || ''); }
        var type = el.matches('[role=tab],.nav-link') ? 'Tab' : el.matches('.dropdown-item') ? 'Menu' : el.matches('a') ? 'Link'
            : el.matches('input[type=checkbox],input[type=radio]') ? 'Tick' : 'Button';
        var href = el.matches('a[href]') ? el.getAttribute('href') : '';
        var to = href && href.charAt(0) !== '#' && href.indexOf('javascript') !== 0 && el.host === location.host ? ' \u2192 ' + el.pathname : '';
        return type + ': ' + (text || '\u2014') + to;
    }

    document.addEventListener('click', function (e) {
        var el = e.target && e.target.closest ? e.target.closest(pick) : null;
        if (!el || el.matches('input[type=password]')) { return; }
        var l = label(el), now = Date.now();
        if (l === last && now - lastAt < 700) { return; }
        last = l; lastAt = now;
        push('click', l);
    }, true);

    try {
        var nav = performance.getEntriesByType('navigation')[0];
        if (nav && nav.type === 'reload') { push('reload', document.title); }
    } catch (e) {}

    (function tick() { setTimeout(function () { send(false); tick(); }, 15000); })();
    window.addEventListener('pagehide', function () { push('leave', document.title); send(true); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { send(true); } });
})();
</script>
