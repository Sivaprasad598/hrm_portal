<?php

namespace AppModules\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * What kind of invoice it is and the money it is in (SRS 5.11):
 *   - Domestic: rupees, CGST + SGST or IGST by the place of supply
 *   - Export under LUT: no GST; the LUT reference and the export declaration print
 *   - Export with IGST paid: IGST on every line
 *   - SEZ: always IGST (or 0% on the lines, under the LUT)
 * An invoice keeps its own currency; invoices.exchange_rate is the rupees for one unit of it, so total x exchange_rate = INR.
 */
class InvoiceKinds
{
    public const KINDS = ['domestic' => 'Domestic (GST)', 'export_lut' => 'Export under LUT (no GST)', 'export_igst' => 'Export with IGST paid', 'sez' => 'SEZ'];

    /** code => [symbol, name, hundredth] */
    public const CURRENCIES = ['INR' => ['₹', 'Rupees', 'Paise'], 'USD' => ['US$', 'US Dollars', 'Cents'], 'EUR' => ['€', 'Euros', 'Cents'],
        'NZD' => ['NZ$', 'New Zealand Dollars', 'Cents'], 'AUD' => ['A$', 'Australian Dollars', 'Cents'], 'GBP' => ['£', 'Pounds Sterling', 'Pence']];

    /** Days of each payment term; the due date = invoice date + these. */
    public const TERMS = ['Immediate' => 0, '7 days' => 7, '15 days' => 15, '30 days' => 30, '45 days' => 45, '60 days' => 60];

    /** To add an invoice, note, refund or receipt up in rupees: sum(total * RATE). */
    public const RATE = 'COALESCE(NULLIF(exchange_rate, 0), 1)';

    public static function rate(string $alias = ''): string
    {
        return 'COALESCE(NULLIF(' . ($alias ? $alias . '.' : '') . 'exchange_rate, 0), 1)';
    }

    public static function isExport(?string $kind): bool
    {
        return in_array($kind, ['export_lut', 'export_igst'], true);
    }

    /** The currency of an invoice, note or receipt row, of a computed invoice, or a code itself. */
    public static function code($of): string
    {
        $code = is_string($of) ? $of : (is_array($of) ? ($of['currency'] ?? null) : ($of->currency_code ?? null));

        return isset(self::CURRENCIES[$code]) ? $code : 'INR';
    }

    public static function symbol($of): string
    {
        return self::CURRENCIES[self::code($of)][0];
    }

    /** 1,65,200.00 for rupees, 165,200.00 for the others (no sign). */
    public static function number($v, $of = 'INR'): string
    {
        return self::code($of) === 'INR' ? GstInvoice::money($v) : number_format((float) $v, 2);
    }

    public static function money($v, $of = 'INR'): string
    {
        $v = (float) $v;

        return ($v < 0 ? '-' : '') . self::symbol($of) . self::number(abs($v), $of);
    }

    public static function inr($v, object $row): float
    {
        return round((float) $v * ((float) ($row->exchange_rate ?? 1) ?: 1), 2);
    }

    /** "US Dollars One Hundred Sixty-Five Thousand Two Hundred and Fifty Cents Only" */
    public static function words(float $amount, $of = 'INR'): string
    {
        $code = self::code($of);
        if ($code === 'INR') {
            return GstInvoice::words($amount);
        }
        $whole = (int) floor($amount + 0.0001);
        $part = (int) round(($amount - $whole) * 100);

        return self::CURRENCIES[$code][1] . ' ' . self::spell($whole) . ($part > 0 ? ' and ' . self::spell($part) . ' ' . self::CURRENCIES[$code][2] : '') . ' Only';
    }

