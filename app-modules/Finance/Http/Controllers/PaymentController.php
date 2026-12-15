<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Payments: money received against invoices. A receipt records what came in, the TDS the client kept
 * (it counts as settled - the certificate is claimed later), how and when; it gets a receipt number and a PDF.
 * The invoice then shows Partly paid / Paid. A wrong receipt is cancelled (Admin, Manager Admin, CFO), not deleted.
 */
class PaymentController extends MoneyController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Payments';
    }

    public function index(Request $request)
    {
        $fy = $this->fy();
        $base = DB::table('payments as p')->where('p.company_id', company()->id)->whereNotNull('p.receipt_number');
        $query = (clone $base)->leftJoin('invoices as i', 'i.id', '=', 'p.invoice_id')->leftJoin('projects as pr', 'pr.id', '=', 'p.project_id')
            ->when($fy !== 'all', fn ($q) => $q->where('p.financial_year', $fy))
            ->when($request->show === 'cancelled', fn ($q) => $q->where('p.status', 'failed'), fn ($q) => $q->where('p.status', 'complete'))
            ->when(isset(Receivables::MODES[$request->mode]), fn ($q) => $q->where('p.mode', $request->mode))
            ->when($request->client, fn ($q, $c) => $q->where('p.client_id', $c))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('p.receipt_number', 'like', "%$s%")->orWhere('i.invoice_number', 'like', "%$s%")
                ->orWhere('p.reference', 'like', "%$s%")->orWhere('i.details', 'like', '%' . trim(json_encode($s), '"') . '%')))
            ->orderByDesc('p.paid_on')->orderByDesc('p.id')
            ->select('p.*', 'i.invoice_number', 'i.details', 'pr.project_name');

        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->payments = $query->paginate($perPage)->withQueryString();
        $this->payments->getCollection()->transform(function ($p) {
            $p->client = (json_decode((string) $p->details, true) ?: [])['bill_to']['name'] ?? '—';

            return $p;
        });

        $year = (clone $base)->where('p.status', 'complete')->when($fy !== 'all', fn ($q) => $q->where('p.financial_year', $fy));
        $open = DB::table('invoices')->where('company_id', company()->id)->whereIn('status', ['unpaid', 'partial']);
        $today = now()->toDateString();
        $this->summary = [
            'received' => (float) (clone $year)->sum('p.amount'),
            'tds' => (float) (clone $year)->sum('p.tds_amount'),
            'count' => (clone $year)->count(),
            'owed' => (float) (clone $open)->sum('due_amount'),
            'owedCount' => (clone $open)->count(),
            'overdue' => (float) (clone $open)->where('due_date', '<', $today)->sum('due_amount'),
            'overdueCount' => (clone $open)->where('due_date', '<', $today)->count(),
        ];
        $this->fyKey = $fy;
        $this->years = Receivables::years();
        $this->clients = DB::table('payments as p')->join('users as u', 'u.id', '=', 'p.client_id')->leftJoin('client_details as cd', 'cd.user_id', '=', 'u.id')
            ->where('p.company_id', company()->id)->distinct()->orderBy('u.name')->get(['u.id', DB::raw("COALESCE(NULLIF(cd.company_name, ''), u.name) as name")]);

        return view('finance-money.payments', $this->data);
    }

    public function create(Request $request)
    {
        $this->invoices = Receivables::openInvoices();
        $this->invoice = $request->invoice ? $this->invoiceOr404($request->invoice) : null;
        $this->balance = $this->invoice ? Receivables::balance($this->invoice) : null;

        return $this->panel('finance-money.payment-form', 'Record payment');
    }

    public function store(Request $request)
    {
        $invoice = $request->invoice_id ? Receivables::invoice((int) $request->invoice_id) : null;
        if (!$invoice) {
            $this->fail('Choose the invoice the payment is for.');
        }
        if (!in_array($invoice->status, ['unpaid', 'partial'], true)) {
            $this->fail($invoice->status === 'paid' ? 'This invoice is paid already.' : 'Payments are recorded only on an issued invoice.');
        }

        $amount = round((float) $request->amount, 2);
        $tds = round(max(0, (float) $request->tds_amount), 2);
        $date = Receivables::date($request->paid_on);
        $due = Receivables::balance($invoice)['due'];
        $problems = array_filter([
            $amount <= 0 && $tds <= 0 ? 'Give the amount received.' : null,
            $amount < 0 ? 'The amount cannot be below nothing.' : null,
            !$date ? 'Give the date it came in.' : null,
            $date && $date > now()->toDateString() ? 'The date cannot be in the future.' : null,
            $date && $date < $invoice->issue_date ? 'The date is before the invoice date (' . Carbon::parse($invoice->issue_date)->format('d M Y') . ').' : null,
            !isset(Receivables::MODES[$request->mode]) ? 'Say how it was paid.' : null,
            $amount + $tds > $due + 0.009 ? 'That is more than the ' . Receivables::money($due) . ' still owed on this invoice. Record what settles it; an advance is not taken here.' : null,
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $id = DB::transaction(function () use ($invoice, $amount, $tds, $date, $request) {
            [$number, $seq, $fy] = Receivables::nextNumber('receipt', Carbon::parse($date));
            $currency = $invoice->currency_id ?: company()->currency_id;

            return DB::table('payments')->insertGetId([
                'company_id' => company()->id, 'project_id' => $invoice->project_id, 'invoice_id' => $invoice->id, 'client_id' => $invoice->client_id,
                'amount' => $amount, 'tds_amount' => $tds, 'currency_id' => $currency, 'default_currency_id' => $currency, 'exchange_rate' => 1,
                'gateway' => 'Offline', 'status' => 'complete', 'paid_on' => $date . ' ' . now()->format('H:i:s'),
                'mode' => $request->mode, 'reference' => mb_substr(trim((string) $request->reference), 0, 100) ?: null, 'transaction_id' => mb_substr(trim((string) $request->reference), 0, 100) ?: null,
                'remarks' => trim((string) $request->remarks) ?: null, 'receipt_number' => $number, 'receipt_seq' => $seq, 'financial_year' => $fy,
                'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $after = Receivables::settle((int) $invoice->id);
        $number = DB::table('payments')->where('id', $id)->value('receipt_number');

        return Reply::success('Receipt ' . $number . ' recorded. ' . ($after['status'] === 'paid' ? 'The invoice is paid.' : Receivables::money($after['due']) . ' still owed.'));
    }

    public function show($id)
    {
        $this->payment = $this->paymentOr404($id);
        $this->invoice = Receivables::invoice((int) $this->payment->invoice_id);
        $this->billTo = $this->invoice ? Receivables::billTo($this->invoice) : [];
        $this->canUndo = Receivables::canUndo() && $this->payment->status === 'complete';

        return $this->panel('finance-money.payment-show', __('Receipt :v1', ['v1' => $this->payment->receipt_number]));
    }

    public function receipt($id)
    {
        $p = $this->paymentOr404($id);
        $invoice = Receivables::invoice((int) $p->invoice_id);
        abort_if(!$invoice, 404);
        $html = Receivables::voucherHtml('receipt', $p, $invoice, !request()->boolean('html'));

        return request()->boolean('html') ? response($html) : Receivables::pdfResponse($html, $p->receipt_number);
    }

    public function cancel(Request $request, $id)
    {
        abort_403(!Receivables::canUndo());
        $p = $this->paymentOr404($id);
        if ($p->status !== 'complete') {
            $this->fail('This receipt is cancelled already.');
        }
        $reason = trim((string) $request->reason);
        if ($reason === '') {
            $this->fail('Say why the receipt is cancelled.');
        }
        if ($p->invoice_id && DB::table('finance_refunds')->where('invoice_id', $p->invoice_id)->where('status', 'issued')->exists()) {
            $this->fail('A refund was paid on this invoice; cancel the refund first.');
        }

        DB::table('payments')->where('id', $p->id)->update(['status' => 'failed', 'canceled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500),
            'last_updated_by' => user()->id, 'updated_at' => now()]);
        Receivables::settle((int) $p->invoice_id);

        return Reply::success('Receipt ' . $p->receipt_number . ' cancelled. The invoice owes that amount again.');
    }

    private function paymentOr404($id): object
    {
        $p = DB::table('payments')->where('company_id', company()->id)->where('id', $id)->whereNotNull('receipt_number')->first();
        abort_if(!$p, 404);

        return $p;
    }
}
