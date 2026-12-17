{{-- Project Delivery: the few styles its screens add to the CRM's. --}}
@once
<style>
    .crm-panel .crm-section { margin: 6px 0 12px; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #98a2b3; }
    .dl-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; }
    .dl-bar { height: 6px; border-radius: 3px; background: #eaecf0; overflow: hidden; } .dl-bar > span { display: block; height: 100%; background: var(--c, #12b76a); }
    .dl-filters { flex-wrap: wrap !important; } .dl-filters > [class*="col-"] { flex: 1 1 22% !important; min-width: 170px !important; }
    .dl-item { border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; background: #fff; }
    .dl-item-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .dl-item-head b { font-weight: 600; }
    .dl-inline { border-top: 1px dashed #e4e7ec; margin-top: 10px; padding-top: 10px; }
    .dl-stars { display: inline-flex; gap: 2px; font-size: 20px; color: #d0d5dd; } .dl-stars .on { color: #f79009; }
    .dl-rate { display: flex; gap: 8px; } .dl-rate label { display: flex; align-items: center; gap: 4px; padding: 6px 12px; border: 1px solid #e4e7ec; border-radius: 8px; cursor: pointer; margin: 0; }
    .dl-rate input:checked + span { font-weight: 700; color: var(--epic-blue, #cb6b4f); }
    @media (max-width: 575.98px) { .dl-rate { flex-wrap: wrap; } }
</style>
<script>
    // Save a delivery form (with files); follow the panel the answer names.
    window.dlSubmit = function (form, url) {
        var $form = $(form);
        $.easyAjax({ url: url, container: '#' + $form.attr('id'), type: 'POST', file: true, blockUI: true, disableButton: true, buttonSelector: '#' + $form.attr('id') + ' [type="submit"]',
            success: function (r) { if (r.status !== 'success') { return; } r.panel ? window.crmReloadPanel(r.panel) : PageSwap.reload(); } });
    };
    // Open one of the panel's hidden parts (a status form, the change order form), closing the others.
    window.dlOpen = function (id) {
        $('.dl-part').not('#' + id).hide();
        $('#' + id).toggle();
        if ($('#' + id).is(':visible')) { $('#' + id)[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    };
</script>
@endonce
