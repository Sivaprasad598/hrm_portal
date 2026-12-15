{{-- The line dropdown shared by the invoice form and the PO form: pick a PO line or a saved item, or keep typing.
     Opens under the name field from its arrow button, or while typing. Use:
       ItemPicker.attach({root: '#iv-lines', row: '.iv-line', name: '[data-f=name]', button: '.it-pick',
                          groups: function () { return [{title, items: [{..., note, off}]}]; }, pick: function ($row, item) {}}) --}}
@once
<style>
    .it-menu { position: fixed; z-index: 100000; background: #fff; border: 1px solid #d0d5dd; border-radius: 10px; box-shadow: 0 12px 28px rgba(16, 24, 40, .16); max-height: 300px; overflow: auto; padding: 4px; }
    .it-menu h6 { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: #667085; margin: 8px 10px 4px; }
    .it-opt { display: block; width: 100%; border: 0; background: none; text-align: left; border-radius: 7px; padding: 7px 10px; font-size: 13.5px; color: #101828; }
    .it-opt:hover, .it-opt.is-on { background: #f2f4f7; }
    .it-opt small { display: block; font-size: 12px; color: #667085; }
    .it-opt[disabled] { opacity: .5; }
    .it-none { padding: 10px; font-size: 13px; color: #667085; }
    .it-pick, .it-keep { flex: 0 0 34px; border: 1px solid #eaecf0; background: #fff; border-radius: 6px; color: #667085; }
    .it-pick:hover, .it-keep:hover { color: #101828; border-color: #d0d5dd; }
</style>
<script>
    window.ItemPicker = (function () {
        var $menu = null, current = null;
        function esc(v) { return $('<i>').text(v === null || v === undefined ? '' : v).html(); }
        function money(v) { return Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
        function close() { if ($menu) { $menu.remove(); $menu = null; current = null; } }
        function place() {
            if (!$menu) { return; }
            var r = current.$name[0].getBoundingClientRect(), width = Math.min(Math.max(r.width + 40, 300), window.innerWidth - 16);
            var below = window.innerHeight - r.bottom, up = below < 220 && r.top > below;
            $menu.css({ width: width, left: Math.max(8, Math.min(r.left, window.innerWidth - width - 8)), maxHeight: Math.min(300, (up ? r.top : below) - 12),
                top: up ? 'auto' : r.bottom + 4, bottom: up ? window.innerHeight - r.top + 4 : 'auto' });
        }
        // typed = only what matches the words typed; the arrow shows everything
        function open(opt, $row, typed) {
            var $name = $row.find(opt.name), words = typed ? $.trim($name.val()).toLowerCase().split(/\s+/).filter(Boolean) : [], found = 0;
            close();
            $('.it-menu').remove();
            if (typed && !words.length) { return; }
            $menu = $('<div class="it-menu" role="listbox"></div>');
            opt.groups().forEach(function (g) {
                var items = g.items.filter(function (i) { var t = (i.name + ' ' + (i.hsn || '') + ' ' + (i.description || '')).toLowerCase(); return words.every(function (w) { return t.indexOf(w) !== -1; }); }).slice(0, 60);
                if (!items.length) { return; }
                $menu.append('<h6>' + esc(g.title) + '</h6>');
                items.forEach(function (i) {
                    found++;
                    $('<button type="button" class="it-opt" role="option"></button>').prop('disabled', !!i.off)
                        .html(esc(i.name) + '<small>' + esc([i.note, '₹' + money(i.rate) + (i.unit ? ' / ' + i.unit : ''), i.hsn ? 'HSN/SAC ' + i.hsn : '', 'GST ' + i.gst + '%'].filter(Boolean).join(' · ')) + '</small>')
                        .on('mousedown', function (e) { e.preventDefault(); }).on('click', function () { close(); opt.pick($row, i); }).appendTo($menu);
                });
            });
            if (!found) {
                if (typed) { $menu = null; return; }
                $menu.append('<div class="it-none">' + esc(opt.empty || @json(__('No saved items yet. Type the line, then save it to the list with the bookmark button.'))) + '</div>');
            }
            current = { $name: $name };
            $menu.appendTo('body');
            place();
        }
        $(document).off('.itpicker').on('mousedown.itpicker', function (e) { if ($menu && !$(e.target).closest('.it-menu, .it-pick').length) { close(); } })
            .on('keydown.itpicker', function (e) {
                if (!$menu) { return; }
                var $o = $menu.find('.it-opt:not([disabled])'), at = $o.index($menu.find('.is-on'));
                if (e.key === 'Escape') { close(); }
                else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault(); at = Math.max(0, Math.min($o.length - 1, at + (e.key === 'ArrowDown' ? 1 : -1)));
                    $o.removeClass('is-on').eq(at).addClass('is-on')[0].scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter' && at >= 0) { e.preventDefault(); $o.eq(at).trigger('click'); }
                else if (e.key === 'Tab') { close(); }
            });
        // the list stays under its field while the page or panel scrolls, and closes when the field is out of sight
        function follow(e) {
            if (!$menu || (e.target.nodeType === 1 && $(e.target).closest('.it-menu').length)) { return; }
            var r = current.$name[0].getBoundingClientRect();
            if (!r.width || r.bottom < 0 || r.top > window.innerHeight) { close(); } else { place(); }
        }
        window.addEventListener('scroll', follow, true);
        window.addEventListener('resize', follow);
        return {
            close: close,
            attach: function (opt) {
                $(opt.root).on('click', opt.button, function () {
                    var $row = $(this).closest(opt.row), mine = $menu && current.$name[0] === $row.find(opt.name)[0];
                    close();
                    if (!mine) { open(opt, $row, false); if (opt.opened) { opt.opened(function () { if ($menu) { open(opt, $row, false); } }); } }
                }).on('input', opt.name, function () { open(opt, $(this).closest(opt.row), true); });
            }
        };
    })();
</script>
@endonce
