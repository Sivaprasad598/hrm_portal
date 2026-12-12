{{-- Schedule & Map, the people side: Team tab, suggested people, Alerts. --}}
@once
<style>
    .wt-person { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .wt-av { width: 32px; height: 32px; border-radius: 50%; flex: 0 0 32px; object-fit: cover; background: #f2f4f7; color: #475467; font-size: 12px; font-weight: 600;
        display: inline-flex; align-items: center; justify-content: center; }
    .wt-person b { display: block; font-size: 13.5px; color: #101828; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .wt-person small { display: block; font-size: 12px; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .wt-leave { border-top: 1px solid #f2f4f7; padding: 12px 0; }
    .wt-leave:first-of-type { border-top: 0; padding-top: 4px; }
    .wt-leave-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .wt-chips { display: flex; flex-wrap: wrap; gap: 5px; margin: 8px 0 4px 42px; }
    .wt-chip { font-size: 11.5px; border-radius: 6px; padding: 2px 7px; background: #f2f4f7; color: #344054; white-space: nowrap; }
    .wt-chip.is-pending { background: #fffaeb; color: #b54708; border: 1px dashed #fec84b; }
    .wt-items { margin: 6px 0 0 42px; }
    .wt-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 10px; align-items: center; padding: 6px 0; border-top: 1px dashed #eaecf0; font-size: 13px; }
    .wt-item a.text-dark { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wt-item small { grid-column: 1; color: #667085; font-size: 12px; }
    .wt-item .wt-act { grid-column: 2; grid-row: 1 / span 2; display: flex; gap: 6px; align-items: center; }
    .wt-row { display: grid; grid-template-columns: minmax(0, 1fr) 70px; gap: 6px 12px; align-items: center; padding: 10px 0; border-top: 1px solid #f2f4f7; }
    .wt-row .wt-row-bar { grid-column: 1 / span 2; grid-row: 2; padding-left: 42px; }
    .wt-row:first-of-type { border-top: 0; }
    .wt-bar { height: 8px; background: #f2f4f7; border-radius: 999px; overflow: hidden; }
    .wt-bar i { display: block; height: 100%; border-radius: 999px; background: #2e90fa; }
    .wt-bar i.is-warn { background: #f79009; } .wt-bar i.is-bad { background: #f04438; }
    .wt-bar-k { display: flex; justify-content: space-between; font-size: 11.5px; color: #667085; margin-top: 3px; }
    .wt-load { text-align: right; font-weight: 600; font-size: 13px; }
    .wt-load.is-bad { color: #b42318; } .wt-load.is-warn { color: #b54708; } .wt-load.is-good { color: #067647; }

    /* suggested people */
    .wt-need { background: #f9fafb; border-radius: 10px; padding: 12px 14px; font-size: 13px; color: #344054; margin-bottom: 14px; }
    .wt-need b { color: #101828; }
    .wt-cand { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; }
    .wt-cand.is-best { border-color: #84caff; box-shadow: 0 0 0 3px #eff8ff; }
    .wt-cand-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .wt-score { font-size: 12px; font-weight: 700; color: #175cd3; background: #eff8ff; border-radius: 999px; padding: 3px 9px; white-space: nowrap; }
    .wt-why { display: flex; flex-wrap: wrap; gap: 5px; margin: 8px 0; }
    .wt-why span { font-size: 11.5px; border-radius: 6px; padding: 2px 7px; background: #f2f4f7; color: #344054; }
    .wt-why span.is-good { background: #ecfdf3; color: #067647; } .wt-why span.is-warn { background: #fffaeb; color: #b54708; }

    /* alerts */
    .wt-tiles { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .wt-alerts { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); padding: 4px 18px; }
    .wt-alert { display: grid; grid-template-columns: 36px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 12px 0; border-top: 1px solid #f2f4f7; }
    .wt-alert:first-child { border-top: 0; }
    .wt-alert.is-seen { opacity: .6; }
    .wt-ic { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; }
    .wt-ic.is-red { background: #fef3f2; color: #d92d20; } .wt-ic.is-amber { background: #fffaeb; color: #dc6803; }
    .wt-alert b { display: block; font-size: 14px; color: #101828; font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
    .wt-alert small { display: block; font-size: 12.5px; color: #667085; }
    .wt-alert .wt-act { display: flex; gap: 6px; align-items: center; white-space: nowrap; }

    @media (max-width: 991px) { .wt-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 575px) {
        .wt-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .wt-alert { grid-template-columns: 36px minmax(0, 1fr); }
        .wt-alert .wt-act { grid-column: 2; }
        .wt-chips, .wt-items { margin-left: 0; }
        .wt-item { grid-template-columns: minmax(0, 1fr); }
        .wt-item .wt-act { grid-column: 1; grid-row: auto; }
        .wt-row .wt-row-bar { padding-left: 0; }
    }
</style>
@endonce
