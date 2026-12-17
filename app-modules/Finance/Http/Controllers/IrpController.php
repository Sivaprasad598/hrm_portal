<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\BillingEntities;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\InvoiceTrail;
use AppModules\Finance\Services\Irp;
use AppModules\Finance\Services\Receivables;
use Illuminate\Http\Request;
use RuntimeException;

/** The GST e-invoice portal link (2026-12-17): its settings per billing company, and IRN / cancel from an invoice's E-invoice panel. */
class IrpController extends MoneyController
{
    public function settingsForm(Request $request)
    {
        abort_403(!Receivables::canUndo());
        $this->entity = BillingEntities::find((int) $request->entity);
        $this->irp = Irp::settings($this->entity->id ?? null);
        $this->companyName = GstInvoice::settings($this->entity->id ?? null)->company;

        return $this->panel('finance-money.irp-settings', 'E-invoice portal');
    }

    public function saveSettings(Request $request)
    {
        abort_403(!Receivables::canUndo());
        $entity = BillingEntities::find((int) $request->entity)->id ?? null;
        if ($errors = Irp::save($entity, $request->all())) {
            return response()->json(['status' => 'fail', 'message' => reset($errors), 'errors' => array_map(fn ($m) => [$m], $errors)], 422);
        }

        return Reply::successWithData('E-invoice portal link saved.', ['redirectUrl' => route('invoices.index')]);
    }

    public function test(Request $request)
    {
        abort_403(!Receivables::canUndo());
        try {
            Irp::test(BillingEntities::find((int) $request->entity)->id ?? null);
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
        }

        return Reply::success('Signed in to the portal: the link works.');
    }

    public function generate($id)
    {
        $invoice = $this->invoiceOr404($id);
        if (!in_array($invoice->status, ['unpaid', 'partial', 'paid'], true) || $invoice->irn) {
            $this->fail($invoice->irn ? 'This invoice already has an IRN.' : 'Only an issued invoice gets an IRN.');
        }
        try {
            $before = InvoiceTrail::row((int) $invoice->id);
            Irp::generate($invoice);
            InvoiceTrail::changed((int) $invoice->id, $before, 'irn_generated', 'From the e-invoice portal');
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
        }

        return Reply::successWithData('IRN received from the portal; it prints on the invoice.', ['redirectUrl' => route('invoices.show', $invoice->id)]);
    }

    public function cancel(Request $request, $id)
    {
        abort_403(!Receivables::canUndo());
        $invoice = $this->invoiceOr404($id);
        try {
            Irp::cancel($invoice, (string) $request->reason, trim((string) $request->remark));
            InvoiceTrail::changed((int) $invoice->id, $invoice, 'irn_cancelled', Irp::REASONS[$request->reason] ?? 'Other');
        } catch (RuntimeException $e) {
            $this->fail($e->getMessage());
        }

        return Reply::successWithData('IRN cancelled on the portal.', ['redirectUrl' => route('invoices.show', $invoice->id)]);
    }
}
