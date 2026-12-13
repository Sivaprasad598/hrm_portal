{{-- CRM AI helpers: the shared look and the small helpers every box uses. --}}
@once
<style>
    .cai-box { border: 1px dashed #b692f6; background: linear-gradient(135deg, #faf5ff 0%, #f5f8ff 100%); border-radius: 12px; padding: 12px 14px; margin: 12px 0 16px; }
    .cai-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .cai-head b { color: #53389e; font-size: 14px; }
    .cai-spark { color: #7f56d9; }
    .cai-mode { font-size: 12px; border-radius: 999px; padding: 2px 9px; background: #f4ebff; color: #6941c6; white-space: nowrap; }
    .cai-mode.is-plain { background: #f2f4f7; color: #475467; }
    .cai-body { margin-top: 10px; }
    .cai-body textarea { font-size: 13px; }
    .cai-row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 8px; }
    .cai-row input[type=file] { font-size: 12.5px; max-width: 100%; }
    .cai-done { font-size: 12.5px; color: #344054; margin-top: 8px; }
    .cai-done a { margin-left: 8px; }
    .cai-hit { box-shadow: 0 0 0 2px #b692f6 !important; background-color: #fcfaff !important; }
    .cai-hit + .dropdown-toggle, .bootstrap-select.cai-hit > .dropdown-toggle { box-shadow: 0 0 0 2px #b692f6 !important; }
    .cai-btn { background: #7f56d9; border-color: #7f56d9; color: #fff; }
    .cai-btn:hover, .cai-btn:focus { background: #6941c6; border-color: #6941c6; color: #fff; }
    .cai-link { color: #6941c6; font-weight: 600; font-size: 12.5px; }
    .cai-changes { margin-top: 10px; background: #fff; border: 1px solid #e9d7fe; border-radius: 10px; padding: 10px 12px; }
    .cai-changes label { display: flex; gap: 8px; align-items: baseline; font-size: 13px; margin: 4px 0; cursor: pointer; }
    .cai-changes s { color: #98a2b3; }
    .cai-brief h5 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #667085; margin: 16px 0 6px; font-weight: 600; }
    .cai-brief ul { padding-left: 18px; margin: 0; }
    .cai-brief li { font-size: 13.5px; line-height: 1.55; color: #344054; margin-bottom: 3px; }
    .cai-headline { font-size: 15px; font-weight: 600; color: #101828; background: #f9f5ff; border-left: 3px solid #7f56d9; padding: 10px 12px; border-radius: 6px; }
    .cai-risk li { color: #b42318; }
    .cai-next li { color: #067647; font-weight: 500; }
    .cai-risk-badge { display: inline-flex; align-items: center; gap: 4px; border-radius: 999px; padding: 2px 9px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .cai-risk-badge.is-high { background: #fef3f2; color: #b42318; } .cai-risk-badge.is-medium { background: #fffaeb; color: #b54708; } .cai-risk-badge.is-low { background: #ecfdf3; color: #067647; }
    .cai-card { border: 1px solid #e9d7fe; background: #fcfaff; border-radius: 10px; padding: 10px 12px; margin-top: 8px; font-size: 13px; }
    .cai-card .cai-row { margin-top: 6px; }
    .cai-rates { max-height: 260px; overflow: auto; margin-top: 8px; }
    .cai-rates table { width: 100%; font-size: 12.5px; } .cai-rates td, .cai-rates th { padding: 4px 6px; border-bottom: 1px solid #f2f4f7; }
    .cai-far { color: #b54708; font-size: 11.5px; display: block; }
    .cai-why { font-size: 11.5px; color: #6941c6; display: block; margin-top: 2px; }
    .cai-facts { display: grid; grid-template-columns: 150px 1fr; gap: 4px 12px; font-size: 13px; }
    .cai-facts dt { color: #667085; font-weight: 400; }
    .cai-facts dd { margin: 0; color: #101828; }
    @media (max-width: 575px) { .cai-facts { grid-template-columns: 1fr; } .cai-facts dd { margin-bottom: 6px; } }
</style>
<script>
    window.caiPost = function (url, data, done, $btn) {
        var fd = data instanceof FormData ? data : (function () { var f = new FormData(); $.each(data, function (k, v) { f.append(k, v); }); return f; })();
        fd.append('_token', '{{ csrf_token() }}');
        if ($btn) { $btn.prop('disabled', true).data('html', $btn.html()).html('<i class="fa fa-spinner fa-spin mr-1"></i>' + @json(__('Working...'))); }
        $.ajax({ url: url, type: 'POST', data: fd, processData: false, contentType: false, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .done(function (r) { if (r.status === 'success') { done(r); } else { Swal.fire({ icon: 'error', text: r.message || 'Error' }); } })
            .fail(function (x) { Swal.fire({ icon: 'info', text: (x.responseJSON && x.responseJSON.message) || @json(__('Something went wrong. Try again.')) }); })
            .always(function () { if ($btn) { $btn.prop('disabled', false).html($btn.data('html')); } });
    };
    // open a URL in the side panel (or load it into the open one)
    window.caiOpenPanel = function (url) {
        if ($(RIGHT_MODAL).hasClass('in') && window.crmReloadPanel) { crmReloadPanel(url); return; }
        var $a = $('<a class="openRightModal d-none"></a>').attr('href', url).appendTo('body');
        $a.trigger('click'); setTimeout(function () { $a.remove(); }, 500);
    };
    // put a value in a form field (only when it is empty unless forced); returns true when it changed
    window.caiSet = function ($form, name, value, force) {
        var $f = $form.find('[name="' + name + '"]');
        if (!$f.length) { return false; }
        if ($f.first().is(':checkbox')) {
            var vals = $.isArray(value) ? value.map(String) : [String(value)], changed = false;
            $f.each(function () { if ($f.length === 1 ? (vals[0] === '1') : vals.indexOf(String(this.value)) !== -1) { if (!this.checked) { this.checked = true; changed = true; $(this).trigger('change').closest('label').addClass('cai-hit'); } } });
            return changed;
        }
        var now = $f.val();
        var empty = now === null || now === '' || ($.isArray(now) && now.length === 0);
        if (!empty && !force) { return false; }
        $f.data('caiWas', now).val(value);
        if ($f.hasClass('select-picker') || $f.parent().hasClass('bootstrap-select')) { $f.selectpicker('refresh'); $f.closest('.bootstrap-select').addClass('cai-hit'); } else { $f.addClass('cai-hit'); }
        $f.trigger('change');
        return true;
    };
</script>
@endonce