    private static function spell(int $n): string
    {
        $ones = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen',
            'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
        }
        foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand', 100 => 'Hundred'] as $size => $name) {
            if ($n >= $size) {
                return self::spell(intdiv($n, $size)) . ' ' . $name . ($n % $size ? ' ' . self::spell($n % $size) : '');
            }
        }

        return '';
    }

    /** "10000" or "10%" of a line's amount -> the discount, never more than the line. */
    public static function discount($typed, float $gross): float
    {
        $text = str_replace([',', ' '], '', trim((string) $typed));
        if ($text === '') {
            return 0.0;
        }
        $value = max(0, (float) rtrim($text, '%'));

        return round(min($gross, str_ends_with($text, '%') ? $gross * min(100, $value) / 100 : $value), 2);
    }

    /** The sentence an export or SEZ invoice must carry. */
    public static function declaration(array $c): ?string
    {
        return match ($c['invoice_kind'] ?? 'domestic') {
            'export_lut' => 'SUPPLY MEANT FOR EXPORT UNDER BOND OR LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX',
            'export_igst' => 'SUPPLY MEANT FOR EXPORT ON PAYMENT OF INTEGRATED TAX',
            'sez' => ($c['tax'] ?? 0) > 0 ? 'SUPPLY TO SEZ UNIT / DEVELOPER FOR AUTHORISED OPERATIONS ON PAYMENT OF INTEGRATED TAX'
                : 'SUPPLY TO SEZ UNIT / DEVELOPER FOR AUTHORISED OPERATIONS UNDER BOND OR LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX',
            default => null,
        };
    }

    /** Goes out without tax on the strength of the LUT. */
    public static function needsLut(array $c): bool
    {
        return $c['invoice_kind'] === 'export_lut' || ($c['invoice_kind'] === 'sez' && $c['tax'] <= 0);
    }

    /** What is missing for this kind of invoice (empty = fine). */
    public static function problems(array $c, bool $issuing): array
    {
        $p = [];
        if ($c['currency'] !== 'INR' && $c['exchange_rate'] <= 0) {
            $p[] = 'Give the exchange rate: how many rupees one ' . $c['currency'] . ' is.';
        }
        if ($issuing && self::needsLut($c) && $c['lut'] === '') {
            $p[] = 'An invoice without GST needs the LUT reference. Type it here, or set it once in Invoice settings.';
        }

        return $p;
    }

    /** The invoice row's columns. */
    public static function columns(array $c, int $companyId): array
    {
        $ids = DB::table('currencies')->where('company_id', $companyId)->pluck('id', 'currency_code');
        $inr = $ids['INR'] ?? DB::table('companies')->where('id', $companyId)->value('currency_id');

        return ['invoice_kind' => $c['invoice_kind'], 'currency_code' => $c['currency'], 'exchange_rate' => $c['exchange_rate'],
            'currency_id' => $ids[$c['currency']] ?? $inr, 'default_currency_id' => $inr, 'discount' => $c['discount'], 'discount_type' => 'fixed',
            'other_charges' => $c['other']['amount'], 'crm_milestone_id' => $c['crm_milestone_id'], 'payment_terms' => $c['payment_terms']];
    }

    /** An invoice line's columns. */
    public static function lineColumns(array $l): array
    {
        return ['discount_text' => $l['discount_text'] ?: null, 'discount_amount' => $l['discount'], 'project_id' => $l['project_id'], 'cor_id' => $l['cor_id']];
    }

    /** Keep only projects and change orders of this company on the lines; the milestone must be the PO's own. */
    public static function tidy(array &$c, int $companyId, ?int $projectId): void
    {
        $asked = array_filter(array_column($c['lines'], 'project_id'));
        $projects = $asked ? DB::table('projects')->where('company_id', $companyId)->whereIn('id', $asked)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $corIds = array_filter(array_column($c['lines'], 'cor_id'));
        $cors = $corIds && \Illuminate\Support\Facades\Schema::hasTable('crm_change_orders')
            ? DB::table('crm_change_orders')->where('company_id', $companyId)->whereIn('id', $corIds)->where('status', 'approved')->pluck('project_id', 'id')->all() : [];
        foreach ($c['lines'] as $i => $l) {
            $project = in_array((int) $l['project_id'], $projects, true) ? (int) $l['project_id'] : null;
            $cor = isset($cors[$l['cor_id']]) ? (int) $l['cor_id'] : null;
            if ($cor && (int) $cors[$cor] !== ($project ?: (int) $projectId)) {
                $project = (int) $cors[$cor];
            }
            $c['lines'][$i]['project_id'] = $project && $project !== (int) $projectId ? $project : null;
            $c['lines'][$i]['cor_id'] = $cor;
        }
        if ($c['crm_milestone_id'] && (!$c['crm_po_id'] || !DB::table('crm_po_milestones')->where('id', $c['crm_milestone_id'])->where('po_id', $c['crm_po_id'])->exists())) {
            $c['crm_milestone_id'] = null;
        }
    }
}
