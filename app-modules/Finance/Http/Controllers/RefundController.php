<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Refunds: refund vouchers - money paid back to a client when an invoice has more settled than billed
 * (usually after a credit note on a paid invoice). At most what the client is owed on that invoice. Numbered per
 * financial year (RV/26-27/001), with a PDF; cancelled (Admin, Manager Admin, CFO), not deleted.
 */
class RefundController extends MoneyController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Refunds';
    }

    public function index(Request $request)
    {
        $fy = $this->fy();
        $base = DB::table('finance_refunds as r')->where('r.company_id', company()->id);
        $query = (clone $base)->leftJoin('invoices as i', 'i.id', '=', 'r.invoice_id')
            ->when($fy !== 'all', fn ($q) => $q->where('r.financial_year', $fy))
            ->when($request->show === 'cancelled', fn ($q) => $q->where('r.status', 'canceled'), fn ($q) => $q->where('r.status', 'issued'))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('r.number', 'like', "%$s%")->orWhere('i.invoice_number', 'like', "%$s%")
                ->orWhere('r.reference', 'like', "%$s%")->orWhere('i.details', 'like', '%' . trim(json_encode($s), '"') . '%')))
            ->orderByDesc('r.refund_date')->orderByDesc('r.id')
            ->select('r.*', 'i.invoice_number', 'i.details');   // r.currency_code is the invoice's

        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->refunds = $query->paginate($perPage)->withQueryString();
        $this->refunds->getCollection()->transform(function ($r) {
            $r->client = (json_decode((string) $r->details, true) ?: [])['bill_to']['name'] ?? '—';

            return $r;
        });

        $year = (clone $base)->where('r.status', 'issued')->when($fy !== 'all', fn ($q) => $q->where('r.financial_year', $fy));
        $this->owed = $this->creditBalances();
        $this->summary = ['refunded' => (float) (clone $year)->sum(DB::raw('r.amount * COALESCE(NULLIF(r.exchange_rate, 0), 1)')), 'count' => (clone $year)->count(), 'owed' => (float) $this->owed->sum(fn ($i) => $i->credit * ((float) $i->exchange_rate ?: 1))];
        $this->fyKey = $fy;
        $this->years = Receivables::years();

        return view('finance-money.refunds', $this->data);
    }

    public function create(Request $request)
    {
        $this->owed = $this->creditBalances();
        $this->invoice = $request->invoice ? $this->invoiceOr404($request->invoice) : null;
        $this->credit = $this->invoice ? max(0, -Receivables::balance($this->invoice)['due']) : 0;

        return $this->panel('finance-money.refund-form', 'Refund voucher');
    }

    public function store(Request $request)
    {
        $invoice = $request->invoice_id ? Receivables::invoice((int) $request->invoice_id) : null;
        if (!$invoice || !in_array($invoice->status, ['unpaid', 'partial', 'paid'], true)) {
            $this->fail('Choose the invoice the refund is on.');
        }
        $credit = round(max(0, -Receivables::balance($invoice)['due']), 2);
        $amount = round((float) $request->amount, 2);
        $date = Receivables::date($request->refund_date);
        $problems = array_filter([
            $credit <= 0 ? 'Nothing is owed back to the client on this invoice. A credit note comes first (or a payment above what was owed).' : null,
            $amount <= 0 ? 'Give the amount paid back.' : null,
            $credit > 0 && $amount > $credit + 0.009 ? 'At most ' . Receivables::money($credit, $invoice) . ' is owed back on this invoice.' : null,
            !$date ? 'Give the date it was paid.' : null,
            $date && $date > now()->toDateString() ? 'The date cannot be in the future.' : null,
            !isset(Receivables::MODES[$request->mode]) ? 'Say how it was paid back.' : null,
        ]);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }

        $id = DB::transaction(function () use ($invoice, $amount, $date, $request) {
            [$number, $seq, $fy] = Receivables::nextNumber('refund', Carbon::parse($date));

            return DB::table('finance_refunds')->insertGetId([
                'company_id' => company()->id, 'number' => $number, 'seq' => $seq, 'financial_year' => $fy, 'invoice_id' => $invoice->id,
                'client_id' => $invoice->client_id, 'project_id' => $invoice->project_id, 'refund_date' => $date, 'amount' => $amount, 'mode' => $request->mode,
                'currency_code' => \AppModules\Finance\Services\InvoiceKinds::code($invoice), 'exchange_rate' => (float) $invoice->exchange_rate ?: 1,
                'reference' => mb_substr(trim((string) $request->reference), 0, 100) ?: null, 'reason' => mb_substr(trim((string) $request->reason), 0, 500) ?: null,
                'status' => 'issued', 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        Receivables::settle((int) $invoice->id);

        return Reply::success('Refund voucher ' . DB::table('finance_refunds')->where('id', $id)->value('number') . ' made.');
    }

    public function show($id)
    {
        $this->refund = $this->refundOr404($id);
        $this->invoice = Receivables::invoice((int) $this->refund->invoice_id);
        $this->billTo = $this->invoice ? Receivables::billTo($this->invoice) : [];
        $this->canUndo = Receivables::canUndo() && $this->refund->status === 'issued';

        return $this->panel('finance-money.refund-show', __('Refund :v1', ['v1' => $this->refund->number]));
    }

    public function download($id)
    {
        $r = $this->refundOr404($id);
        $invoice = Receivables::invoice((int) $r->invoice_id);
        abort_if(!$invoice, 404);
        $html = Receivables::voucherHtml('refund', $r, $invoice, !request()->boolean('html'));

        return request()->boolean('html') ? response($html) : Receivables::pdfResponse($html, $r->number);
    }

    public function cancel(Request $request, $id)
    {
        abort_403(!Receivables::canUndo());
        $r = $this->refundOr404($id);
        if ($r->status !== 'issued') {
            $this->fail('This refund is cancelled already.');
        }
        $reason = trim((string) $request->reason);
        if ($reason === '') {
            $this->fail('Say why the refund is cancelled.');
        }

        DB::table('finance_refunds')->where('id', $r->id)->update(['status' => 'canceled', 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
        Receivables::settle((int) $r->invoice_id);

        return Reply::success('Refund ' . $r->number . ' cancelled.');
    }

    /** Invoices where more is settled than billed: the client is owed money back. */
    private function creditBalances()
    {
        // a credit note, a debit note cancelled after it was paid, or a payment above what was owed
        $ids = DB::table('finance_notes')->where('company_id', company()->id)->distinct()->pluck('invoice_id')
            ->merge(DB::table('payments')->where('company_id', company()->id)->where('status', 'complete')->where('over_paid', 1)->distinct()->pluck('invoice_id'));

        return DB::table('invoices')->whereIn('id', $ids)->whereIn('status', ['paid', 'partial'])->get()
            ->map(function ($i) {
                $i->credit = round(max(0, -Receivables::balance($i)['due']), 2);
                $i->client = Receivables::billTo($i)['name'] ?? '—';

                return $i;
            })->filter(fn ($i) => $i->credit > 0)->values();
    }

    private function refundOr404($id): object
    {
        $r = DB::table('finance_refunds')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$r, 404);

        return $r;
    }
}
