<?php

namespace AppModules\Finance\Services;

use App\Services\Employee\OfferLetter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money on an issued invoice: receipts (payments, with TDS), GST credit / debit notes, refund vouchers.
 *   what the client owes = invoice total + debit notes + refunds paid out - credit notes - received - TDS kept - bank charges
 * All of it in the invoice's own currency; exchange_rate on each row turns it into rupees (InvoiceKinds).
 * That sets the invoice's due_amount and its status: paid (nothing owed), partial (some settled), unpaid.
 * Numbers per financial year (April-March): RCT/26-27/001, CN/26-27/001, DN/26-27/001, RV/26-27/001.
 * Written with the query builder (the Worksuite models' observers mail clients).
 */
class Receivables
{
    public const PREFIX = ['receipt' => 'RCT', 'credit' => 'CN', 'debit' => 'DN', 'refund' => 'RV'];

    public const MODES = ['bank' => 'Bank transfer (NEFT / RTGS / IMPS)', 'upi' => 'UPI', 'cheque' => 'Cheque', 'card' => 'Card', 'cash' => 'Cash', 'swift' => 'SWIFT / wire transfer', 'other' => 'Other'];

    /** GST reasons for a note (as the GST return asks). */
    public const REASONS = [
        'credit' => ['discount' => 'Discount after the sale', 'deficiency' => 'Deficiency in services', 'correction' => 'Correction in the invoice (charged too much)',
            'return' => 'Goods returned / work withdrawn', 'cancellation' => 'Part of the order cancelled', 'other' => 'Other'],
        'debit' => ['under_billing' => 'Charged too little', 'extra_work' => 'Additional work / scope', 'correction' => 'Correction in the invoice',
            'price_revision' => 'Price revision', 'other' => 'Other'],
    ];

    public static function canUse(): bool
    {
        return GstInvoice::canUse();
    }

    /** Cancel receipts, notes and refunds: Admin, Manager Admin, CFO (or manage_finance_setting = all). */
    public static function canUndo(): bool
    {
        return \App\Services\Access\Permit::has('finance_manage', ['admin', 'manager_admin', 'cfo']) || (user() && user()->permission('manage_finance_setting') === 'all');
    }

    public static function invoice(int $id): ?object
    {
        return DB::table('invoices')->where('company_id', company()->id)->where('id', $id)->first();
    }

    /** Where an invoice stands. @return array<string, float> */
    public static function balance(object $invoice): array
    {
        $payments = DB::table('payments')->where('invoice_id', $invoice->id)->where('status', 'complete');
        $notes = fn ($type) => (float) DB::table('finance_notes')->where('invoice_id', $invoice->id)->where('type', $type)->where('status', 'issued')->sum('total');
        $b = [
            'total' => (float) $invoice->total,
            'debits' => $notes('debit'),
            'credits' => $notes('credit'),
            'received' => (float) (clone $payments)->sum('amount'),
            'tds' => (float) (clone $payments)->sum('tds_amount'),
            'charges' => (float) (clone $payments)->sum('bank_charges'),
            'refunds' => (float) DB::table('finance_refunds')->where('invoice_id', $invoice->id)->where('status', 'issued')->sum('amount'),
        ];
        $b['billed'] = round($b['total'] + $b['debits'] - $b['credits'], 2);
        $b['settled'] = round($b['received'] + $b['tds'] + $b['charges'], 2);
        $b['due'] = round($b['billed'] + $b['refunds'] - $b['settled'], 2);

        return $b;
    }

    /** Set the invoice's due amount and status from what is on it. Drafts and cancelled invoices are left alone. */
    public static function settle(int $invoiceId): array
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        if (!$invoice || !in_array($invoice->status, ['unpaid', 'partial', 'paid'], true)) {
            return [];
        }
        $b = self::balance($invoice);
        $status = $b['due'] <= 0.004 ? 'paid' : ($b['settled'] > 0 || $b['credits'] > 0 ? 'partial' : 'unpaid');
        DB::table('invoices')->where('id', $invoiceId)->update(['due_amount' => max(0, $b['due']), 'status' => $status, 'updated_at' => now()]);
        if ($status !== $invoice->status) {
            InvoiceTrail::changed($invoiceId, $invoice);
        }

        return $b + ['status' => $status];
    }

    /** Has anything been recorded against it (then it is not cancelled - the money is undone first)? */
    public static function hasMoney(int $invoiceId): bool
    {
        return DB::table('payments')->where('invoice_id', $invoiceId)->where('status', 'complete')->exists()
            || DB::table('finance_notes')->where('invoice_id', $invoiceId)->where('status', 'issued')->exists()
            || DB::table('finance_refunds')->where('invoice_id', $invoiceId)->where('status', 'issued')->exists();
    }

    /**
     * The next number of that kind in the date's financial year; call inside a transaction (the rows are locked).
     * @return array{0: string, 1: int, 2: string} number, sequence, financial year
     */
    public static function nextNumber(string $kind, Carbon $date): array
    {
        $fy = GstInvoice::financialYear($date);
        $co = company()->id;
        $q = match ($kind) {
            'receipt' => DB::table('payments')->where('company_id', $co)->where('financial_year', $fy)->whereNotNull('receipt_seq'),
            'refund' => DB::table('finance_refunds')->where('company_id', $co)->where('financial_year', $fy),
            default => DB::table('finance_notes')->where('company_id', $co)->where('type', $kind)->where('financial_year', $fy),
        };
        $column = $kind === 'receipt' ? 'receipt_seq' : 'seq';
        (clone $q)->lockForUpdate()->get(['id']);
        $seq = (int) (clone $q)->max($column) + 1;

        return [self::PREFIX[$kind] . '/' . $fy . '/' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT), $seq, $fy];
    }

    /** Issued invoices that still have something owed (or, with $credit, a credit to refund), for the pickers. */
    public static function openInvoices(bool $credit = false)
    {
        return DB::table('invoices')->where('company_id', company()->id)->whereIn('status', $credit ? ['paid', 'partial', 'unpaid'] : ['unpaid', 'partial'])
            ->orderByDesc('issue_date')->orderByDesc('id')->limit(300)->get(['id', 'invoice_number', 'issue_date', 'total', 'due_amount', 'status', 'details', 'client_id', 'project_id', 'currency_code', 'exchange_rate'])
            ->map(function ($i) {
                $i->client = (json_decode((string) $i->details, true) ?: [])['bill_to']['name'] ?? '—';
                unset($i->details);

                return $i;
            });
    }

    public static function billTo(object $invoice): array
    {
        return (json_decode((string) $invoice->details, true) ?: [])['bill_to'] ?? ['name' => '—', 'address' => '', 'gstin' => '', 'state' => null, 'email' => ''];
    }

    /** An amount with its sign. $of = the invoice (or note, or a currency code) it belongs to; rupees when left out. */
    public static function money($v, $of = 'INR'): string
    {
        return InvoiceKinds::money($v, $of);
    }

    // ------------------------------------------------------------------ printing

    /** A receipt or a refund voucher, as it prints. */
    public static function voucherHtml(string $kind, object $row, object $invoice, bool $forPdf): string
    {
        $letter = OfferLetter::settings();
        $amount = $kind === 'receipt' ? (float) $row->amount : (float) $row->amount;

        return view('finance-money.voucher-sheet', [
            'kind' => $kind, 'row' => $row, 'invoice' => $invoice, 'billTo' => self::billTo($invoice), 's' => GstInvoice::settings(), 'letter' => $letter,
            'forPdf' => $forPdf, 'logo' => OfferLetter::logo($forPdf), 'states' => GstInvoice::STATES, 'words' => InvoiceKinds::words($amount, $invoice),
            'symbol' => InvoiceKinds::symbol($invoice), 'money' => fn ($v) => InvoiceKinds::number($v, $invoice), 'modes' => self::MODES,
        ])->render();
    }

    /** A credit / debit note, as it prints. */
    public static function noteHtml(object $note, object $invoice, bool $forPdf): string
    {
        $letter = OfferLetter::settings();
        $d = json_decode((string) $note->details, true) ?: [];
        $lines = DB::table('finance_note_items')->where('note_id', $note->id)->orderBy('field_order')->get();
        $summary = [];
        foreach ($lines as $l) {
            $key = $l->hsn . '|' . (float) $l->gst_rate;
            $summary[$key] ??= ['hsn' => $l->hsn, 'gst' => (float) $l->gst_rate, 'taxable' => 0, 'tax' => 0];
            $summary[$key]['taxable'] += (float) $l->taxable;
            $summary[$key]['tax'] += (float) $l->tax;
        }

        return view('finance-money.note-sheet', [
            'note' => $note, 'd' => $d, 'lines' => $lines, 'summary' => array_values($summary), 'invoice' => $invoice, 'billTo' => $d['bill_to'] ?? self::billTo($invoice),
            's' => GstInvoice::settings(), 'letter' => $letter, 'forPdf' => $forPdf, 'logo' => OfferLetter::logo($forPdf),
            'stamp' => !empty($d['show_stamp']) ? OfferLetter::stamp($letter, $forPdf) : null, 'states' => GstInvoice::STATES,
            'words' => InvoiceKinds::words((float) $note->total, $invoice), 'symbol' => InvoiceKinds::symbol($invoice), 'money' => fn ($v) => InvoiceKinds::number($v, $invoice), 'reasons' => self::REASONS[$note->type] ?? [],
        ])->render();
    }

    public static function pdf(string $html)
    {
        return Pdf::loadHTML($html)->setPaper('a4')->setOption('dpi', 96)->setOption('isFontSubsettingEnabled', true);
    }

    public static function pdfResponse(string $html, string $name)
    {
        return response(self::pdf($html)->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => (request()->boolean('inline') ? 'inline' : 'attachment') . '; filename="' . str_replace('/', '-', $name) . '.pdf"']);
    }

    /** "13-12-2026" (company format) or "2026-12-13" -> Y-m-d. */
    public static function date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        foreach ([company()->date_format, 'Y-m-d'] as $fmt) {
            try {
                $d = Carbon::createFromFormat($fmt, $value);
                if ($d && $d->format($fmt) === $value) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /** FY filter options: this and the last three, and all. */
    public static function years(): array
    {
        $out = [];
        foreach (range(0, 3) as $n) {
            $fy = GstInvoice::financialYear(now()->subYears($n));
            $out[$fy] = 'FY 20' . $fy;
        }

        return $out + ['all' => 'All years'];
    }
}
