{{-- The look of the joining form (public-form) --}}
<style>
    .hero { background: radial-gradient(900px 320px at 88% -20%, rgba(203, 107, 79, .55), transparent 70%), #231f20; color: #d9d3d1; padding: 36px 0 92px; }
    .hero small { display: block; color: #f0a78f; font-size: 14px; font-weight: 600; margin-bottom: 6px; }
    .hero h1 { color: #fff; font-size: 30px; font-weight: 700; margin-bottom: 8px; overflow-wrap: anywhere; }
    .hero p { margin: 0; max-width: 640px; }
    .facts { display: flex; flex-wrap: wrap; gap: 8px 22px; margin-top: 18px; font-size: 14px; }
    .facts span { display: flex; align-items: center; gap: 8px; }
    .facts .ic { width: 17px; height: 17px; color: #f0a78f; }
    .note { background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; border-radius: 12px; padding: 14px 16px; margin-top: 20px; max-width: 760px; }
    .cols { display: grid; grid-template-columns: 290px minmax(0, 1fr); gap: 24px; align-items: start; margin-top: -60px; }

    /* steps */
    .side { position: sticky; top: 20px; padding: 20px 14px 14px; min-width: 0; }
    .prog { padding: 0 8px 16px; }
    .prog div { display: flex; justify-content: space-between; font-size: 13.5px; font-weight: 600; color: var(--ink); margin-bottom: 8px; }
    .bar { display: block; height: 8px; border-radius: 99px; background: #f0ecea; overflow: hidden; }
    .bar i { display: block; height: 100%; width: 0; border-radius: 99px; background: var(--accent); transition: width .3s; }
    .steps { margin: 0; padding: 0; list-style: none; display: grid; gap: 4px; }
    .steps button { width: 100%; display: flex; align-items: center; gap: 12px; padding: 10px; border: 0; border-radius: 12px; background: none; font: inherit; text-align: left; color: var(--text); cursor: pointer; }
    .steps button:hover { background: #faf8f7; }
    .steps button:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
    .dot { flex: none; display: inline-flex; width: 38px; height: 38px; border-radius: 11px; align-items: center; justify-content: center; background: #f3f0ee; color: #6b6462; }
    .steps strong { display: block; font-size: 14.5px; font-weight: 600; line-height: 1.3; }
    .steps em { display: block; font-style: normal; font-size: 12.5px; color: var(--mute); }
    .steps button.full .dot { background: #ecfdf3; color: var(--good); }
    .steps button.full em { color: var(--good); }
    .steps button[aria-current=step] { background: var(--soft); }
    .steps button[aria-current=step] strong { color: var(--accent-dark); }
    .steps button[aria-current=step] .dot { background: var(--accent); color: #fff; }
    .steps button.bad .dot { background: #fee4e2; color: var(--bad); }
    .steps button.bad strong, .steps button.bad em { color: var(--bad); }

    /* one step */
    .main, .side { scroll-margin-top: 12px; }
    .step-head { display: flex; align-items: center; gap: 14px; padding: 24px 28px; border-bottom: 1px solid var(--line); }
    .badge { flex: none; display: inline-flex; width: 46px; height: 46px; border-radius: 13px; align-items: center; justify-content: center; background: var(--soft); color: var(--accent); }
    .badge .ic { width: 24px; height: 24px; }
    .step-head h2 { font-size: 20px; font-weight: 700; outline: none; }
    .step-head p { margin: 2px 0 0; color: var(--mute); font-size: 14px; }
    .body { padding: 24px 28px 8px; }
    h3 { font-size: 15.5px; font-weight: 700; }
    .sub { grid-column: 1 / -1; padding-top: 18px; border-top: 1px solid #f0edeb; }
    .sub.first { padding-top: 0; border-top: 0; }
    .sub p { margin: 2px 0 0; color: var(--mute); font-size: 14px; }
    .sub.gap { margin: 24px 0 14px; } .sub.gap.first { margin-top: 0; }
    .g { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 18px 16px; align-items: start; }
    .s2 { grid-column: span 2; } .s3 { grid-column: span 3; } .s4 { grid-column: span 4; } .s6 { grid-column: span 6; } .s12, [data-box=marriage_anniversary_date]:not([hidden]) ~ [data-box=qualification] { grid-column: 1 / -1; }

    /* fields */
    label { display: block; font-size: 13.5px; font-weight: 600; color: var(--ink); margin: 0 0 6px; }
    .req { color: var(--bad); }
    input:not([type=checkbox]):not([type=file]), textarea, select { width: 100%; min-height: 46px; padding: 11px 13px; border: 1px solid #d6d1ce; border-radius: 10px; font: inherit; font-size: 15px; font-weight: 400; color: var(--ink); background: #fff; transition: border-color .15s, box-shadow .15s; }
    select { appearance: none; padding-right: 32px; text-overflow: ellipsis; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' fill='none' stroke='%23667085' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M1 1.5l5 5 5-5'/%3E%3C/svg%3E") no-repeat right 12px center; }
    textarea { min-height: 96px; resize: vertical; }
    input:hover, textarea:hover, select:hover { border-color: #b8b0ac; }
    input:not([type=checkbox]):focus, textarea:focus, select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(185, 87, 58, .22); }
    [aria-invalid=true] { border-color: #f04438 !important; }
    .row label > input, .row label > select { margin-top: 6px; }
    .phone { display: grid; grid-template-columns: 92px 1fr; gap: 8px; }
    .hint { font-weight: 400; color: var(--mute); font-size: 13px; margin-top: 5px; }
    .ok { color: var(--good); font-size: 13px; font-weight: 600; margin-top: 5px; }
    .error { color: var(--bad); font-size: 13px; font-weight: 500; margin-top: 5px; } .error:empty { display: none; }
    .errors { margin: 20px 28px; background: #fef3f2; border: 1px solid #fecdca; color: var(--bad); border-radius: 12px; padding: 12px 16px; font-weight: 600; font-size: 14px; }
    .check { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; margin: 10px 0 0; }
    .check input { width: 18px; height: 18px; margin: 2px 0 0; flex: none; accent-color: var(--accent); }
    .check input:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }

    /* rows that repeat */
    [data-rows] { counter-reset: n; }
    .row { border: 1px solid var(--line); background: #fcfbfa; border-radius: 14px; padding: 16px 18px 18px; margin-bottom: 12px; }
    .row-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .row-head b { counter-increment: n; font-size: 14px; color: var(--ink); } .row-head b::after { content: ' ' counter(n); }
    .link { border: 0; background: none; padding: 4px 0; font: inherit; font-size: 13.5px; color: var(--accent); font-weight: 700; cursor: pointer; }
    .link:hover { text-decoration: underline; }
    .link:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; border-radius: 4px; }
    .add { width: 100%; padding: 12px; border: 1px dashed #d3a596; border-radius: 12px; text-align: center; } .add:hover { background: var(--soft); text-decoration: none; }

    /* documents */
    .docs { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .doc { display: flex; flex-direction: column; border: 1px solid var(--line); border-radius: 14px; padding: 16px; transition: border-color .15s, background .15s; }
    .doc:has(li) { border-color: #a6e3c3; } .doc:has(li) .dot { background: #ecfdf3; color: var(--good); }
    .doc.over { border-color: var(--accent); background: var(--soft); } .doc.bad { border-color: #f04438; }
    .doc-top { display: flex; gap: 12px; align-items: flex-start; } .doc-top b { color: var(--ink); font-size: 14.5px; } .doc-top .hint { margin-top: 1px; }
    .doc ul { list-style: none; margin: 12px 0 0; padding: 0; font-size: 13.5px; } .doc ul:not(:has(li)) { display: none; }
    .doc li { display: flex; align-items: center; gap: 10px; padding: 7px 10px; background: #fff; border: 1px solid var(--line); border-radius: 9px; margin-bottom: 6px; }
    .doc li a { flex: 1; overflow-wrap: anywhere; font-weight: 600; color: var(--ink); } .doc li img { width: 44px; height: 54px; object-fit: cover; border-radius: 6px; }
    .pick { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center; gap: 8px; margin: 14px 0 0; padding: 10px 14px; border: 1px dashed #c9c1bd; border-radius: 10px; font-size: 13.5px; cursor: pointer; background: #fff; color: var(--accent-dark); }
    .doc ul:has(li) + .pick { margin-top: auto; }
    .pick .ic { width: 17px; height: 17px; }
    .pick:hover { border-color: var(--accent); background: var(--soft); } .pick:focus-within { outline: 2px solid var(--accent); outline-offset: 2px; }
    .pick input { position: absolute; width: 1px; height: 1px; opacity: 0; padding: 0; }

    /* buttons */
    .foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 18px 28px; margin-top: 20px; border-top: 1px solid var(--line); background: #fcfbfa; border-radius: 0 0 16px 16px; }
    .foot [data-saved] { margin-left: auto; font-size: 13.5px; }
    .btn { min-height: 46px; padding: 11px 24px; border: 1px solid var(--accent); border-radius: 11px; background: var(--accent); color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
    .btn:hover { background: var(--accent-dark); } .btn:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; } .btn:disabled { opacity: .65; cursor: default; }
    .btn.plain { background: #fff; color: var(--text); border-color: #d6d1ce; } .btn.plain:hover { background: #f6f4f3; }

    /* check and send */
    .state { border-radius: 12px; padding: 13px 16px; margin-bottom: 16px; font-weight: 600; font-size: 14px; background: #ecfdf3; color: var(--good); border: 1px solid #a6e3c3; }
    .state.miss { background: #fffaeb; border-color: #fedf89; color: #93370d; }
    .sum-card { border: 1px solid var(--line); border-radius: 14px; margin-bottom: 14px; overflow: hidden; }
    .sum-head { display: flex; align-items: center; gap: 10px; padding: 12px 18px; background: #fcfbfa; border-bottom: 1px solid var(--line); } .sum-head .link { margin-left: auto; flex: none; }
    .tag { flex: none; font-size: 12px; font-weight: 700; border-radius: 99px; padding: 2px 10px; background: #ecfdf3; color: var(--good); } .tag.miss { background: #fef0c7; color: #93370d; } .tag.opt { background: #f2f0ef; color: #5d5755; }
    .sum { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px 18px; margin: 0; padding: 16px 18px 18px; }
    .sum dt { font-size: 12.5px; color: var(--mute); } .sum dd { margin: 1px 0 0; color: var(--ink); font-weight: 600; overflow-wrap: anywhere; } .sum dd.miss { color: #b54708; font-weight: 500; }
    .sum p { grid-column: 1 / -1; margin: 0; color: var(--mute); font-size: 14px; }
    .sign { border: 1px solid #e8cfc6; background: var(--soft); border-radius: 14px; padding: 18px; margin-top: 20px; }
    #candidate_signature { font-family: 'Segoe Script', 'Snell Roundhand', 'Brush Script MT', cursive; font-size: 21px; min-height: 56px; }

    @media (max-width: 960px) {
        .cols { grid-template-columns: minmax(0, 1fr); gap: 14px; }
        .side { position: static; padding: 16px 14px 12px; } .prog { padding: 0 2px 12px; }
        .steps { display: flex; overflow-x: auto; scrollbar-width: none; } .steps::-webkit-scrollbar { display: none; }
        .steps li { flex: none; } .steps button { padding: 8px 12px 8px 8px; } .steps strong { white-space: nowrap; }
    }
    @media (max-width: 720px) { .s2, .s3, .s4 { grid-column: span 6; } .sum { grid-template-columns: 1fr 1fr; } .docs { grid-template-columns: 1fr; } }
    @media (max-width: 600px) {
        .hero { padding: 24px 0 84px; } .hero h1 { font-size: 24px; }
        .s2, .s3, .s4, .s6 { grid-column: 1 / -1; } .sum { grid-template-columns: 1fr; }
        .step-head { padding: 18px; } .body { padding: 18px 18px 4px; } .errors { margin: 16px 18px; }
        .foot { padding: 14px 18px; flex-wrap: wrap; } .foot > span:empty { display: none; } .foot [data-saved] { order: -1; width: 100%; } .foot .btn { flex: 1; padding: 11px 12px; }
        input:not([type=checkbox]):not([type=file]), textarea, select { font-size: 16px; }
    }
    @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
</style>
