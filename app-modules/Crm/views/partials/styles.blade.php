{{-- The CRM screens' one look (Sales -> Accounts, CRM Settings, and the later modules). --}}
@once
<style>
    .crm-tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 1px solid var(--epic-line, #eaecf0); margin-bottom: 16px; }
    .crm-tabs a { padding: 10px 16px; font-size: 14px; color: #475467; border-bottom: 2px solid transparent; margin-bottom: -1px; }
    .crm-tabs a:hover { color: var(--epic-text, #1d2939); text-decoration: none; }
    .crm-tabs a.is-active { color: var(--epic-blue, #cb6b4f); border-bottom-color: var(--epic-blue, #cb6b4f); font-weight: 600; }
    .crm-tabs a .crm-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 6px; border-radius: 10px; background: #f2f4f7; font-size: 12px; text-align: center; }
    .crm-card { background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; }
    .crm-card-head { padding: 16px 20px; border-bottom: 1px solid var(--epic-line, #eaecf0); }
    .crm-card-head h5 { margin: 0; font-size: 16px; font-weight: 600; }
    .crm-card-head p { margin: 4px 0 0; font-size: 13px; color: #667085; }
    .crm-card-body { padding: 20px; }
    .crm-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .crm-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid var(--epic-line, #eaecf0); border-radius: 18px; background: #fff; font-size: 13px; color: #344054; }
    .crm-chip b { font-weight: 700; }
    .crm-chip.is-active { border-color: var(--epic-blue, #cb6b4f); color: var(--epic-blue, #cb6b4f); background: #fff7f4; }
    a.crm-chip:hover { text-decoration: none; border-color: #d0d5dd; }
    .crm-table { width: 100%; font-size: 13.5px; }
    .crm-table th { padding: 10px 12px; font-size: 12px; font-weight: 600; color: #667085; text-transform: uppercase; letter-spacing: .03em; background: #f9fafb; border-bottom: 1px solid var(--epic-line, #eaecf0); white-space: nowrap; }
    .crm-table td { padding: 12px; border-bottom: 1px solid #f2f4f7; vertical-align: middle; }
    .crm-table tr:last-child td { border-bottom: 0; }
    .crm-table tbody tr:hover td { background: #fcfcfd; }
    .crm-muted { color: #667085; font-size: 12.5px; }
    .crm-code { display: inline-block; padding: 2px 8px; border-radius: 6px; background: #f2f4f7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; font-weight: 600; color: #344054; }
    .crm-code.is-missing { background: #fef3f2; color: #b42318; font-family: inherit; font-weight: 500; }
    .crm-badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; background: #f2f4f7; color: #344054; white-space: nowrap; }
    .crm-badge[data-v="prospect"] { background: #eff8ff; color: #175cd3; }
    .crm-badge[data-v="active"] { background: #ecfdf3; color: #027a48; }
    .crm-badge[data-v="at_risk"] { background: #fef3f2; color: #b42318; }
    .crm-badge[data-v="dormant"] { background: #f2f4f7; color: #475467; }
    .crm-badge[data-v="reactivated"] { background: #f4f3ff; color: #5925dc; }
    .crm-badge.is-off { background: #f2f4f7; color: #98a2b3; }
    .crm-warn { padding: 10px 14px; border-radius: 8px; background: #fffaeb; border: 1px solid #fedf89; color: #93370d; font-size: 13px; }
    .crm-note { padding: 10px 14px; border-radius: 8px; background: var(--epic-page, #f6f7f9); font-size: 13px; color: #475467; }
    .crm-panel { padding: 0 20px 20px; }
    .crm-panel-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 18px 0 6px; }
    .crm-panel-head h4 { margin: 0; font-size: 19px; font-weight: 600; }
    .crm-timeline { list-style: none; margin: 0; padding: 0; }
    .crm-timeline li { position: relative; padding: 0 0 16px 26px; }
    .crm-timeline li:before { content: ''; position: absolute; left: 7px; top: 18px; bottom: 0; width: 2px; background: #eaecf0; }
    .crm-timeline li:last-child:before { display: none; }
    .crm-timeline .crm-dot { position: absolute; left: 0; top: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; border: 3px solid var(--epic-blue, #cb6b4f); }
    .crm-timeline .crm-when { font-size: 12px; color: #667085; }
    .crm-timeline .crm-what { font-size: 13.5px; margin-top: 2px; white-space: pre-line; }
    .crm-timeline .crm-next { display: inline-block; margin-top: 6px; padding: 3px 10px; border-radius: 6px; background: #fff7f4; color: #b54708; font-size: 12.5px; }
    .crm-form .form-group { margin: 0 0 14px !important; }
    .crm-form label { font-size: 13.5px; margin-bottom: 6px; color: var(--epic-text, #28313c); }
    .crm-form .form-control:not(textarea), .crm-form .bootstrap-select > .dropdown-toggle { height: 40px !important; }
    .crm-form .bootstrap-select { width: 100% !important; }
    .crm-form .crm-help { display: block; margin-top: 4px; font-size: 12px; color: #8a94a6; }
    .crm-form sup { color: #d64545; font-size: 13px; top: 0; }
    .crm-form .crm-section { margin: 6px 0 12px; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #98a2b3; }
    .crm-actions { display: flex; flex-wrap: wrap; gap: 10px; padding-top: 6px; }
    /* a select list opened in a short pop-up: the pop-up grows instead of cutting the list off */
    body .task-detail-panel.crm-list-open .t-d-inner-panel { min-height: min(740px, calc(100vh - 64px)); }
    .crm-panel .bootstrap-select .dropdown-menu .inner { max-height: 280px !important; }
    @media (max-width: 767.98px) { .crm-card-body { padding: 14px; } .crm-panel { padding: 0 14px 14px; }
        .crm-panel .bootstrap-select > .dropdown-menu { max-width: 100%; }
        .crm-panel .bootstrap-select .dropdown-menu li a, .crm-panel .bootstrap-select .dropdown-menu li a span.text { white-space: normal; overflow-wrap: anywhere; } }
</style>
<script>
    // Before a select list opens its place is worked out: make room first (styles: .crm-list-open).
    $(document).off('.crmList').on('show.bs.select.crmList hidden.bs.select.crmList', '.crm-panel select', function (e) {
        $(this).closest('.task-detail-panel').toggleClass('crm-list-open', e.type === 'show');
    });
    // Post a CRM form; on success reload the side panel in place (a panel link) or the page behind it.
    window.crmSubmit = function (form, url, options) {
        options = options || {};
        var $form = $(form);
        $.easyAjax({
            url: url, container: '#' + $form.attr('id'), type: 'POST', blockUI: true, disableButton: true,
            buttonSelector: options.button || ('#' + $form.attr('id') + ' [type="submit"]'),
            file: !!options.file, data: options.file ? null : $form.serialize(),
            success: function (response) {
                if (response.status !== 'success') { return; }
                if (options.panel) { window.crmReloadPanel(options.panel); } else { PageSwap.reload(); }
            }
        });
    };
    // Load a URL into the open side panel (after an activity / file is added), or reload the page when no panel is open.
    window.crmReloadPanel = function (url) {
        if (!$(RIGHT_MODAL).hasClass('in')) { PageSwap.reload(); return; }
        $.easyAjax({ url: url, type: 'GET', blockUI: true, success: function (r) {
            if (r && r.html) { $(RIGHT_MODAL_CONTENT).html(r.html); }
        } });
    };
    window.crmDelete = function (url, text, panelUrl) {
        Swal.fire({ title: {!! json_encode(__('Are you sure?')) !!}, text: text, icon: 'warning', showCancelButton: true, confirmButtonText: {!! json_encode(__('Yes, remove')) !!}, cancelButtonText: {!! json_encode(__('Cancel')) !!},
            customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
            .then(function (result) {
                if (!result.isConfirmed) { return; }
                $.easyAjax({ url: url, type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', _method: 'DELETE' },
                    success: function (r) { if (r.status === 'success') { panelUrl ? window.crmReloadPanel(panelUrl) : PageSwap.reload(); } } });
            });
    };
</script>
@endonce
