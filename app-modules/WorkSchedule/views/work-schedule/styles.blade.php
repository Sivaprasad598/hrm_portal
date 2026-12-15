{{-- Work -> Schedule & Map: the shared look (list, project head, tabs, Gantt, map). --}}
@once
@include('project-tracker.partials.dash-styles')
<style>
    /* the theme paints every .pd-head as gradient text (see-through): plain here, so the counts and pills beside the titles show */
    body.epic .ws-page .pd-head { background: none !important; -webkit-text-fill-color: initial !important; font-size: 14px !important; font-weight: 400 !important; color: inherit !important; }
    body.epic .ws-page .pd-head > :first-child { -webkit-text-fill-color: initial !important; font-size: 13px; font-weight: 600; color: #475467; }
    .ws-tiles { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 16px; }
    .ws-tile { display: block; background: #fff; border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); color: inherit; border: 2px solid transparent; }
    .ws-tile:hover { text-decoration: none; color: inherit; border-color: #eaecf0; }
    .ws-tile.is-on { border-color: var(--c, #cb6b4f); }
    .ws-tile span { display: block; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #667085; font-weight: 600; }
    .ws-tile b { display: block; font-size: 26px; line-height: 1.25; color: var(--c, #101828); margin: 4px 0 2px; }
    .ws-tile small { color: #667085; font-size: 12.5px; }

    .ws-pill { display: inline-block; font-size: 12px; font-weight: 600; border-radius: 999px; padding: 3px 10px; white-space: nowrap; }
    .ws-pill--blue { background: #eff8ff; color: #175cd3; } .ws-pill--green { background: #ecfdf3; color: #067647; }
    .ws-pill--amber { background: #fffaeb; color: #b54708; } .ws-pill--red { background: #fef3f2; color: #b42318; } .ws-pill--grey { background: #f2f4f7; color: #475467; }

    .ws-list { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 6px 18px; }
    .ws-row { display: grid; grid-template-columns: 52px minmax(0, 2.2fr) minmax(0, 1.2fr) minmax(0, 1.2fr) 150px; gap: 16px; align-items: center;
        padding: 14px 6px; border-bottom: 1px solid #f2f4f7; color: inherit; border-left: 3px solid var(--tc, #d0d5dd); padding-left: 12px; margin: 0 -6px; }
    .ws-row:last-child { border-bottom: 0; }
    .ws-row:hover { background: #fafbfc; text-decoration: none; color: inherit; }
    .ws-name { font-weight: 600; color: #101828; font-size: 14.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ws-sub { font-size: 12.5px; color: #667085; }
    .ws-k { font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; display: block; }
    .ws-v { font-size: 13.5px; color: #101828; }
    .ws-v.is-bad { color: #b42318; } .ws-v.is-warn { color: #b54708; } .ws-v.is-good { color: #067647; }
    .ws-icons { display: flex; gap: 10px; margin-top: 4px; font-size: 12px; color: #667085; flex-wrap: wrap; }
    .ws-icons .is-bad { color: #b42318; }

    /* one project */
    .ws-head { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 18px 20px; margin-bottom: 14px; display: flex; gap: 18px; align-items: flex-start;
        border-top: 3px solid var(--tc, #cb6b4f); }
    .ws-head .pd-ring { flex-basis: 64px; width: 64px; height: 64px; }
    .ws-head .pd-ring b { width: 52px; height: 52px; font-size: 14px; }
    .ws-head-main { flex: 1; min-width: 0; }
    .ws-head h3 { font-size: 19px; margin: 0 0 4px; color: #101828; }
    .ws-facts { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px 18px; margin-top: 12px; }
    .ws-facts > div b { display: block; font-size: 15px; color: #101828; font-weight: 600; }
    .ws-facts > div span { font-size: 12px; color: #667085; }
    .ws-facts .is-bad b { color: #b42318; } .ws-facts .is-warn b { color: #b54708; } .ws-facts .is-good b { color: #067647; }

    .ws-tabs { display: flex; gap: 4px; border-bottom: 1px solid #eaecf0; margin-bottom: 14px; overflow-x: auto; }
    .ws-tabs a { padding: 10px 14px; font-size: 14px; color: #475467; border-bottom: 2px solid transparent; white-space: nowrap; }
    .ws-tabs a:hover { color: #101828; text-decoration: none; }
    .ws-tabs a.active { color: #cb6b4f; border-bottom-color: #cb6b4f; font-weight: 600; }
    .ws-tabs a small { background: #f2f4f7; color: #475467; border-radius: 10px; padding: 1px 7px; margin-left: 4px; font-size: 11.5px; }

    .ws-say { font-size: 14px; line-height: 1.6; color: #344054; }
    .ws-say b { color: #101828; }
    .ws-pace { margin-top: 12px; }
    .ws-pace-row { display: grid; grid-template-columns: 120px 1fr 110px; gap: 10px; align-items: center; font-size: 13px; margin-bottom: 8px; }
    .ws-pace-bar { height: 10px; background: #f2f4f7; border-radius: 999px; overflow: hidden; }
    .ws-pace-bar i { display: block; height: 100%; border-radius: 999px; }
    .ws-block { display: grid; grid-template-columns: 1fr auto; gap: 2px 12px; padding: 10px 0; border-top: 1px solid #f2f4f7; font-size: 13.5px; }
    .ws-block:first-child { border-top: 0; }
    .ws-block small { grid-column: 1; color: #667085; font-size: 12px; }
    .ws-block em { grid-column: 2; grid-row: 1 / span 2; align-self: center; font-style: normal; font-size: 12px; }
    .ws-diff { width: 100%; font-size: 13px; border-collapse: collapse; }
    .ws-diff th { font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; font-weight: 600; padding: 6px 8px; border-bottom: 1px solid #eaecf0; text-align: left; }
    .ws-diff td { padding: 8px; border-bottom: 1px solid #f2f4f7; }
    .ws-diff .num { text-align: right; white-space: nowrap; }
    .ws-later { color: #b42318; font-weight: 600; } .ws-earlier { color: #067647; font-weight: 600; }

    /* Gantt */
    .ws-gbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin-bottom: 10px; }
    .ws-seg { display: inline-flex; background: #f2f4f7; border-radius: 8px; padding: 3px; }
    .ws-seg button { border: 0; background: transparent; padding: 5px 12px; border-radius: 6px; font-size: 13px; color: #475467; }
    .ws-seg button.active { background: #fff; color: #101828; box-shadow: 0 1px 2px rgba(16, 24, 40, .1); font-weight: 600; }
    .ws-gantt { display: grid; grid-template-columns: 300px 1fr; border: 1px solid #eaecf0; border-radius: 10px; overflow: hidden; background: #fff; }
    .ws-gnames { border-right: 1px solid #eaecf0; background: #fff; z-index: 2; }
    .ws-gtime { overflow-x: auto; position: relative; }
    .ws-ghead { height: 46px; border-bottom: 1px solid #eaecf0; background: #f9fafb; position: relative; }
    .ws-gnames .ws-ghead { display: flex; align-items: flex-end; padding: 0 12px 6px; font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; font-weight: 600; }
    .ws-gname { height: 36px; display: flex; align-items: center; gap: 6px; padding: 0 12px; border-bottom: 1px solid #f2f4f7; font-size: 13px; white-space: nowrap; overflow: hidden; }
    .ws-gname a { color: #101828; overflow: hidden; text-overflow: ellipsis; }
    .ws-gname.is-epic a { font-weight: 600; }
    .ws-gname .fa { width: 14px; text-align: center; font-size: 12px; }
    .ws-gname em { font-style: normal; margin-left: auto; font-size: 11px; color: #b42318; }
    .ws-gbody { position: relative; }
    .ws-glane { height: 36px; border-bottom: 1px solid #f2f4f7; position: relative; }
    .ws-gcell { position: absolute; top: 0; bottom: 0; border-left: 1px solid #f2f4f7; }
    .ws-gcell.is-off { background: #fafbfc; }
    .ws-gscale { position: absolute; font-size: 11px; color: #667085; white-space: nowrap; }
    .ws-gscale.top { top: 6px; font-weight: 600; color: #344054; }
    .ws-gscale.bot { bottom: 5px; }
    .ws-gb { position: absolute; top: 9px; height: 16px; border-radius: 5px; background: var(--bc); opacity: .28; }
    .ws-gb-fill { position: absolute; top: 9px; height: 16px; border-radius: 5px 0 0 5px; background: var(--bc); }
    .ws-gb-hit { position: absolute; top: 7px; height: 20px; cursor: pointer; border-radius: 5px; }
    .ws-gb-hit:hover { box-shadow: 0 0 0 2px rgba(16, 24, 40, .25); }
    .ws-gb.is-epic, .ws-gb-fill.is-epic { height: 8px; top: 13px; opacity: 1; }
    .ws-gb.is-epic { background: #d0d5dd; }
    .ws-gb.is-late { box-shadow: inset 0 0 0 2px #f04438; opacity: .45; }
    .ws-gbase { position: absolute; top: 28px; height: 4px; border-radius: 2px; background: #98a2b3; }
    .ws-gline { position: absolute; top: 0; bottom: 0; width: 0; border-left: 2px solid var(--lc); z-index: 1; pointer-events: none; }
    .ws-gline.is-dash { border-left-style: dashed; }
    .ws-gline span { position: absolute; top: 2px; left: 4px; font-size: 10.5px; font-weight: 600; color: var(--lc); background: rgba(255, 255, 255, .9); padding: 0 3px; border-radius: 3px; white-space: nowrap; }
    .ws-gkey { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; color: #667085; margin-top: 10px; }
    .ws-gkey i { display: inline-block; width: 18px; height: 8px; border-radius: 3px; margin-right: 5px; vertical-align: middle; }
    .ws-tip { position: fixed; z-index: 1060; background: #101828; color: #fff; font-size: 12.5px; line-height: 1.5; border-radius: 8px; padding: 8px 11px; pointer-events: none;
        max-width: 280px; box-shadow: 0 8px 24px rgba(16, 24, 40, .2); display: none; }
    .ws-tip b { display: block; font-size: 13px; }
    .ws-tip span { color: #d0d5dd; }

    /* map */
    .ws-map { display: grid; grid-template-columns: 1fr 300px; gap: 14px; }
    .ws-mapbox { position: relative; background: #f8fafc; border: 1px solid #eaecf0; border-radius: 12px; overflow: hidden; height: 620px; touch-action: none; }
    .ws-mapbox svg { width: 100%; height: 100%; display: block; cursor: grab; user-select: none; }
    .ws-mapbox svg.is-drag { cursor: grabbing; }
    .ws-mapctl { position: absolute; top: 10px; right: 10px; display: flex; flex-direction: column; gap: 6px; }
    .ws-mapctl button { width: 34px; height: 34px; border-radius: 8px; border: 1px solid #d0d5dd; background: #fff; color: #344054; font-size: 14px; }
    .ws-mapctl button:hover { background: #f9fafb; }
    .ws-scale { position: absolute; left: 12px; bottom: 10px; font-size: 11px; color: #475467; }
    .ws-scale i { display: block; height: 4px; border: 1px solid #475467; border-top: 0; margin-top: 2px; }
    .ws-north { position: absolute; left: 12px; top: 10px; font-size: 11px; color: #475467; font-weight: 700; text-align: center; }
    .ws-side { display: flex; flex-direction: column; gap: 14px; }
    .ws-side .pd-card { padding: 14px 16px; }
    .ws-layer { display: flex; align-items: center; gap: 8px; padding: 7px 0; border-top: 1px solid #f2f4f7; font-size: 13px; }
    .ws-layer:first-of-type { border-top: 0; }
    .ws-layer label { flex: 1; min-width: 0; margin: 0; display: flex; align-items: center; gap: 7px; cursor: pointer; }
    .ws-layer label span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ws-layer small { color: #98a2b3; white-space: nowrap; }
    .ws-legend div { display: flex; align-items: center; gap: 8px; font-size: 13px; padding: 3px 0; }
    .ws-legend i { width: 12px; height: 12px; border-radius: 3px; flex: 0 0 12px; }
    .ws-legend b { margin-left: auto; font-weight: 600; color: #344054; }
    .ws-feat { cursor: pointer; }
    .ws-feat.is-hl { stroke: #101828 !important; }
    .ws-empty { text-align: center; padding: 50px 20px; color: #667085; }
    .ws-empty .fa { font-size: 30px; color: #cb6b4f; margin-bottom: 10px; }

    @media (max-width: 1199px) {
        .ws-facts { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ws-map { grid-template-columns: 1fr; }
        .ws-mapbox { height: 460px; }
    }
    @media (max-width: 991px) {
        .ws-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ws-row { grid-template-columns: 52px minmax(0, 1fr) auto; }
        .ws-row .ws-col-date { display: none; }
    }
    @media (max-width: 575px) {
        .ws-head { flex-direction: column; }
        .ws-facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ws-row { grid-template-columns: 44px minmax(0, 1fr); gap: 10px; }
        .ws-row .pd-ring { width: 40px; height: 40px; flex-basis: 40px; } .ws-row .pd-ring b { width: 32px; height: 32px; font-size: 10.5px; }
        .ws-row .ws-col-state { grid-column: 2; }
        .ws-gantt { grid-template-columns: 150px 1fr; }
        .ws-pace-row { grid-template-columns: 90px 1fr 80px; }
        .ws-mapbox { height: 380px; }
    }
</style>
<script>
    window.wsPost = function (url, data, after) {
        $.easyAjax({ url: url, type: 'POST', data: $.extend({ _token: '{{ csrf_token() }}' }, data || {}), blockUI: true,
            success: function (r) { if (r.status === 'success') { after ? after(r) : PageSwap.reload(); } } });
    };
    window.wsDelete = function (url, question, after) {
        Swal.fire({ title: question || {!! json_encode(__('Delete this?')) !!}, icon: 'warning', showCancelButton: true, confirmButtonText: {!! json_encode(__('Delete')) !!}, cancelButtonText: {!! json_encode(__('Cancel')) !!},
            customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
            .then(function (res) { if (res.isConfirmed) { wsPost(url, { _method: 'DELETE' }, after); } });
    };
</script>
@endonce
