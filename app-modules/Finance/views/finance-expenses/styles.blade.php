{{-- Finance pages (expenses, payments, notes): the invoice list's look - tiles, the table, pills, chips. --}}
@once
<style>
    .iv-tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
    .iv-tile { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 16px 18px; display: flex; flex-direction: column; min-width: 0; }
    .iv-tile span { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: #667085; }
    .iv-tile b { font-size: 22px; color: #101828; margin: 4px 0 2px; white-space: nowrap; }
    .iv-tile small { font-size: 12px; color: #98a2b3; }
    .iv-tile.is-bad b { color: #b42318; } .iv-tile.is-warn b { color: #b54708; }
    .iv-table th { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #667085; background: #f9fafb; border-top: 0 !important; white-space: nowrap; padding: 12px 14px !important; }
    .iv-table td { vertical-align: middle !important; padding: 11px 14px !important; font-size: 13.5px; border-top: 1px solid #f2f4f7 !important; }
    .iv-table td small { display: block; font-size: 11.5px; color: #98a2b3; }
    .iv-table tr.is-off td { opacity: .55; }
    .iv-no { font-weight: 600; color: #101828; } .iv-no:hover { color: var(--epic-blue, #cb6b4f); text-decoration: none; }
    .iv-pill { font-size: 12px; font-weight: 600; border-radius: 12px; padding: 3px 10px; white-space: nowrap; display: inline-block; }
    .iv-pill--grey { background: #f2f4f7; color: #475467; } .iv-pill--blue { background: #eff8ff; color: #175cd3; }
    .iv-pill--amber { background: #fffaeb; color: #b54708; } .iv-pill--red { background: #fef3f2; color: #b42318; } .iv-pill--green { background: #ecfdf3; color: #067647; }
    .iv-pill--violet { background: #f4f3ff; color: #5925dc; }
    .iv-icon { display: inline-grid; place-items: center; width: 30px; height: 30px; border-radius: 7px; color: #667085; }
    .iv-icon:hover { background: #f2f4f7; color: #101828; text-decoration: none; }
    .fx-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .fx-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; background: #fff; color: #475467; font-size: 13px; font-weight: 500;
        box-shadow: 0 1px 2px rgba(16, 24, 40, .06); border: 1px solid #eaecf0; }
    .fx-chip b { font-weight: 600; color: #101828; }
    .fx-chip:hover { text-decoration: none; color: #101828; border-color: #d0d5dd; }
    .fx-chip.is-on { background: var(--epic-blue, #cb6b4f); border-color: var(--epic-blue, #cb6b4f); color: #fff; } .fx-chip.is-on b { color: #fff; }
    .fx-card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 16px 18px; margin-bottom: 16px; }
    .fx-card h5 { font-size: 14px; font-weight: 600; color: #101828; margin: 0 0 10px; }
    .fx-cats { display: flex; flex-wrap: wrap; gap: 8px 18px; font-size: 12.5px; color: #667085; }
    .fx-cats b { color: #344054; font-weight: 600; }
    .fx-dl { display: grid; grid-template-columns: 150px 1fr; gap: 8px 14px; font-size: 13.5px; margin: 0; }
    .fx-dl dt { color: #667085; font-weight: 500; } .fx-dl dd { margin: 0; color: #101828; min-width: 0; overflow-wrap: anywhere; }
    .fx-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .fx-box { border: 1px solid #eaecf0; border-radius: 10px; padding: 14px 16px; margin-top: 16px; }
    .fx-box h6 { font-size: 13.5px; font-weight: 600; margin: 0 0 10px; color: #101828; }
    .fx-rates { display: inline-flex; gap: 4px; margin-top: 6px; flex-wrap: wrap; }
    .fx-rates button { border: 1px solid #d0d5dd; background: #fff; border-radius: 6px; font-size: 12px; padding: 2px 8px; color: #475467; }
    .fx-rates button:hover { border-color: var(--epic-blue, #cb6b4f); color: var(--epic-blue, #cb6b4f); }
    .fx-muted { color: #98a2b3; font-size: 12px; }
    @media (max-width: 991px) { .iv-tiles { grid-template-columns: 1fr 1fr; } .fx-dl { grid-template-columns: 1fr; gap: 2px 0; } .fx-dl dd { margin-bottom: 8px; } }
</style>
<script>
    // Finance side panels: post a form (files included) or a plain action, then show the page under the panel again.
    window.fxPost = function (url, data, button) {
        $.easyAjax({ url: url, type: 'POST', data: $.extend({ _token: '{{ csrf_token() }}' }, data || {}), blockUI: true, disableButton: !!button,
            buttonSelector: button || null, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
    };
    window.fxDelete = function (url, question) {
        Swal.fire({ title: question || {!! json_encode(__('Delete this?')) !!}, icon: 'warning', showCancelButton: true, confirmButtonText: {!! json_encode(__('Delete')) !!}, cancelButtonText: {!! json_encode(__('Cancel')) !!},
            customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
            .then(function (res) { if (res.isConfirmed) { fxPost(url, { _method: 'DELETE' }); } });
    };
</script>
@endonce
