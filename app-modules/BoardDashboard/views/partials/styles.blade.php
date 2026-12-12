{{-- Board Dashboard look: a dark header with the three.js wave, report tabs, white cards on a soft canvas. --}}
<style>
    .bd-board { --bi-ink: #101828; --bi-ink2: #475467; --bi-ink3: #98a2b3; --bi-line: #eaecf0; --bi-brand: #cb6b4f; padding-top: 18px !important; }

    /* header */
    .bdx-hero { position: relative; overflow: hidden; border-radius: 16px; margin-bottom: 14px; color: #fff;
        background: radial-gradient(120% 140% at 0% 0%, #2b2f3d 0%, #161a24 55%, #120f14 100%); box-shadow: 0 10px 30px rgba(16, 24, 40, .18); }
    .bdx-hero::after { content: ''; position: absolute; inset: 0; pointer-events: none;
        background: linear-gradient(90deg, rgba(18, 20, 28, .92) 0%, rgba(18, 20, 28, .55) 45%, rgba(18, 20, 28, .15) 100%); }
    .bdx-hero-3d { position: absolute; inset: 0; }
    .bdx-hero-3d canvas { display: block; width: 100% !important; height: 100% !important; }
    .bdx-hero-in { position: relative; z-index: 1; padding: 20px 22px 16px; }
    .bdx-hero-top { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
    html body .bd-board .bdx-title h2 { margin: 0 0 4px; font-size: 22px; font-weight: 700; color: #fff !important; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; letter-spacing: -.01em; }
    .bdx-title p { margin: 0; font-size: 13px; color: rgba(255, 255, 255, .7); }
    .bdx-title p b { color: #fff; font-weight: 600; }
    .bdx-badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; padding: 3px 10px; border-radius: 999px; background: rgba(255, 255, 255, .14); color: #fff; }
    .bdx-badge.is-sample { background: rgba(251, 179, 21, .2); color: #fde68a; }
    .bdx-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    html body .bd-board .bdx-btn { height: 36px; display: inline-flex; align-items: center; gap: 7px; padding: 0 13px; border-radius: 10px; font-size: 13px; font-weight: 500;
        color: #fff; background: rgba(255, 255, 255, .1); border: 1px solid rgba(255, 255, 255, .16); backdrop-filter: blur(6px); transition: background .15s; cursor: pointer; }
    html body .bd-board .bdx-btn:hover { background: rgba(255, 255, 255, .2); color: #fff; text-decoration: none; }
    html body .bd-board .bdx-btn.is-icon { width: 36px; padding: 0; justify-content: center; }
    .bdx-actions .btn { height: 36px; border-radius: 10px; }
    .bdx-slicers { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 16px; }
    .bdx-seg { display: inline-flex; flex-wrap: wrap; gap: 2px; padding: 3px; border-radius: 11px; background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .12); }
    .bdx-seg a { padding: 6px 12px; border-radius: 8px; font-size: 12.5px; font-weight: 500; color: rgba(255, 255, 255, .78); white-space: nowrap; }
    .bdx-seg a:hover { color: #fff; text-decoration: none; background: rgba(255, 255, 255, .08); }
    .bdx-seg a.is-on { background: #fff; color: #101828; box-shadow: 0 1px 3px rgba(0, 0, 0, .2); }
    .bdx-range { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; height: 38px; border-radius: 11px; background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .12); color: rgba(255, 255, 255, .7); font-size: 12.5px; }
    .bdx-range.is-on { border-color: #fff; }
    .bdx-range input { background: transparent; border: 0; color: #fff; font-size: 12.5px; width: 122px; color-scheme: dark; }
    .bdx-range input:focus { outline: none; }

    .bdx-note-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 9px 14px; margin-bottom: 14px; border-radius: 12px; background: #fffaeb; border: 1px solid #fedf89; font-size: 13px; color: #93370d; }
    .bdx-note-bar a { margin-left: auto; font-weight: 600; color: #93370d; text-decoration: underline; }

    /* report tabs */
    .bdx-tabs { display: flex; gap: 4px; margin-bottom: 16px; border-bottom: 1px solid var(--bi-line); overflow-x: auto; scrollbar-width: none; }
    .bdx-tabs::-webkit-scrollbar { display: none; }
    .bdx-tabs button { display: inline-flex; align-items: center; gap: 8px; padding: 10px 14px; border: 0; background: none; font-size: 13.5px; font-weight: 600; color: var(--bi-ink3); border-bottom: 2px solid transparent; margin-bottom: -1px; white-space: nowrap; cursor: pointer; }
    .bdx-tabs button:hover { color: var(--bi-ink2); }
    .bdx-tabs button.is-on { color: var(--bi-ink); border-bottom-color: var(--bi-brand); }
    .bdx-pane { display: none; animation: biIn .25s ease; }
    .bdx-pane.is-on { display: block; }
    @keyframes biIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

    /* headline numbers */
    .bdx-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 14px; }
    .bdx-kpi { position: relative; display: flex; flex-direction: column; align-items: flex-start; text-align: left; background: #fff; border: 1px solid var(--bi-line); border-radius: 14px;
        padding: 14px 16px 8px; cursor: pointer; transition: box-shadow .15s, transform .15s; min-width: 0; }
    .bdx-kpi:hover, .bdx-kpi:focus-visible { box-shadow: 0 8px 22px rgba(16, 24, 40, .08); transform: translateY(-1px); outline: none; }
    .bdx-kpi-label { font-size: 12.5px; font-weight: 600; color: var(--bi-ink2); }
    .bdx-kpi-value { font-size: 26px; font-weight: 700; color: var(--bi-ink); letter-spacing: -.02em; line-height: 1.2; margin: 4px 0 4px; white-space: nowrap; }
    .bdx-kpi-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; min-height: 22px; }
    .bdx-kpi-meta small { font-size: 12px; color: var(--bi-ink3); }
    .bdx-kpi .bdx-chart { width: 100%; margin-top: 6px; }
    .bdx-kpi-bar { display: block; width: 100%; height: 8px; border-radius: 99px; background: #f2f4f7; margin-top: 18px; overflow: hidden; }
    .bdx-kpi-bar i { display: block; height: 100%; border-radius: 99px; background: #f18a59; }
    .bdx-kpi-foot { font-size: 11.5px; color: var(--bi-ink3); margin-top: 6px; }
    .bd-chg { display: inline-flex; align-items: center; gap: 3px; font-size: 11px; font-weight: 600; padding: 2px 7px; border-radius: 999px; white-space: nowrap; }
    .bd-chg.is-good { background: #ecfdf3; color: #067647; }
    .bd-chg.is-bad { background: #fef3f2; color: #b42318; }
    .bd-chg.is-flat { background: #f2f4f7; color: #667085; }

    /* small figure tiles */
    .bdx-tiles { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 14px; }
    .bdx-tiles.is-inner { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin: 0; }
    .bdx-tiles.is-flat { margin: 0; }
    .bdx-tile { background: #fff; border: 1px solid var(--bi-line); border-left: 3px solid #257de0; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; min-width: 0; }
    .bdx-tiles.is-inner .bdx-tile { background: #f9fafb; border: 0; border-left: 3px solid #d0d5dd; }
    .bdx-tile span { font-size: 12px; font-weight: 600; color: var(--bi-ink2); }
    html body .bd-board .bdx-tile b { font-size: 20px; font-weight: 700; color: var(--bi-ink); line-height: 1.3; }
    .bdx-tile small { font-size: 11.5px; color: var(--bi-ink3); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bdx-tile.is-bad { border-left-color: #dc3c3d; } .bdx-tile.is-bad b { color: #b42318; }
    .bdx-tile.is-warn { border-left-color: #fbb315; }

    /* cards */
    .bdx-grid { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 14px; margin-bottom: 14px; }
    .bdx-span-4 { grid-column: span 4; } .bdx-span-5 { grid-column: span 5; } .bdx-span-6 { grid-column: span 6; }
    .bdx-span-7 { grid-column: span 7; } .bdx-span-8 { grid-column: span 8; } .bdx-span-12 { grid-column: span 12; }
    .bdx-grid > div { min-width: 0; display: flex; flex-direction: column; }
    .bdx-card { background: #fff; border: 1px solid var(--bi-line); border-radius: 14px; padding: 14px 16px; flex: 1; min-width: 0; position: relative; }
    .bdx-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 8px; }
    .bdx-card-head h5, .bdx-details summary h5 { margin: 0; font-size: 14px; font-weight: 700; color: var(--bi-ink); display: flex; align-items: center; gap: 8px; }
    .bdx-card-head h5 i, .bdx-details summary h5 i { color: var(--bi-ink3); font-size: 14px; }
    .bdx-card-head span, .bdx-details summary > span { display: block; font-size: 12px; color: var(--bi-ink3); margin-top: 2px; }
    .bdx-focus { border: 0; background: none; color: var(--bi-ink3); width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; cursor: pointer; flex: 0 0 28px; }
    .bdx-focus:hover { background: #f2f4f7; color: var(--bi-ink); }
    .bdx-card.is-focus { position: fixed; inset: 24px; z-index: 1060; box-shadow: 0 30px 80px rgba(16, 24, 40, .35); display: flex; flex-direction: column; }
    .bdx-card.is-focus .bdx-chart { flex: 1; height: auto !important; }
    .bdx-shade { position: fixed; inset: 0; background: rgba(16, 24, 40, .45); z-index: 1059; }
    .bdx-chart { width: 100%; }
    .bdx-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; min-height: 180px; color: var(--bi-ink3); font-size: 13px; text-align: center; padding: 12px; }
    .bdx-empty i { font-size: 24px; color: #d0d5dd; }

    .bdx-insights { display: flex; flex-direction: column; gap: 8px; }
    .bdx-insight { display: flex; gap: 10px; align-items: flex-start; padding: 9px 11px; border-radius: 10px; font-size: 13px; line-height: 1.45; color: var(--bi-ink2); background: #f9fafb; }
    .bdx-insight i { margin-top: 1px; }
    .bdx-insight.is-good i { color: #0aac23; } .bdx-insight.is-bad i { color: #dc3c3d; } .bdx-insight.is-info i { color: #257de0; }

    .bdx-people { display: flex; flex-direction: column; gap: 7px; margin-top: 4px; }
    .bdx-people div { display: grid; grid-template-columns: 110px 1fr 40px; gap: 8px; align-items: center; font-size: 12.5px; }
    .bdx-people span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--bi-ink2); }
    .bdx-people i, .bdx-load i { display: block; height: 7px; border-radius: 99px; background: #f2f4f7; overflow: hidden; }
    .bdx-people i b, .bdx-load i b { display: block; height: 100%; border-radius: 99px; background: #257de0; }
    .bdx-people em { font-style: normal; text-align: right; font-weight: 600; color: var(--bi-ink); }
    .bdx-load { margin-top: 14px; display: flex; flex-direction: column; gap: 6px; }
    .bdx-load div { display: flex; justify-content: space-between; font-size: 13px; color: var(--bi-ink2); }
    .bdx-load i.is-warn b { background: #fbb315; } .bdx-load i.is-bad b { background: #dc3c3d; }
    .bdx-load small { font-size: 11.5px; color: var(--bi-ink3); }

    .bdx-details { padding: 0; }
    .bdx-details summary { list-style: none; cursor: pointer; padding: 14px 16px; display: flex; align-items: center; gap: 10px; }
    .bdx-details summary::-webkit-details-marker { display: none; }
    .bdx-details summary > span { margin: 0; }
    .bdx-details .bdx-chev { margin-left: auto; color: var(--bi-ink3); transition: transform .2s; }
    .bdx-details[open] .bdx-chev { transform: rotate(180deg); }
    .bdx-details .table-responsive, .bdx-details .bdx-foot { padding: 0 16px 14px; }
    .bdx-table { width: 100%; font-size: 13px; }
    .bdx-table th { font-size: 12px; color: var(--bi-ink3); font-weight: 600; padding: 6px; }
    .bdx-table td { padding: 7px 6px; border-top: 1px solid #f2f4f7; white-space: nowrap; color: var(--bi-ink2); }
    .bdx-table td:not(:first-child), .bdx-table th:not(:first-child) { text-align: right; }
    .bdx-table tr.is-total td { font-weight: 700; color: var(--bi-ink); border-top: 1px solid #d0d5dd; }
    .bdx-foot { display: flex; gap: 6px; font-size: 12px; color: var(--bi-ink3); }

    /* ECharts table view and tooltip */
    .bdx-dv { padding: 4px 6px; font-size: 12.5px; }
    .bdx-dv table { width: 100%; border-collapse: collapse; }
    .bdx-dv th { text-align: right; font-weight: 600; color: #475467; padding: 6px 8px; border-bottom: 1px solid #eaecf0; position: sticky; top: 0; background: #fff; }
    .bdx-dv td { text-align: right; padding: 6px 8px; border-bottom: 1px solid #f2f4f7; color: #101828; }
    .bdx-dv th:first-child, .bdx-dv td:first-child { text-align: left; }

    @media (max-width: 1199px) {
        .bdx-kpis, .bdx-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .bdx-span-4, .bdx-span-5, .bdx-span-7, .bdx-span-8 { grid-column: span 12; }
        .bdx-span-6 { grid-column: span 6; }
    }
    @media (max-width: 767px) {
        .bdx-hero-in { padding: 16px 14px 14px; }
        .bdx-title h2 { font-size: 19px; }
        .bdx-btn span { display: none; }
        html body .bd-board .bdx-btn { width: 36px; padding: 0; justify-content: center; }
        .bdx-range { width: 100%; } .bdx-range input { flex: 1; width: auto; min-width: 0; }
        .bdx-kpis, .bdx-tiles { gap: 10px; }
        .bdx-kpi-value { font-size: 21px; }
        .bdx-span-6 { grid-column: span 12; }
        .bdx-focus { display: none; }
        .bdx-card.is-focus { inset: 8px; }
    }

    /* the board pack: every tab, cards whole */
    @media print {
        #header, aside, .epic-strip, [class^="epic-strip"], .bdx-actions, .bdx-slicers, .bdx-tabs, .bdx-hero-3d, .bdx-focus, .preloader-container, .aa-drawer-wrap, .bdx-note-bar a { display: none !important; }
        .body-wrapper, .main-container, #fullscreen { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important; }
        .bd-board { padding: 0 !important; }
        .bdx-hero { background: #fff !important; color: #101828; box-shadow: none; border: 1px solid #eaecf0; }
        .bdx-hero::after { display: none; }
        .bdx-title h2, .bdx-title p, .bdx-title p b { color: #101828 !important; }
        .bdx-pane { display: block !important; animation: none; }
        .bdx-pane::before { content: attr(data-title); display: block; font-size: 16px; font-weight: 700; margin: 14px 0 8px; break-after: avoid; }
        .bdx-kpi, .bdx-card, .bdx-tile { box-shadow: none !important; break-inside: avoid; }
        .bdx-details:not([open]) .table-responsive { display: block; }
    }
</style>
