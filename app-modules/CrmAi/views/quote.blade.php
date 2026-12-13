{{-- Quote helper on the quote builder. Needs $o (the opportunity). Past rates (no AI) and the wording (AI or plain);
     only empty fields are filled, highlighted - nothing is saved here. --}}
@include('crmai::styles')
@php $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('quote'); @endphp
<div class="cai-box" id="cai-quote">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Quote helper') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI') : __('AI') }}</span>
        <span class="ml-auto d-inline-flex flex-wrap" style="gap: 6px">
            <button type="button" class="btn btn-sm btn-outline-secondary cai-rates-go"><i class="fa fa-history mr-1"></i>{{ __('Past rates') }}</button>
            <button type="button" class="btn btn-sm cai-btn cai-write"><i class="fa fa-magic mr-1"></i>{{ __('Write the wording') }}</button>
        </span>
    </div>
    <div class="cai-rates" style="display: none"></div>
    <div class="cai-done" style="display: none"></div>
</div>
<script>
    $(function () {
        var $box = $('#cai-quote'), rates = null, esc = function (s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
        var fmt = function (v) { return (parseFloat(v) || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 }); };
        var key = function (s) { return $.trim(String(s || '')).toLowerCase().replace(/\s+/g, ' '); };
        var load = function (done) {
            if (rates) { done(); return; }
            $.getJSON(@json(route('crm-ai.quote.rates', $o->id)), function (r) { rates = r.rates || []; done(); check(); });
        };
        // a rate far from what we usually charge gets a note under it
        var check = function () {
            if (!rates) { return; }
            $('#qt-lines tbody tr').each(function () {
                var $tr = $(this), s = key($tr.find('[name$="[service]"]').val()), v = parseFloat(String($tr.find('.qt-rate').val()).replace(/,/g, '')) || 0;
                $tr.find('.cai-far').remove();
                var hit = rates.filter(function (x) { return key(x.service) === s; })[0];
                if (hit && v > 0 && (v < hit.rate * 0.7 || v > hit.rate * 1.3)) {
                    $tr.find('.qt-rate').after('<span class="cai-far">' + esc(@json(__('Usually'))) + ' ' + fmt(hit.rate) + '</span>');
                }
            });
        };
        $('#qt-form').on('change input', '.qt-rate, [name$="[service]"]', function () { clearTimeout(window.caiQt); window.caiQt = setTimeout(check, 400); });
        $box.find('.cai-rates-go').on('click', function () {
            var $r = $box.find('.cai-rates');
            if ($r.is(':visible')) { $r.slideUp(120); return; }
            load(function () {
                $r.html(rates.length ? '<table><thead><tr><th>' + esc(@json(__('Service'))) + '</th><th>' + esc(@json(__('Unit'))) + '</th><th class="text-right">' + esc(@json(__('Usual rate'))) + '</th><th class="text-right">' + esc(@json(__('Range'))) + '</th><th class="text-right">' + esc(@json(__('Times'))) + '</th><th></th></tr></thead><tbody>'
                    + rates.map(function (x, i) { return '<tr><td>' + esc(x.service) + (x.same_line ? '' : ' <span class="crm-muted">·</span>') + '</td><td>' + esc(x.unit_label || '') + '</td><td class="text-right"><b>' + fmt(x.rate) + '</b></td><td class="text-right crm-muted">' + fmt(x.low) + ' - ' + fmt(x.high) + '</td><td class="text-right">' + x.n + '</td><td class="text-right"><a href="javascript:;" class="cai-link cai-add" data-i="' + i + '">+ ' + esc(@json(__('Add'))) + '</a></td></tr>'; }).join('') + '</tbody></table>'
                    : '<p class="crm-muted f-13 mb-0">' + esc(@json(__('No past quotes in this currency yet.'))) + '</p>').slideDown(120);
            });
        });
        $box.on('click', '.cai-add', function () {
            var x = rates[$(this).data('i')];
            $('#qt-add').trigger('click');
            var $tr = $('#qt-lines tbody tr').last();
            $tr.find('[name$="[service]"]').val(x.service);
            $tr.find('[name$="[description]"]').val(x.description || '');
            if (x.unit) { $tr.find('[name$="[unit]"]').val(x.unit); }
            if (x.sac) { $tr.find('[name$="[sac]"]').val(x.sac); }
            $tr.find('.qt-rate').val(x.rate).trigger('change');
            $tr.find('input, textarea').addClass('cai-hit');
        });
        $box.find('.cai-write').on('click', function () {
            var data = new FormData();
            $('#qt-lines tbody tr').each(function (i) {
                var $tr = $(this);
                data.append('lines[' + i + '][service]', $tr.find('[name$="[service]"]').val() || '');
                data.append('lines[' + i + '][description]', $tr.find('[name$="[description]"]').val() || '');
                data.append('lines[' + i + '][qty]', $tr.find('.qt-qty').val() || '');
                data.append('lines[' + i + '][unit]', $tr.find('[name$="[unit]"] option:selected').text() || '');
            });
            caiPost(@json(route('crm-ai.quote.write', $o->id)), data, function (r) {
                var n = 0, $rows = $('#qt-lines tbody tr');
                if (r.intro && !$.trim($('#qt-intro').val())) { $('#qt-intro').val(r.intro).addClass('cai-hit'); n++; }
                $.each(r.descriptions || {}, function (i, t) { var $d = $rows.eq(i).find('[name$="[description]"]'); if ($d.length && !$.trim($d.val())) { $d.val(t).addClass('cai-hit'); n++; } });
                if (r.notes && !$.trim($('#qt-notes').val())) { $('#qt-notes').val(r.notes).addClass('cai-hit'); n++; }
                $box.find('.cai-done').html((n ? '<i class="fa fa-check text-success mr-1"></i>' + esc(@json(__('Filled the empty wording - read it before saving.'))) + ' (' + n + ')'
                    : '<i class="fa fa-info-circle mr-1"></i>' + esc(@json(__('The wording is already filled in.')))) + (r.note ? '<div class="crm-muted f-12 mt-1">' + esc(r.note) + '</div>' : '')).show();
            }, $(this));
        });
        load(function () {});
    });
</script>
