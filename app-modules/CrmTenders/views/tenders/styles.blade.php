@once
<style>
    .tn-status { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; color: var(--c); background: color-mix(in srgb, var(--c) 12%, #fff); }
    .tn-band { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 700; white-space: nowrap; color: var(--c); }
    .tn-band:before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    tr.tn-overdue td:first-child { box-shadow: inset 3px 0 0 #d92d20; } tr.tn-le3 td:first-child { box-shadow: inset 3px 0 0 #f04438; } tr.tn-d4_5 td:first-child { box-shadow: inset 3px 0 0 #f79009; }
    .tn-approval { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11.5px; font-weight: 600; }
    .tn-approval[data-v="pending"] { background: #fffaeb; color: #b54708; } .tn-approval[data-v="approved"] { background: #ecfdf3; color: #027a48; }
    .tn-approval[data-v="rejected"] { background: #fef3f2; color: #b42318; }
    .tn-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .tn-kpi { background: #fff; border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 10px 12px; }
    .tn-kpi b { display: block; font-size: 20px; font-weight: 600; line-height: 1.2; } .tn-kpi span { font-size: 12px; color: #667085; }
    .tn-kv { display: grid; grid-template-columns: 180px 1fr; gap: 6px 14px; font-size: 13.5px; } .tn-kv dt { color: #667085; font-weight: 400; } .tn-kv dd { margin: 0; }
    @media (max-width: 575.98px) { .tn-kv { grid-template-columns: 1fr; } .tn-kv dd { margin-bottom: 6px; } }
    .tn-check { columns: 2; font-size: 13px; } .tn-check label { display: flex; gap: 6px; align-items: flex-start; break-inside: avoid; margin-bottom: 4px; }
    @media (max-width: 575.98px) { .tn-check { columns: 1; } }
    .tn-banner { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; margin-bottom: 12px; font-size: 13.5px; }
    .tn-banner.is-pending { background: #fffaeb; border: 1px solid #fedf89; } .tn-banner.is-approved { background: #ecfdf3; } .tn-banner.is-rejected { background: #fef3f2; color: #b42318; }
    .tn-banner.is-late { background: #fef3f2; color: #b42318; } .tn-banner.is-soon { background: #fffaeb; color: #93370d; }
</style>
@endonce
