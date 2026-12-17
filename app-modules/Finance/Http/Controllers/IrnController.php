<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\Receivables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * E-invoice details on an issued tax invoice, as the IRP (einvoice1.gst.gov.in, or the GSP / accounting tool) gave
 * them: IRN (64 characters), acknowledgement number and date, and the signed QR code text. Entered by hand - the
 * portal does not call the IRP. They print on the invoice and its PDF, the QR drawn from the signed text.
 * Who: the Invoices roles; removing them: Admin / CFO.
 */
class IrnController extends MoneyController
{
    public function edit($id)
    {
        $this->invoice = $this->issued($id);
        $this->bt = Receivables::billTo($this->invoice);

        return $this->panel('finance-money.irn-form', 'E-invoice (IRN)');
    }

    public function save(Request $request, $id)
    {
        $invoice = $this->issued($id);
        $irn = strtolower(preg_replace('/\s+/', '', (string) $request->irn));
        if (!preg_match('/^[0-9a-f]{64}$/', $irn)) {
            $this->fail('The IRN is 64 characters (0-9 and a-f), as the IRP shows it.');
        }
        $ack = preg_replace('/\s+/', '', (string) $request->ack_no);
        if (!preg_match('/^[0-9]{10,20}$/', $ack)) {
            $this->fail('The acknowledgement number is the IRP\'s number (digits only, usually 15).');
        }
        $date = Receivables::date($request->ack_date);
        if (!$date) {
            $this->fail('Give the acknowledgement date.');
        }
        if ($date < $invoice->issue_date) {
            $this->fail('The acknowledgement cannot be before the invoice date (' . \Carbon\Carbon::parse($invoice->issue_date)->format('d M Y') . ').');
        }
        if ($date > now()->toDateString()) {
            $this->fail('The acknowledgement date cannot be in the future.');
        }
        $time = preg_match('/^\d{2}:\d{2}$/', (string) $request->ack_time) ? $request->ack_time : '00:00';
        $qr = trim((string) $request->qr);
        if (mb_strlen($qr) > 4000) {
            $this->fail('The signed QR text is longer than the IRP gives (4000 characters).');
        }
        if (DB::table('invoices')->where('company_id', company()->id)->where('irn', $irn)->where('id', '!=', $invoice->id)->exists()) {
            $this->fail('This IRN is already on another invoice.');
        }

        DB::table('invoices')->where('id', $invoice->id)->update(['irn' => $irn, 'irn_ack_no' => $ack, 'irn_ack_date' => $date . ' ' . $time . ':00',
            'irn_qr' => $qr ?: null, 'last_updated_by' => user()->id, 'updated_at' => now()]);
        \AppModules\Finance\Services\InvoiceTrail::changed((int) $invoice->id, $invoice);

        return Reply::success('E-invoice details saved; they print on the invoice.');
    }

    public function clear($id)
    {
        abort_403(!Receivables::canUndo());
        $invoice = $this->invoiceOr404($id);
        DB::table('invoices')->where('id', $invoice->id)->update(['irn' => null, 'irn_ack_no' => null, 'irn_ack_date' => null, 'irn_qr' => null,
            'last_updated_by' => user()->id, 'updated_at' => now()]);
        \AppModules\Finance\Services\InvoiceTrail::changed((int) $invoice->id, $invoice);

        return Reply::success('E-invoice details removed.');
    }

    /** Only an issued tax invoice gets an IRN. */
    private function issued($id): object
    {
        $invoice = $this->invoiceOr404($id);
        abort_if(!\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'irn'), 404);
        if (!in_array($invoice->status, ['unpaid', 'partial', 'paid'], true)) {
            $this->fail('Only an issued invoice gets an IRN.');
        }
        if (((json_decode((string) $invoice->details, true) ?: [])['title'] ?? 'Tax Invoice') !== 'Tax Invoice') {
            $this->fail('Only a tax invoice gets an IRN (not a proforma or bill of supply).');
        }

        return $invoice;
    }
}
