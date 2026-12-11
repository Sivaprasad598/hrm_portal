@once
<style>
    .op-stage { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; color: var(--c); background: color-mix(in srgb, var(--c) 12%, #fff); }
    .op-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .op-kpi { background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 10px 12px; }
    .op-kpi b { display: block; font-size: 20px; font-weight: 600; line-height: 1.2; } .op-kpi span { font-size: 12px; color: #667085; }
    .op-kv { display: grid; grid-template-columns: 180px 1fr; gap: 6px 14px; font-size: 13.5px; } .op-kv dt { color: #667085; font-weight: 400; } .op-kv dd { margin: 0; }
    @media (max-width: 575.98px) { .op-kv { grid-template-columns: 1fr; } .op-kv dd { margin-bottom: 6px; } }
    .op-banner { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; margin-bottom: 12px; font-size: 13.5px; }
    .op-banner.is-pending, .op-banner.is-warn { background: #fffaeb; border: 1px solid #fedf89; } .op-banner.is-approved, .op-banner.is-ok { background: #ecfdf3; }
    .op-banner.is-rejected, .op-banner.is-late { background: #fef3f2; color: #b42318; } .op-banner.is-info { background: #eff8ff; }
    .op-col-sum { font-size: 11.5px; color: #667085; margin-top: 2px; }
    .op-flag { display: inline-block; font-size: 11px; font-weight: 600; padding: 0 6px; border-radius: 8px; margin-right: 4px; }
    .op-flag[data-f="overdue"] { background: #fef3f2; color: #b42318; } .op-flag[data-f="stale"] { background: #fffaeb; color: #b54708; }
    .op-gates { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
    .op-gate { border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 10px 12px; }
    .op-gate h6 { font-size: 13px; font-weight: 600; margin-bottom: 6px; }
    .op-gate li { font-size: 13px; margin-bottom: 3px; list-style: none; } .op-gate ul { padding: 0; margin: 0; }
    .op-gate .soft { color: #667085; }
    .qt-lines td { vertical-align: top; } .qt-lines input, .qt-lines select, .qt-lines textarea { font-size: 13px; }
    .qt-lines .n { text-align: right; white-space: nowrap; }
    .qt-sum { display: grid; grid-template-columns: 1fr auto; gap: 4px 16px; font-size: 13.5px; max-width: 360px; margin-left: auto; }
    .qt-sum .grand { font-weight: 700; font-size: 15px; border-top: 1.5px solid #1d2433; padding-top: 4px; }
    .qt-margin { border: 1px dashed #d0d5dd; border-radius: 10px; padding: 10px 12px; background: #fcfcfd; }
    .qt-margin b.low { color: #b42318; } .qt-margin b.ok { color: #027a48; }
    @media (max-width: 767.98px) { .qt-lines thead { display: none; } .qt-lines tr { display: block; border-bottom: 1px solid #eaecf0; padding: 6px 0; } .qt-lines td { display: block; border: 0 !important; padding: 3px 0 !important; } .qt-sum { max-width: none; } }
</style>
<script>
    // Save a form; follow the panel the answer names (the opportunity / quote), else reload the page.
    window.opSubmit = function (form, url, extra) {
        var $form = $(form);
        $.easyAjax({ url: url, container: '#' + $form.attr('id'), type: 'POST', blockUI: true, disableButton: true,
            buttonSelector: '#' + $form.attr('id') + ' [type="submit"]', data: $form.serialize() + (extra || ''),
            success: function (r) { if (r.status !== 'success') { return; } r.panel ? window.crmReloadPanel(r.panel) : PageSwap.reload(); } });
    };
    window.opPost = function (url, data) {
        $.easyAjax({ url: url, type: 'POST', blockUI: true, data: $.extend({ _token: '{{ csrf_token() }}' }, data || {}),
            success: function (r) { if (r.status !== 'success') { return; } r.panel ? window.crmReloadPanel(r.panel) : PageSwap.reload(); } });
    };
</script>
@endonce
