@once
<style>
    .eg-age { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .eg-age:before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
    .eg-age[data-v="fresh"] { color: #12b76a; } .eg-age[data-v="ageing"] { color: #dc6803; } .eg-age[data-v="cold"] { color: #d92d20; }
    tr.eg-cold td:first-child { box-shadow: inset 3px 0 0 #f04438; } tr.eg-ageing td:first-child { box-shadow: inset 3px 0 0 #f79009; }
    .eg-day { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .eg-stat { background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 12px 14px; }
    .eg-stat b { display: block; font-size: 22px; font-weight: 600; line-height: 1.2; }
    .eg-stat span { font-size: 12.5px; color: #667085; }
    .eg-stat.is-red b { color: #d92d20; } .eg-stat.is-green b { color: #039855; } .eg-stat.is-amber b { color: #dc6803; }
    .eg-sec { margin-bottom: 16px; }
    .eg-sec > h6 { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 600; margin: 0 0 8px; }
    .eg-sec > h6 .crm-count { background: #f2f4f7; border-radius: 10px; padding: 0 8px; font-size: 12px; font-weight: 600; }
    .eg-item { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 12px 14px; background: #fff; border: 1px solid var(--epic-line, #eaecf0);
        border-radius: 10px; margin-bottom: 8px; }
    .eg-item .eg-main { flex: 1 1 260px; min-width: 0; }
    .eg-item .eg-main a.eg-title { font-weight: 600; color: var(--epic-text, #1d2939); }
    .eg-item .eg-acts { display: flex; flex-wrap: wrap; gap: 6px; }
    .eg-item .eg-acts .btn { height: 32px; padding: 0 10px; font-size: 13px; display: inline-flex; align-items: center; }
    .eg-item.is-late { border-left: 3px solid #f04438; } .eg-item.is-wait { border-left: 3px solid #f79009; }
    .eg-empty { padding: 14px; border: 1px dashed #d0d5dd; border-radius: 10px; color: #98a2b3; font-size: 13px; text-align: center; background: rgba(255, 255, 255, .5); }
    .eg-bars { display: grid; gap: 8px; }
    .eg-bar { display: grid; grid-template-columns: minmax(120px, 200px) 1fr auto; align-items: center; gap: 10px; font-size: 13px; }
    .eg-bar .t { height: 10px; border-radius: 6px; background: #f2f4f7; overflow: hidden; }
    .eg-bar .t span { display: block; height: 100%; border-radius: 6px; background: var(--c, var(--epic-blue, #cb6b4f)); }
    /* one scale for all bars of a card */
    .eg-bars:has(> .eg-bar) { grid-template-columns: minmax(110px, max-content) minmax(40px, 1fr) auto; } .eg-bars > * { grid-column: 1 / -1; }
    .eg-bars > .eg-bar { grid-template-columns: subgrid; } .eg-bars > .eg-bar > b, td .eg-bar > b { text-align: right; white-space: nowrap; } td .eg-bar > b { min-width: 62px; }
    .eg-cols { display: flex; align-items: flex-end; gap: 10px; height: 140px; padding-top: 10px; }
    .eg-cols > div { flex: 1; display: flex; flex-direction: column; align-items: center; gap: 4px; height: 100%; justify-content: flex-end; font-size: 12px; color: #667085; }
    .eg-cols .c { width: 100%; max-width: 46px; display: flex; flex-direction: column; justify-content: flex-end; height: 100%; }
    .eg-cols .c i { display: block; width: 100%; border-radius: 4px 4px 0 0; background: #d0d5dd; }
    .eg-cols .c i.q { background: var(--epic-blue, #cb6b4f); border-radius: 0; }
    .eg-health { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 700; }
    .eg-health[data-v="Healthy"] { background: #ecfdf3; color: #027a48; } .eg-health[data-v="Watch"] { background: #fffaeb; color: #b54708; } .eg-health[data-v="At risk"] { background: #fef3f2; color: #b42318; } .eg-health[data-v="Cold"] { background: #eff8ff; color: #175cd3; }
    .eg-check { list-style: none; margin: 0; padding: 0; font-size: 13px; }
    .eg-check li { display: flex; gap: 8px; padding: 5px 0; border-bottom: 1px dashed #f2f4f7; }
    .eg-check li i { margin-top: 3px; width: 14px; }
    .eg-check li.ok i { color: #12b76a; } .eg-check li.no i { color: #d92d20; }
    .eg-check .tip { display: block; color: #667085; font-size: 12px; }
    .eg-contact { border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 14px; margin-bottom: 12px; }
    .eg-contact .btns { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .eg-contact .btns .btn { height: 34px; display: inline-flex; align-items: center; font-size: 13px; }
    .eg-wa { color: #fff !important; background: #25d366 !important; border-color: #25d366 !important; }
    .eg-grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
    .eg-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 16px; }
    @media (max-width: 575.98px) { .eg-bar { grid-template-columns: 110px 1fr auto; } .eg-bars:has(> .eg-bar) { grid-template-columns: minmax(90px, 130px) minmax(30px, 1fr) auto; } }
</style>
@endonce
