<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\InvoiceKinds;
use AppModules\Finance\Services\Receivables;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Credit / Debit Notes, under GST, always against an issued invoice: the same client, place of supply and
 * CGST + SGST / IGST split as the invoice. A credit note lowers what the client owes (never below nothing billed);
 * a debit note raises it. Numbered per financial year (CN/26-27/001, DN/26-27/001), with a PDF. Not edited once
 * issued: cancelled (Admin, Manager Admin, CFO) and made again.
 */
class NoteController extends MoneyController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Credit / Debit Notes';
    }

    public function index(Request $request)
    {
        $fy = $this->fy();
        $base = DB::table('finance_notes as n')->where('n.company_id', company()->id);
        $query = (clone $base)->leftJoin('invoices as i', 'i.id', '=', 'n.invoice_id')
            ->when($fy !== 'all', fn ($q) => $q->where('n.financial_year', $fy))
            ->when(in_array($request->type, ['credit', 'debit'], true), fn ($q) => $q->where('n.type', $request->type))
            ->when($request->show === 'cancelled', fn ($q) => $q->where('n.status', 'canceled'), fn ($q) => $q->where('n.status', 'issued'))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('n.number', 'like', "%$s%")->orWhere('i.invoice_number', 'like', "%$s%")
                ->orWhere('n.details', 'like', '%' . trim(json_encode($s), '"') . '%')))
            ->orderByDesc('n.issue_date')->orderByDesc('n.id')
            ->select('n.*', 'i.invoice_number');

        $perPage = in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25;
        $this->notes = $query->paginate($perPage)->withQueryString();
        $this->notes->getCollection()->transform(function ($n) {
            $n->client = (json_decode((string) $n->details, true) ?: [])['bill_to']['name'] ?? '—';

            return $n;
        });

        $year = (clone $base)->where('n.status', 'issued')->when($fy !== 'all', fn ($q) => $q->where('n.financial_year', $fy));
        $this->summary = [
            'credit' => (float) (clone $year)->where('n.type', 'credit')->sum(DB::raw('n.total * ' . InvoiceKinds::rate('n'))),
            'creditCount' => (clone $year)->where('n.type', 'credit')->count(),
            'creditTax' => (float) (clone $year)->where('n.type', 'credit')->sum(DB::raw('(n.cgst + n.sgst + n.igst) * ' . InvoiceKinds::rate('n'))),
            'debit' => (float) (clone $year)->where('n.type', 'debit')->sum(DB::raw('n.total * ' . InvoiceKinds::rate('n'))),
            'debitCount' => (clone $year)->where('n.type', 'debit')->count(),
            'debitTax' => (float) (clone $year)->where('n.type', 'debit')->sum(DB::raw('(n.cgst + n.sgst + n.igst) * ' . InvoiceKinds::rate('n'))),
        ];
        $this->fyKey = $fy;
        $this->years = Receivables::years();

        return view('finance-money.notes', $this->data);
    }

    public function create(Request $request)
    {
        $this->type = $request->type === 'debit' ? 'debit' : 'credit';
        $this->invoice = $request->invoice ? $this->invoiceOr404($request->invoice) : null;
        abort_if($this->invoice && !in_array($this->invoice->status, ['unpaid', 'partial', 'paid'], true), 404);
        $this->invoices = DB::table('invoices')->where('company_id', company()->id)->whereIn('status', ['unpaid', 'partial', 'paid'])
            ->orderByDesc('issue_date')->orderByDesc('id')->limit(300)->get(['id', 'invoice_number', 'issue_date', 'total', 'details', 'currency_code'])
            ->map(function ($i) {
                $i->client = (json_decode((string) $i->details, true) ?: [])['bill_to']['name'] ?? '—';
                unset($i->details);

                return $i;
            });
        $this->lines = $this->invoice ? DB::table('invoice_items')->where('invoice_id', $this->invoice->id)->where('type', 'item')->orderBy('field_order')
            ->get(['item_name', 'hsn_sac_code', 'unit_label', 'quantity', 'unit_price', 'gst_rate', 'discount_amount']) : collect();
        $this->balance = $this->invoice ? Receivables::balance($this->invoice) : null;
        $this->title = json_decode((string) ($this->invoice->details ?? ''), true)['title'] ?? 'Tax Invoice';

        return $this->panel('finance-money.note-form', $this->type === 'credit' ? 'New credit note' : 'New debit note');
    }

    public function store(Request $request)
    {
        $type = $request->type === 'debit' ? 'debit' : 'credit';
        $invoice = $request->invoice_id ? Receivables::invoice((int) $request->invoice_id) : null;
        if (!$invoice || !in_array($invoice->status, ['unpaid', 'partial', 'paid'], true)) {
            $this->fail('Choose the issued invoice this note is against.');
        }

        $d = json_decode((string) $invoice->details, true) ?: [];
        $date = Receivables::date($request->issue_date);
        $lines = array_map(fn ($l) => is_array($l) ? $l + ['gst' => 18, 'qty' => 0, 'rate' => 0] : [], array_values((array) $request->lines));
        $c = GstInvoice::compute(['lines' => $lines, 'place_of_supply' => $invoice->place_of_supply, 'title' => $d['title'] ?? 'Tax Invoice',
            'invoice_kind' => $invoice->invoice_kind, 'currency' => $invoice->currency_code, 'exchange_rate' => $invoice->exchange_rate,
            'reverse_charge' => !empty($d['reverse_charge']), 'v' => $d['v'] ?? 1]);
        $balance = Receivables::balance($invoice);
        $room = round($balance['billed'], 2);
        $problems = [];
        if (!$c['lines']) {
            $problems[] = 'Add at least one line.';
        }
        foreach ($c['lines'] as $i => $l) {
            if ($l['qty'] <= 0 || $l['rate'] <= 0) {
                $problems[] = 'Line ' . ($i + 1) . ' needs a quantity and a rate.';
            }
            if (($d['title'] ?? 'Tax Invoice') === 'Tax Invoice' && $l['hsn'] === '') {
                $problems[] = 'Line ' . ($i + 1) . ' needs its HSN / SAC code.';
            }
        }
        if (!$date) {
            $problems[] = 'Give the note date.';
        } elseif ($date > now()->toDateString()) {
            $problems[] = 'The date cannot be in the future.';
        } elseif ($date < $invoice->issue_date) {
            $problems[] = 'The note cannot be dated before the invoice (' . Carbon::parse($invoice->issue_date)->format('d M Y') . ').';
        }
        if (!isset(Receivables::REASONS[$type][$request->reason])) {
            $problems[] = 'Choose the reason.';
        }
        if (!$problems && $type === 'credit' && $c['total'] > $room + 0.009) {
            $problems[] = 'A credit note cannot be more than what is billed on the invoice after earlier notes (' . Receivables::money($room, $invoice) . ').';
        }
        if ($problems) {
            $this->fail(implode(' ', array_unique($problems)));
        }

        $id = DB::transaction(function () use ($type, $invoice, $d, $date, $c, $request) {
            [$number, $seq, $fy] = Receivables::nextNumber($type, Carbon::parse($date));
            $id = DB::table('finance_notes')->insertGetId([
                'company_id' => company()->id, 'type' => $type, 'number' => $number, 'seq' => $seq, 'financial_year' => $fy,
                'invoice_id' => $invoice->id, 'client_id' => $invoice->client_id, 'project_id' => $invoice->project_id, 'issue_date' => $date,
                'reason' => $request->reason, 'place_of_supply' => $c['place_of_supply'], 'supply_type' => $c['supply_type'],
                'currency_code' => $c['currency'], 'exchange_rate' => $c['exchange_rate'],
                'sub_total' => $c['sub_total'], 'cgst' => $c['tax_due'] > 0 ? $c['cgst'] : 0, 'sgst' => $c['tax_due'] > 0 ? $c['sgst'] : 0, 'igst' => $c['tax_due'] > 0 ? $c['igst'] : 0, 'total' => $c['total'], 'status' => 'issued',
                'details' => json_encode([
                    'bill_to' => $d['bill_to'] ?? Receivables::billTo($invoice), 'title' => $d['title'] ?? 'Tax Invoice', 'round_off' => $c['round_off'],
                    'notes' => trim((string) $request->notes), 'reason_text' => trim((string) $request->reason_text), 'signatory' => $d['signatory'] ?? '',
                    'show_stamp' => !empty($d['show_stamp']), 'reverse_charge' => !empty($d['reverse_charge']),
                ], JSON_UNESCAPED_UNICODE),
                'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($c['lines'] as $i => $l) {
                DB::table('finance_note_items')->insert([
                    'note_id' => $id, 'item_name' => $l['name'], 'description' => $l['description'] ?: null, 'hsn' => $l['hsn'] ?: null, 'unit' => $l['unit'] ?: null,
                    'quantity' => $l['qty'], 'rate' => $l['discount'] > 0 && $l['qty'] > 0 ? round($l['taxable'] / $l['qty'], 2) : $l['rate'], 'gst_rate' => $l['gst'], 'taxable' => $l['taxable'],
                    'tax' => ($d['title'] ?? '') === 'Bill of Supply' ? 0 : $l['tax'], 'field_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $id;
        });
        $after = Receivables::settle((int) $invoice->id);
        $note = DB::table('finance_notes')->find($id);

        return Reply::successWithData(($type === 'credit' ? 'Credit' : 'Debit') . ' note ' . $note->number . ' issued. '
            . ($after['due'] < -0.004 ? 'The client is now owed ' . Receivables::money(-$after['due'], $invoice) . ' - pay it back with a refund.' : Receivables::money(max(0, $after['due']), $invoice) . ' owed on the invoice.'),
            ['redirectUrl' => route('finance.notes.show', $id)]);
    }

    public function show($id)
    {
        $this->note = $this->noteOr404($id);
        $this->invoice = Receivables::invoice((int) $this->note->invoice_id);
        $this->d = json_decode((string) $this->note->details, true) ?: [];
        $this->pageTitle = ($this->note->type === 'credit' ? 'Credit note ' : 'Debit note ') . $this->note->number;
        $this->canUndo = Receivables::canUndo() && $this->note->status === 'issued';

        return view('finance-money.note-view', $this->data);
    }

    public function sheet($id)
    {
        $note = $this->noteOr404($id);

        return response(Receivables::noteHtml($note, Receivables::invoice((int) $note->invoice_id), false));
    }

    public function download($id)
    {
        $note = $this->noteOr404($id);

        return Receivables::pdfResponse(Receivables::noteHtml($note, Receivables::invoice((int) $note->invoice_id), true), $note->number);
    }

    public function cancel(Request $request, $id)
    {
        abort_403(!Receivables::canUndo());
        $note = $this->noteOr404($id);
        if ($note->status !== 'issued') {
            $this->fail('This note is cancelled already.');
        }
        $reason = trim((string) $request->reason);
        if ($reason === '') {
            $this->fail('Say why the note is cancelled.');
        }
        if ($note->type === 'credit' && DB::table('finance_refunds')->where('invoice_id', $note->invoice_id)->where('status', 'issued')->exists()) {
            $this->fail('A refund was paid on this invoice; cancel the refund first.');
        }

        DB::table('finance_notes')->where('id', $note->id)->update(['status' => 'canceled', 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
        Receivables::settle((int) $note->invoice_id);

        return Reply::success(ucfirst($note->type) . ' note ' . $note->number . ' cancelled. Its number stays used.');
    }

    private function noteOr404($id): object
    {
        $n = DB::table('finance_notes')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$n, 404);

        return $n;
    }
}
