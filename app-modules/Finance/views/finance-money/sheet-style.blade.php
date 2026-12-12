{{-- The invoice sheet's look (invoices/sheet.blade.php), for notes, receipts and refund vouchers. DomPDF: tables only. --}}
<style>
    @page { margin: 12mm 12mm 30mm 12mm; }
    * { box-sizing: border-box; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; color: #1d2433; margin: 0; line-height: 1.35; }
    body.on-screen { background: #fff; padding: 22px 26px 120px; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .head td { padding: 0; }
    .logo img { height: 46px; }
    .title { text-align: right; }
    .title b { display: block; font-size: 19px; letter-spacing: 1px; color: #c0603c; text-transform: uppercase; }
    .title span { font-size: 9.5px; color: #6b7280; }
    .rule { height: 3px; background: #c0603c; margin: 8px 0 10px; }
    .box { border: 1px solid #d5d9e0; }
    .box td { padding: 7px 9px; }
    .lbl { font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px; color: #6b7280; margin-bottom: 2px; }
    .strong { font-weight: bold; font-size: 11.5px; }
    .kv td { padding: 1.5px 0; border: 0; }
    .kv td.k { color: #6b7280; width: 42%; }
    .intro { margin: 10px 0 2px; }
    .items { margin-top: 10px; }
    .items th { background: #f3f4f6; border: 1px solid #d5d9e0; padding: 5px 5px; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; text-align: left; }
    .items td { border: 1px solid #e3e6eb; padding: 5px 5px; font-size: 10px; }
    .items .n { text-align: right; white-space: nowrap; }
    .items .c { text-align: center; }
    .items .desc { color: #6b7280; font-size: 9.5px; margin-top: 2px; white-space: pre-line; }
    .totals td { padding: 3px 6px; border: 0; }
    .totals td.n { text-align: right; width: 120px; white-space: nowrap; }
    .totals tr.grand td { border-top: 1.5px solid #1d2433; font-weight: bold; font-size: 12.5px; padding-top: 6px; }
    .words { margin-top: 6px; padding: 6px 9px; background: #f9fafb; border: 1px solid #e3e6eb; }
    .sum { margin-top: 10px; }
    .sum th { background: #f9fafb; border: 1px solid #e3e6eb; padding: 4px 6px; font-size: 8.5px; text-transform: uppercase; text-align: right; }
    .sum th:first-child, .sum td:first-child { text-align: left; }
    .sum td { border: 1px solid #e3e6eb; padding: 4px 6px; text-align: right; font-size: 9.5px; }
    .foot2 td { padding: 0; }
    .pre { white-space: pre-line; }
    .sign { text-align: right; }
    .sign img { height: 70px; margin: 4px 0; }
    .sign .space { height: 54px; }
    .mark { position: fixed; top: 38%; left: 0; right: 0; text-align: center; font-size: 80px; font-weight: bold; letter-spacing: 8px;
        color: rgba(192, 96, 60, .09); transform: rotate(-24deg); }
    .on-screen .mark { position: absolute; }
    .foot { position: fixed; left: 0; right: 0; bottom: -24mm; text-align: center; }
    .on-screen .foot { position: static; margin-top: 26px; }
    .foot .co { color: #c0603c; font-weight: bold; font-size: 12px; }
    .foot .addr { font-size: 8.5px; margin: 2px 0 3px; }
    .foot table td { font-size: 8.5px; width: 33%; }
    .foot .bar { height: 4px; background: #c0603c; margin-top: 3px; }
    .muted { color: #6b7280; }
</style>
