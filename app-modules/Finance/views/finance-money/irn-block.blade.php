{{-- E-invoice details on the invoice sheet / PDF (included by invoices/sheet.blade.php when the invoice has an IRN):
     IRN, acknowledgement and the QR drawn from the IRP's signed text. --}}
@if (!empty($irn))
    @php $qrImg = \AppModules\Finance\Services\RecurringInvoices::qrImage($irn['qr']); @endphp
    <table class="box" style="margin-bottom:8px">
        <tr>
            <td style="{{ $qrImg ? 'border-right:1px solid #d5d9e0;' : '' }}">
                <div class="lbl">E-invoice</div>
                <table class="kv">
                    <tr><td class="k" style="width:22%">IRN</td><td style="word-break:break-all;font-family:'DejaVu Sans Mono',monospace;font-size:9px">{{ $irn['irn'] }}</td></tr>
                    <tr><td class="k">Ack. no.</td><td><b>{{ $irn['ack_no'] }}</b></td></tr>
                    <tr><td class="k">Ack. date</td><td>{{ $irn['ack_date']?->translatedFormat('d M Y, H:i') }}</td></tr>
                </table>
            </td>
            @if ($qrImg)
                <td style="width:118px;text-align:center"><img src="{{ $qrImg }}" alt="e-invoice QR" style="width:104px;height:104px"></td>
            @endif
        </tr>
    </table>
@endif
