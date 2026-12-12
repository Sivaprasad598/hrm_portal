<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use AppModules\Finance\Services\Receivables;

/**
 * What the money pages (payments, credit / debit notes, refunds) share: who may use them (the Invoices roles),
 * side panels, the 422 answer.
 */
abstract class MoneyController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_403(!Receivables::canUse());

            return $next($request);
        });
    }

    protected function panel(string $view, string $title)
    {
        $this->pageTitle = $title;
        $this->view = $view;

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view($view, $this->data)->render(), 'title' => $title]);
        }

        return view('recruitment.page', $this->data);
    }

    protected function invoiceOr404($id): object
    {
        $invoice = Receivables::invoice((int) $id);
        abort_if(!$invoice, 404);

        return $invoice;
    }

    protected function fail(string $message): never
    {
        abort(response()->json(['status' => 'fail', 'message' => $message, 'errors' => []], 422));
    }

    /** The FY filter: "26-27" (default this year) or "all". */
    protected function fy(): string
    {
        $fy = (string) request('fy');

        return $fy === 'all' || preg_match('/^\d{2}-\d{2}$/', $fy) ? $fy : \AppModules\Finance\Services\GstInvoice::financialYear(now());
    }
}
