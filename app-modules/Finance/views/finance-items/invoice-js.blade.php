{{-- The invoice form's links (invoices/form.blade.php, after its own script): the client's PO with what is left on its lines,
     the saved items in each line's dropdown, and "save this line to the list". Needs $poOptions, $formData, $invoice. --}}
@include('finance-items.picker')
<style>
    .iv-po-card { border: 1px solid #d1e0ff; background: #f5f8ff; border-radius: 10px; padding: 10px 12px; font-size: 13px; color: #344054; margin-top: 8px; }
    .iv-po-card.is-wait { border-color: #fedf89; background: #fffcf5; }
    .iv-po-card table { width: 100%; font-size: 12.5px; margin-top: 8px; }
    .iv-po-card th { font-size: 11px; font-weight: 600; color: #667085; padding: 3px 4px; border-bottom: 1px solid #e4e7ec; }
    .iv-po-card td { padding: 4px; border-bottom: 1px solid #eef2f6; vertical-align: top; }
    .iv-po-card .text-right { white-space: nowrap; }
    .iv-po-chip { font-size: 12px; color: #175cd3; margin: 0 0 6px; display: none; }
    .iv-po-chip.is-over { color: #b42318; font-weight: 600; }
    .iv-po-chip a { margin-left: 6px; color: #667085; }
    .it-keep.is-saved { color: #cb6b4f; }
</style>
<script>
    (function () {
        var form = $('#iv-form'), box = $('#iv-po-card'), $po = $('#iv_crmpo'), items = [], po = null;
        var options = @json($poOptions);
        var t = {!! json_encode(['po' => __('From the PO'), 'saved' => __('Saved items'), 'left' => __(':v1 of :v2 left'), 'worth' => __('PO value ₹:v1 · billed ₹:v2 · left ₹:v3'),
            'wait' => __('Finance has not verified this PO yet: you can save a draft, not issue.'), 'item' => __('Item'), 'ordered' => __('Ordered'), 'billed' => __('Billed'), 'rest' => __('Left to bill'),
            'bring' => __('Add all lines left'), 'nolines' => __('This PO has no lines yet, so only its value is followed. Add them on the PO to follow quantities.'),
            'chip' => __('PO line: :v1 of :v2 left before this invoice'), 'over' => __('More than is left on the PO: :v1 of :v2 left'), 'unlink' => __('Unlink'), 'draft' => __(':v1 in drafts'),
            'none' => __('No PO'), 'noneClient' => __('No open PO for this client'), 'keep' => __('Save this line to the item list'), 'kept' => __('On the item list'),
            'stones' => __('Payment milestones'), 'stoneDone' => __('Invoiced'), 'stoneBill' => __('Bill this milestone'), 'stoneOn' => __('Billed here')]) !!};
        function fill(text, a) { return text.replace(':v1', a[0]).replace(':v2', a[1]).replace(':v3', a[2]); }
        function esc(v) { return $('<i>').text(v === null || v === undefined ? '' : v).html(); }
        function qty(v) { return String(Math.round(Number(v || 0) * 1000) / 1000); }
        function money(v) { return Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
        function field($row, f) { return $row.find('[data-f=' + f + ']'); }
        function redraw() { chips(); $('#iv_po').trigger('change'); }   // the form's own listener draws the preview

        // ---- saved items
        function loadItems(done) { $.get(@json(route('finance.items.choices')), function (r) { items = r.items || []; chips(); if (done) { done(); } }); }

        function put($row, i, quantity) {
            field($row, 'name').val(i.name); field($row, 'description').val(i.description || ''); field($row, 'hsn').val(i.hsn || ''); field($row, 'unit').val(i.unit || '');
            field($row, 'rate').val((i.fromPo || i.own_rate !== undefined) && po && window.ivCurrency && ivCurrency() === po.currency_code ? i.own_rate : (i.rate || '')); field($row, 'gst').val(String(i.gst));
            if (quantity !== undefined) { field($row, 'qty').val(qty(quantity)); }
        }
        ItemPicker.attach({
            root: '#iv-lines', row: '.iv-line', name: '[data-f=name]', button: '.it-pick',
            groups: function () {
                var g = [];
                if (po) { g.push({ title: t.po + ' ' + po.client_po_number, items: po.items.map(function (i) { return $.extend({ fromPo: true, note: fill(t.left, [qty(i.left), qty(i.qty)]), off: i.left <= 0 }, i); }) }); }
                g.push({ title: t.saved, items: items });
                return g;
            },
            opened: loadItems,
            pick: function ($row, i) {
                put($row, i, i.fromPo ? i.left : undefined);
                field($row, 'po_item_id').val(i.fromPo ? i.id : '');
                field($row, 'item_id').val(i.fromPo ? (i.item_id || '') : i.id);
                redraw();
            }
        });
        // another name = another item
        $('#iv-lines').on('input', '[data-f=name]', function () { field($(this).closest('.iv-line'), 'item_id').val(''); chips(); });

        $('#iv-lines').on('click', '.it-keep', function () {
            var $row = $(this).closest('.iv-line'), name = $.trim(field($row, 'name').val());
            if (!name || $(this).hasClass('is-saved')) { return; }
            $.easyAjax({ url: @json(route('finance.items.save')), type: 'POST', container: '#iv-form', blockUI: true,
                data: { _token: '{{ csrf_token() }}', name: name, description: field($row, 'description').val(), hsn: field($row, 'hsn').val(), unit: field($row, 'unit').val(), rate: field($row, 'rate').val(), gst: field($row, 'gst').val() },
                success: function (r) { if (r.status === 'success') { items.push(r.item); field($row, 'item_id').val(r.item.id); chips(); } } });
        });

        // ---- what each line says about its PO line, and its bookmark
        function chips() {
            var asked = {};
            $('#iv-lines .iv-line').each(function () { var id = field($(this), 'po_item_id').val(); if (id) { asked[id] = (asked[id] || 0) + (parseFloat(field($(this), 'qty').val()) || 0); } });
            $('#iv-lines .iv-line').each(function () {
                var $row = $(this), id = field($row, 'po_item_id').val(), $c = $row.find('.iv-po-chip'), i = po && id ? po.items.filter(function (x) { return String(x.id) === String(id); })[0] : null;
                if (i) {
                    var over = asked[id] > i.left + 0.0005;
                    $c.toggleClass('is-over', over).html('<i class="fa fa-link mr-1"></i>' + esc(fill(over ? t.over : t.chip, [qty(i.left), qty(i.qty) + (i.unit ? ' ' + i.unit : '')])) + '<a href="javascript:;" class="iv-unlink">' + esc(t.unlink) + '</a>').show();
                } else { $c.hide(); }
                var name = $.trim(field($row, 'name').val()).toLowerCase(), saved = !!field($row, 'item_id').val() || items.some(function (x) { return x.name.toLowerCase() === name; });
                $row.find('.it-keep').toggle(!!name).toggleClass('is-saved', saved).attr('title', saved ? t.kept : t.keep).find('i').attr('class', saved ? 'fa fa-bookmark' : 'far fa-bookmark');
            });
        }
        $('#iv-lines').on('click', '.iv-unlink', function () { field($(this).closest('.iv-line'), 'po_item_id').val(''); redraw(); })
            .on('input', '[data-f=qty]', chips).on('click', '.iv-del', function () { setTimeout(chips, 0); });
        $('#iv-add').on('click', function () { setTimeout(chips, 0); });

        // ---- the PO
        function listPos() {
            var client = $('#iv_client').val(), keep = $po.val(), list = options.filter(function (o) { return !client || String(o.client) === String(client); });
            $po.empty().append($('<option value=""></option>').text(client && !list.length ? t.noneClient : t.none));
            list.forEach(function (o) { $('<option></option>').val(o.id).text(o.label).attr('data-subtext', o.sub).prop('selected', String(o.id) === String(keep)).appendTo($po); });
            $po.selectpicker('refresh');
        }
        function drop() { po = null; $('#iv_milestone').val(''); box.hide().empty(); $('#iv-lines [data-f=po_item_id]').val(''); }
        function show() {
            var html = '<div>' + esc(fill(t.worth, [money(po.value), money(po.billed), money(po.left)])) + (po.currency ? ' · ' + esc(po.currency) : '') + '</div>';
            if (!po.verified) { html += '<div class="text-danger mt-1"><i class="fa fa-hourglass-half mr-1"></i>' + esc(t.wait) + '</div>'; }
            if (po.items.length) {
                html += '<table><thead><tr><th>' + esc(t.item) + '</th><th class="text-right">' + esc(t.ordered) + '</th><th class="text-right">' + esc(t.billed) + '</th><th class="text-right">' + esc(t.rest) + '</th></tr></thead><tbody>'
                    + po.items.map(function (i) { return '<tr><td>' + esc(i.name) + (i.in_draft ? '<div class="lg-hint">' + esc(fill(t.draft, [qty(i.in_draft)])) + '</div>' : '') + '</td><td class="text-right">' + qty(i.qty) + ' ' + esc(i.unit) + '</td><td class="text-right">' + qty(i.billed) + '</td><td class="text-right"><b>' + qty(i.left) + '</b></td></tr>'; }).join('') + '</tbody></table>'
                    + (po.items.some(function (i) { return i.left > 0; }) ? '<a href="javascript:;" class="f-13 d-inline-block mt-2" id="iv-po-bring"><i class="fa fa-plus mr-1"></i>' + esc(t.bring) + '</a>' : '');
            } else { html += '<div class="lg-hint mt-1">' + esc(t.nolines) + '</div>'; }
            if (po.milestones.length) {
                html += '<div class="mt-2"><b>' + esc(t.stones) + '</b></div>' + po.milestones.map(function (m) {
                    var on = String($('#iv_milestone').val()) === String(m.id);
                    return '<div class="d-flex justify-content-between align-items-center mt-1" style="gap:8px"><span>' + esc(m.name) + ' · ' + m.percent + '%</span>'
                        + (m.state === 'invoiced' ? '<span class="lg-hint">' + esc(t.stoneDone) + '</span>' : '<a href="javascript:;" class="f-13 text-nowrap iv-stone" data-id="' + m.id + '">' + (on ? '<i class="fa fa-check mr-1"></i>' + esc(t.stoneOn) : esc(t.stoneBill)) + '</a>') + '</div>'; }).join('');
            }
            box.toggleClass('is-wait', !po.verified).html(html).show();
        }
        // lines not on the invoice yet, with what is left; empty lines are used first
        function bring() {
            var there = $('#iv-lines [data-f=po_item_id]').map(function () { return String(this.value); }).get();
            po.items.filter(function (i) { return i.left > 0 && there.indexOf(String(i.id)) === -1; }).forEach(function (i) {
                var $row = $('#iv-lines .iv-line').filter(function () { return !$.trim(field($(this), 'name').val()); }).first();
                if (!$row.length) { $('#iv-add').trigger('click'); $row = $('#iv-lines .iv-line').last(); }
                put($row, i, i.left); field($row, 'po_item_id').val(i.id); field($row, 'item_id').val(i.item_id || '');
            });
            redraw();
        }
        box.on('click', '#iv-po-bring', bring);
        // a payment milestone: one line with its amount, and the invoice marks it as billed
        box.on('click', '.iv-stone', function () {
            var id = String($(this).data('id')), m = po.milestones.filter(function (x) { return String(x.id) === id; })[0];
            if (String($('#iv_milestone').val()) === id) { $('#iv_milestone').val(''); show(); return; }
            $('#iv_milestone').val(id);
            var $row = $('#iv-lines .iv-line').filter(function () { return !$.trim(field($(this), 'name').val()); }).first();
            if (!$row.length) { $('#iv-add').trigger('click'); $row = $('#iv-lines .iv-line').last(); }
            var same = window.ivCurrency && ivCurrency() === po.currency_code;
            put($row, { name: m.name, description: po.reference, hsn: po.items.length ? po.items[0].hsn : po.sac, unit: 'Job', rate: same ? m.amount : Math.round(m.amount * po.factor * 100) / 100, gst: po.items.length ? po.items[0].gst : 18 }, 1);
            show(); redraw();
        });

        function load(id, first) {
            $.get(@json(route('finance.invoice-po', '__id__')).replace('__id__', id), { invoice: @json($invoice->id ?? null) }, function (r) {
                if (String($po.val()) !== String(id)) { return; }   // another one was chosen meanwhile
                po = r.po;
                show();
                if (first) { chips(); return; }
                var ids = po.items.map(function (i) { return String(i.id); });
                $('#iv-lines [data-f=po_item_id]').each(function () { if (ids.indexOf(String(this.value)) === -1) { this.value = ''; } });
                $('#iv_po').val(po.reference.substr(0, 80)); $('#iv_milestone').val('');
                $(document).trigger('iv:po', [po]);   // its currency and payment terms (finance-items/invoice-kind)
                if (String($('#iv_client').val()) !== String(po.client_id)) { $('#iv_client').selectpicker('val', String(po.client_id)).trigger('change'); }
                if (po.project_id && $('#iv_project option[value="' + po.project_id + '"]').length) { $('#iv_project').selectpicker('val', String(po.project_id)); }
                var blank = !$('#iv-lines [data-f=name]').filter(function () { return $.trim(this.value); }).length;
                if (blank && po.items.length) { bring(); } else { redraw(); }
            }).fail(function () { if (!first) { drop(); $po.selectpicker('val', ''); } });   // opening a saved one: its links stay as stored
        }
        $po.on('change', function () { if (this.value) { load(this.value, false); } else { drop(); redraw(); } });
        // another client: their POs only, and not the old client's PO
        $('#iv_client').on('change', function () {
            if (po && String(po.client_id) !== String(this.value)) { if ($('#iv_po').val() === po.reference.substr(0, 80)) { $('#iv_po').val(''); } $po.val(''); drop(); chips(); }
            listPos();
        });

        listPos();
        if (@json((int) ($formData['crm_po_id'] ?? 0))) { $po.selectpicker('val', @json((string) ($formData['crm_po_id'] ?? ''))); load(@json((int) ($formData['crm_po_id'] ?? 0)), true); }
        loadItems();
    })();
</script>
