<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Sheet;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\InvoiceKinds;
use AppModules\Finance\Services\ProjectShares;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Payments: money received against invoices. A receipt records what came in, the TDS the client kept
 * (it counts as settled - the certificate is claimed later), how and when; it gets a receipt number and a PDF.
 * The reference (UTR / transaction id) is needed and used once. A foreign payment also takes the rupees that reached the bank (the
 * rate follows) and bank charges. More than is owed needs a tick. An invoice of several projects is split by their lines, or by hand.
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
            ->select('p.*', 'i.invoice_number', 'i.details', 'i.currency_code', 'pr.project_name');

        if (Sheet::asked($request)) {
            return Sheet::download('receipts', ['Receipt no.', 'Received on', 'Client', 'Invoice no.', 'Project', 'Mode', 'Reference', 'Currency', 'Amount', 'TDS', 'Bank charges', 'Exchange rate', 'Received (INR)', 'Status'],
                $query->get()->map(fn ($p) => [$p->receipt_number, substr((string) $p->paid_on, 0, 10), (json_decode((string) $p->details, true) ?: [])['bill_to']['name'] ?? null, $p->invoice_number, $p->project_name,
                    Receivables::MODES[$p->mode] ?? $p->mode, $p->reference, $p->currency_code ?: 'INR', (float) $p->amount, (float) $p->tds_amount, (float) $p->bank_charges, (float) $p->exchange_rate ?: 1.0,
                    (float) $p->inr_received ?: round((float) $p->amount * ((float) $p->exchange_rate ?: 1), 2), $p->status === 'complete' ? 'Received' : 'Cancelled'])->all(), $request->format);
        }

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
            'received' => (float) (clone $year)->sum(DB::raw('p.amount * ' . InvoiceKinds::rate('p'))),
            'tds' => (float) (clone $year)->sum(DB::raw('p.tds_amount * ' . InvoiceKinds::rate('p'))),
            'count' => (clone $year)->count(),
            'owed' => (float) (clone $open)->sum(DB::raw('due_amount * ' . InvoiceKinds::RATE)),
            'owedCount' => (clone $open)->count(),
            'overdue' => (float) (clone $open)->where('due_date', '<', $today)->sum(DB::raw('due_amount * ' . InvoiceKinds::RATE)),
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
        $this->split = $this->invoice ? $this->projectParts($this->invoice) : [];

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
        $charges = round(max(0, (float) $request->bank_charges), 2);
        $foreign = InvoiceKinds::code($invoice) !== 'INR';
        $inr = $foreign ? round((float) $request->inr_received, 2) : null;
        $reference = mb_substr(trim((string) $request->reference), 0, 100);
        $date = Receivables::date($request->paid_on);
        $due = Receivables::balance($invoice)['due'];
        $problems = array_filter([
            $amount <= 0 && $tds <= 0 ? 'Give the amount received.' : null,
            $amount < 0 ? 'The amount cannot be below nothing.' : null,
            !$date ? 'Give the date it came in.' : null,
            $date && $date > now()->toDateString() ? 'The date cannot be in the future.' : null,
            $date && $date < $invoice->issue_date ? 'The date is before the invoice date (' . Carbon::parse($invoice->issue_date)->format('d M Y') . ').' : null,
            !isset(Receivables::MODES[$request->mode]) ? 'Say how it was paid.' : null,
            $foreign && $amount > 0 && $inr <= 0 ? 'Give the rupees that reached the bank; the exchange rate follows from it.' : null,
            $reference === '' ? 'Give the UTR / transaction ID (for cash, the voucher number).' : null,
            $reference !== '' && ($used = DB::table('payments')->where('company_id', company()->id)->where('status', 'complete')->where('reference', $reference)->value('receipt_number'))
                ? 'That UTR / transaction ID is already on receipt ' . $used . '.' : null,
            $amount + $tds + $charges > $due + 0.009 && !$request->boolean('over_paid') ? 'That is more than the ' . Receivables::money($due, $invoice)
                . ' still owed on this invoice. Put the amount right, or tick that the client paid more than is owed.' : null,
        ]);
        $allocation = $problems ? null : $this->allocation($request, $invoice, round($amount + $tds + $charges, 2));
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $id = DB::transaction(function () use ($invoice, $amount, $tds, $date, $request, $charges, $foreign, $inr, $reference, $allocation, $due) {
            [$number, $seq, $fy] = Receivables::nextNumber('receipt', Carbon::parse($date));
            $currency = $invoice->currency_id ?: company()->currency_id;

            return DB::table('payments')->insertGetId([
                'company_id' => company()->id, 'project_id' => $invoice->project_id, 'invoice_id' => $invoice->id, 'client_id' => $invoice->client_id,
                'amount' => $amount, 'tds_amount' => $tds, 'currency_id' => $currency, 'default_currency_id' => company()->currency_id,
                // rupees for one unit of the invoice's currency, as the bank gave them
                'exchange_rate' => $foreign ? ($amount > 0 ? round($inr / $amount, 6) : ((float) $invoice->exchange_rate ?: 1)) : 1,
                'inr_received' => $inr, 'bank_charges' => $charges, 'allocation' => $allocation, 'over_paid' => $amount + $tds + $charges > $due + 0.009,
                'gateway' => 'Offline', 'status' => 'complete', 'paid_on' => $date . ' ' . now()->format('H:i:s'),
                'mode' => $request->mode, 'reference' => $reference, 'transaction_id' => $reference,
                'remarks' => trim((string) $request->remarks) ?: null, 'receipt_number' => $number, 'receipt_seq' => $seq, 'financial_year' => $fy,
                'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $after = Receivables::settle((int) $invoice->id);
        $number = DB::table('payments')->where('id', $id)->value('receipt_number');

        return Reply::success('Receipt ' . $number . ' recorded. ' . ($after['status'] === 'paid' ? 'The invoice is paid.' : ($after['due'] > 0 ? Receivables::money($after['due'], $invoice) . ' still owed.' : 'The invoice is settled.')));
    }

    /** The projects the invoice bills and their part of it; empty when there is one (nothing to split). */
    private function projectParts(object $invoice): array
    {
        $parts = array_filter(ProjectShares::parts([(int) $invoice->id])[$invoice->id] ?? [], fn ($v, $k) => $k > 0, ARRAY_FILTER_USE_BOTH);
        if (count($parts) < 2) {
            return [];
        }
        $names = DB::table('projects')->whereIn('id', array_keys($parts))->pluck('project_name', 'id');

        return collect($parts)->map(fn ($part, $id) => ['id' => $id, 'name' => $names[$id] ?? '—', 'part' => round($part, 6)])->values()->all();
    }

    /** The split typed by hand, as JSON; null = by the lines. It must add up to what the receipt settles. */
    private function allocation(Request $request, object $invoice, float $settles): ?string
    {
        $projects = array_column($this->projectParts($invoice), 'id');
        if (!$request->boolean('split_by_hand') || !$projects) {
            return null;
        }
        $split = [];
        foreach ($projects as $id) {
            $split[$id] = round(max(0, (float) (((array) $request->allocation)[$id] ?? 0)), 2);
        }
        if (abs(array_sum($split) - $settles) > 0.01) {
            $this->fail('The split over the projects adds up to ' . Receivables::money(array_sum($split), $invoice) . ', but this payment settles ' . Receivables::money($settles, $invoice) . '.');
        }

        return json_encode($split);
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
