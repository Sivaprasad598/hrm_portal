@once
<style>
    .po-ms td { vertical-align: middle; } .po-ms .po-amt { white-space: nowrap; font-size: 13px; color: #475467; }
    .po-bar { height: 6px; border-radius: 3px; background: #eaecf0; overflow: hidden; margin-top: 4px; } .po-bar > span { display: block; height: 100%; background: #12b76a; }
    .po-check li { list-style: none; display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; border-bottom: 1px solid #f2f4f7; font-size: 13.5px; }
    .po-check ul { padding: 0; margin: 0; } .po-check .code { flex: none; width: 64px; color: #667085; font-size: 12px; padding-top: 2px; }
    .po-check .what { flex: 1 1 auto; } .po-check .who { font-size: 12px; color: #667085; }
    @media (max-width: 767.98px) { .po-ms thead { display: none; } .po-ms tr { display: block; border-bottom: 1px solid #eaecf0; padding: 6px 0; } .po-ms td { display: block; border: 0 !important; padding: 3px 0 !important; } }
</style>
<script>
    // Save the PO form with its file; follow the panel the answer names.
    window.poSubmit = function (form, url) {
        var $form = $(form);
        $.easyAjax({ url: url, container: '#' + $form.attr('id'), type: 'POST', file: true, blockUI: true, disableButton: true,
            buttonSelector: '#' + $form.attr('id') + ' [type="submit"]',
            success: function (r) { if (r.status !== 'success') { return; } r.panel ? window.crmReloadPanel(r.panel) : PageSwap.reload(); } });
    };
</script>
@endonce
