@once
<style>
    .ld-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; }
    .ld-status { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap;
        color: var(--c); background: color-mix(in srgb, var(--c) 12%, #fff); }
    .ld-score { display: inline-block; min-width: 34px; padding: 2px 8px; border-radius: 12px; font-size: 12.5px; font-weight: 700; background: #fef3f2; color: #b42318; }
    .ld-score.is-ok { background: #ecfdf3; color: #027a48; }
    .ld-rating { font-weight: 600; }
    .ld-rating[data-v="hot"] { color: #d92d20; } .ld-rating[data-v="warm"] { color: #dc6803; } .ld-rating[data-v="cold"] { color: #1570ef; }
    .crm-chip.ld-hot { border-color: #f79009; background: #fffaeb; }
    .ld-banner { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; margin-bottom: 12px; font-size: 13.5px; }
    .ld-banner.is-next { background: #f6f7f9; } .ld-banner.is-late { background: #fef3f2; color: #b42318; } .ld-banner.is-handoff { background: #fffaeb; border: 1px solid #fedf89; }
    .ld-flags span { display: inline-block; margin: 0 6px 6px 0; padding: 3px 10px; border-radius: 12px; font-size: 12px; background: #fef3f2; color: #b42318; }
    .ld-moves { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
    .ld-kv { display: grid; grid-template-columns: 180px 1fr; gap: 6px 14px; font-size: 13.5px; }
    .ld-kv dt { color: #667085; font-weight: 400; }
    .ld-kv dd { margin: 0; }
    @media (max-width: 575.98px) { .ld-kv { grid-template-columns: 1fr; } .ld-kv dd { margin-bottom: 6px; } }
    .ld-fit { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; font-size: 13px; max-width: 420px; }
    .ld-fit .bar { grid-column: 1 / -1; height: 6px; border-radius: 4px; background: #f2f4f7; overflow: hidden; margin-bottom: 4px; }
    .ld-fit .bar span { display: block; height: 100%; background: #12b76a; }
    .ld-q-line { border: 1px solid var(--epic-line, #eaecf0); border-radius: 10px; padding: 14px 14px 2px; margin-bottom: 14px; }
    .ld-q-line > h6 { font-size: 14px; font-weight: 600; margin-bottom: 12px; }
    .ld-gate { color: #b54708; font-size: 11px; font-weight: 600; margin-left: 4px; }
</style>
@endonce
