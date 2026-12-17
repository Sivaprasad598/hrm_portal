<?php

namespace AppModules\Finance\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Finance -> Recurring Invoices: a schedule made from an invoice (its lines and wording = the template) that makes
 * a new invoice every month, quarter, half-year or year - as a draft to check and issue, or issued straight away.
 * An invoice that cannot be issued (missing HSN, a CRM project whose PO is not verified ...) is kept as a draft and
 * the reason shown on the schedule. In line names, descriptions, the intro and notes:
 *   {month} -> December 2026   {period} -> Dec 2026 or Oct 2026 – Dec 2026   {year} -> 2026   {fy} -> 2026-27
 * Made each morning (finance:recurring-invoices) and whenever the Recurring Invoices page opens, so none is missed;
 * at most 12 per schedule in one go. Written with the query builder (the Invoice model's observer mails clients).
 */
class RecurringInvoices
{
    public const FREQUENCIES = ['monthly' => 'Every month', 'quarterly' => 'Every quarter', 'half-yearly' => 'Every 6 months', 'annually' => 'Every year'];

    public const MONTHS = ['monthly' => 1, 'quarterly' => 3, 'half-yearly' => 6, 'annually' => 12];

    public const MODES = ['draft' => 'Make a draft to check and issue', 'issue' => 'Issue it straight away'];

    public static function ready(): bool
    {
        return Schema::hasTable('finance_recurring_invoices');
    }

    public static function nextDate(Carbon $from, string $frequency, int $day): Carbon
    {
        $next = $from->copy()->startOfMonth()->addMonthsNoOverflow(self::MONTHS[$frequency] ?? 1);

        return $next->day(min(max(1, $day), $next->daysInMonth));
    }

    /** "{month}" etc. in the template's texts, for the invoice of that date. */
    public static function fill(array $form, Carbon $date, string $frequency): array
    {
        $months = self::MONTHS[$frequency] ?? 1;
        $end = $date->copy()->startOfMonth()->addMonthsNoOverflow($months - 1);
        $fy = GstInvoice::financialYear($date);
        $tokens = [
            '{month}' => $date->format('F Y'),
            '{period}' => $months === 1 ? $date->format('M Y') : $date->format('M Y') . ' – ' . $end->format('M Y'),
            '{year}' => $date->format('Y'),
            '{fy}' => '20' . substr($fy, 0, 2) . '-' . substr($fy, 3, 2),
        ];
        $swap = fn ($v) => is_string($v) ? strtr($v, $tokens) : $v;

        foreach (['intro', 'notes', 'po'] as $k) {
            $form[$k] = $swap($form[$k] ?? '');
        }
        foreach ($form['lines'] ?? [] as $i => $line) {
            $form['lines'][$i]['name'] = $swap($line['name'] ?? '');
            $form['lines'][$i]['description'] = $swap($line['description'] ?? '');
        }

        return $form;
    }

    /** The template's total, for the list. */
    public static function total(object $r): float
    {
        $form = json_decode((string) $r->template, true) ?: [];

        $c = GstInvoice::compute(['v' => 2] + $form);

        return round((float) $c['total'] * ($c['exchange_rate'] ?: 1), 2);   // in rupees
    }

    /** What comes next: the date and, when it is the last, so. */
    public static function finishedAfter(object $r, Carbon $next): bool
    {
        return ($r->end_type === 'count' && $r->end_count && $r->made_count >= (int) $r->end_count)
            || ($r->end_type === 'date' && $r->end_date && $next->toDateString() > $r->end_date);
    }

    /**
     * Make the invoices that fell due (today included) for the company's active schedules. @return int invoices made
     */
    public static function catchUp(?int $companyId = null): int
    {
        if (!self::ready()) {
            return 0;
        }

        $companyId ??= (int) company()->id;
        $company = \App\Models\Company::find($companyId);
        if (!$company) {
            return 0;
        }

        $today = now($company->timezone ?: config('app.timezone'))->toDateString();
        $due = DB::table('finance_recurring_invoices')->where('company_id', $companyId)->where('status', 'active')
            ->whereNotNull('next_date')->where('next_date', '<=', $today)->pluck('id');
        if ($due->isEmpty()) {
            return 0;
        }

        // GstInvoice reads company(): give it this company when run from the scheduler
        $had = session()->has('company') ? session('company') : null;
        session(['company' => $company]);
        $made = 0;

        try {
            foreach ($due as $id) {
                DB::transaction(function () use ($id, $today, &$made) {
                    $r = DB::table('finance_recurring_invoices')->where('id', $id)->lockForUpdate()->first();
                    if (!$r || $r->status !== 'active') {
                        return;
                    }
                    $date = Carbon::parse($r->next_date);
                    $n = 0;

                    while ($date->toDateString() <= $today && $n < 12) {
                        if (self::finishedAfter($r, $date)) {
                            break;
                        }
                        [$invoiceId, $note] = self::make($r, $date);
                        $r->made_count++;
                        $r->last_invoice_id = $invoiceId;
                        $r->last_note = $note;
                        $made++;
                        $n++;
                        $date = self::nextDate($date, $r->frequency, (int) $r->day_of_month);
                    }

                    DB::table('finance_recurring_invoices')->where('id', $r->id)->update([
                        'next_date' => $date->toDateString(), 'made_count' => $r->made_count, 'last_invoice_id' => $r->last_invoice_id,
                        'last_note' => $r->last_note, 'status' => self::finishedAfter($r, $date) ? 'finished' : 'active', 'updated_at' => now(),
                    ]);
                });
            }
        } finally {
            $had ? session(['company' => $had]) : session()->forget('company');
        }

        return $made;
    }

    /**
     * One invoice from the schedule, dated $date. Issued when the schedule says so and nothing stops it, else a draft.
     * @return array{0: int, 1: ?string} the invoice id and, when it stayed a draft against the schedule, why
     */
    public static function make(object $r, Carbon $date): array
    {
        $settings = GstInvoice::settings();
        $form = self::fill(json_decode((string) $r->template, true) ?: [], $date, $r->frequency);
        $form['issue_date'] = $date->toDateString();
        $form['due_date'] = $date->copy()->addDays((int) $r->due_after)->toDateString();
        $form['v'] = 2;
        $c = GstInvoice::compute($form, $settings);
        InvoicePo::tidy($c);
        InvoiceKinds::tidy($c, (int) $r->company_id, (int) ($r->project_id ?? 0) ?: null);

        $issuing = $r->mode === 'issue';
        $note = null;
        if ($issuing) {
            $problems = GstInvoice::problems($c, $form, true);
            if (!$problems && class_exists(\AppModules\CrmPurchaseOrders\Services\PurchaseOrders::class) && Schema::hasTable('crm_po_projects')
                && ($po = \AppModules\CrmPurchaseOrders\Services\PurchaseOrders::invoiceProblem((int) ($r->project_id ?? 0) ?: null))) {
                $problems[] = $po;
            }
            if (!$problems) {
                $problems = InvoicePo::problems($c, (int) $r->client_id ?: null, (int) $r->project_id ?: null, true);
            }
            if (!$problems && $c['currency'] !== 'INR') {
                $problems[] = 'It is in ' . $c['currency'] . ': check the exchange rate of the day, then issue it.';
            }
            if ($problems) {
                $issuing = false;
                $note = mb_substr('Kept as a draft: ' . implode(' ', $problems), 0, 500);
            }
        }

        $companyId = (int) $r->company_id;
        $clientId = $r->client_id && DB::table('users')->where('company_id', $companyId)->where('id', $r->client_id)->exists() ? (int) $r->client_id : null;
        $projectId = $r->project_id && DB::table('projects')->where('company_id', $companyId)->where('id', $r->project_id)->whereNull('deleted_at')->exists() ? (int) $r->project_id : null;
        $by = $r->created_by ?: null;

        $row = [
            'company_id' => $companyId, 'project_id' => $projectId, 'client_id' => $clientId,
            'issue_date' => $form['issue_date'], 'due_date' => $form['due_date'],
            'sub_total' => $c['sub_total'], 'total' => $c['total'], 'due_amount' => $c['total'], 'calculate_tax' => 'after_discount',
            'note' => $c['notes'] ?: null, 'send_status' => 0,
            'place_of_supply' => $c['place_of_supply'], 'supply_type' => $c['supply_type'],
            // the GST charged on it: none on a reverse-charge invoice (what the client pays the government still prints)
            'cgst' => $c['tax_due'] > 0 ? $c['cgst'] : 0, 'sgst' => $c['tax_due'] > 0 ? $c['sgst'] : 0, 'igst' => $c['tax_due'] > 0 ? $c['igst'] : 0,
            'details' => json_encode(array_diff_key($c, array_flip(['lines', 'summary'])), JSON_UNESCAPED_UNICODE),
            'finance_recurring_id' => $r->id, 'last_updated_by' => $by, 'added_by' => $by, 'created_by' => $by,
            'hash' => md5(microtime() . Str::random(8)), 'created_at' => now(), 'updated_at' => now(),
        ] + InvoiceKinds::columns($c, $companyId) + InvoicePo::column($c);

        if ($issuing) {
            DB::table('invoices')->where('company_id', $companyId)->where('financial_year', GstInvoice::financialYear($date))->lockForUpdate()->get(['id']);
            [$number, $seq] = GstInvoice::nextNumber($date, $settings);
            $row += ['status' => 'unpaid', 'invoice_number' => $number, 'custom_invoice_number' => $number, 'original_invoice_number' => (string) $seq,
                'financial_year' => GstInvoice::financialYear($date), 'issued_at' => now()];
        } else {
            $row += ['status' => 'draft', 'invoice_number' => 'DRAFT-' . strtoupper(Str::random(10)), 'financial_year' => null];
        }

        $id = DB::table('invoices')->insertGetId($row);
        foreach ($c['lines'] as $i => $l) {
            DB::table('invoice_items')->insert([
                'invoice_id' => $id, 'item_name' => $l['name'], 'item_summary' => $l['description'] ?: null, 'type' => 'item',
                'quantity' => $l['qty'], 'unit_price' => $l['rate'], 'amount' => $l['taxable'], 'hsn_sac_code' => $l['hsn'] ?: null,
                'gst_rate' => $l['gst'], 'tax_amount' => $c['title'] === 'Bill of Supply' ? 0 : $l['tax'], 'unit_label' => $l['unit'] ?: null,
                'field_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ] + InvoiceKinds::lineColumns($l) + InvoicePo::lineColumns($l));
        }

        InvoiceTrail::changed((int) $id, null, $issuing ? 'invoice_issued' : 'invoice_created');

        return [$id, $note];
    }

    // ------------------------------------------------------------------ e-invoice (IRN)

    /** IRN, acknowledgement and the signed QR, as the IRP gave them. */
    public static function irn(object $invoice): ?array
    {
        if (empty($invoice->irn)) {
            return null;
        }

        return ['irn' => $invoice->irn, 'ack_no' => $invoice->irn_ack_no, 'ack_date' => $invoice->irn_ack_date ? Carbon::parse($invoice->irn_ack_date) : null,
            'qr' => (string) ($invoice->irn_qr ?? '')];
    }

    /** The signed QR as an image (data URI): PNG when GD is there, else SVG. */
    public static function qrImage(string $data): ?string
    {
        if (trim($data) === '' || !class_exists(\Endroid\QrCode\Builder\Builder::class)) {
            return null;
        }

        try {
            $png = extension_loaded('gd') && function_exists('imagecreatetruecolor') && function_exists('imagepng');

            return \Endroid\QrCode\Builder\Builder::create()
                ->writer($png ? new \Endroid\QrCode\Writer\PngWriter() : new \Endroid\QrCode\Writer\SvgWriter())
                ->encoding(new \Endroid\QrCode\Encoding\Encoding('UTF-8'))
                ->data($data)
                ->errorCorrectionLevel(\Endroid\QrCode\ErrorCorrectionLevel::Low)
                ->size(220)->margin(4)
                ->validateResult(false)
                ->build()->getDataUri();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
