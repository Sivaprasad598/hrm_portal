<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a PO orders, line by line (crm_po_items), and how much of each line is billed. Invoice lines point at the PO line
 * they bill (invoice_items.po_item_id):
 *   billed   - on issued invoices. Not counted: drafts, cancelled invoices, proformas, invoices credited in full.
 *   in draft - on invoices not issued yet (shown, not counted).
 *   left     - ordered less billed; an invoice for more than that is not issued (Finance's InvoicePo).
 */
class PoItems
{
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('crm_po_items') && Schema::hasColumn('invoice_items', 'po_item_id');
    }

    /** "12.5", "3" - a quantity without trailing zeros. */
    public static function qty($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    }

    /** The PO's lines with billed, draft and left quantities. $except = an invoice left out of the count (the one being edited). */
    public static function of(int $poId, ?int $except = null): Collection
    {
        if (!self::ready()) {
            return collect();
        }

        $rows = DB::table('crm_po_items')->where('po_id', $poId)->orderBy('sort_order')->orderBy('id')->get();
        $ids = $rows->pluck('id')->all();
        $billed = self::quantities($ids, false, $except);
        $draft = self::quantities($ids, true, $except);

        return $rows->each(function ($r) use ($billed, $draft) {
            $r->billed = round((float) ($billed[$r->id] ?? 0), 3);
            $r->in_draft = round((float) ($draft[$r->id] ?? 0), 3);
            $r->left = round(max(0, (float) $r->qty - $r->billed), 3);
        });
    }

    /** @return array<int, float> quantity per PO line on issued invoices, or on drafts */
    public static function quantities(array $itemIds, bool $drafts, ?int $except = null): array
    {
        return $itemIds ? self::invoiceLines($drafts, $except)->whereIn('it.po_item_id', $itemIds)->groupBy('it.po_item_id')
            ->selectRaw('it.po_item_id, sum(it.quantity) as q')->pluck('q', 'po_item_id')->map(fn ($q) => (float) $q)->all() : [];
    }

    private static function invoiceLines(bool $drafts, ?int $except)
    {
        return DB::table('invoice_items as it')->join('invoices as i', 'i.id', '=', 'it.invoice_id')->where('it.type', 'item')
            ->when($except, fn ($q) => $q->where('i.id', '!=', $except))
            ->where(fn ($q) => $q->whereNull('i.details')->orWhere('i.details', 'not like', '%"title":"Proforma Invoice"%'))
            ->when($drafts, fn ($q) => $q->where('i.status', 'draft'), function ($q) {
                $q->whereNotIn('i.status', ['draft', 'canceled']);
                if (Schema::hasTable('finance_notes')) {
                    $q->whereRaw("COALESCE((select sum(n.total) from finance_notes n where n.invoice_id = i.id and n.type = 'credit' and n.status = 'issued'), 0) < GREATEST(i.total, 0.01)");
                }
            });
    }

    /** The invoices attached to the PO, or with a line billing one of its lines, newest first. */
    public static function invoices(int $poId): Collection
    {
        if (!self::ready()) {
            return collect();
        }

        return DB::table('invoices')->where('company_id', company()->id)
            ->where(fn ($q) => $q->where('crm_po_id', $poId)->orWhereIn('id', DB::table('invoice_items as it')->join('crm_po_items as pi', 'pi.id', '=', 'it.po_item_id')
                ->where('pi.po_id', $poId)->select('it.invoice_id')))
            ->orderByDesc('issue_date')->orderByDesc('id')->get(['id', 'invoice_number', 'status', 'issue_date', 'sub_total', 'total', 'due_amount']);
    }

    /** A quote's lines as PO lines to start from. */
    public static function fromQuote(?int $quoteId): Collection
    {
        if (!$quoteId || !self::ready() || !Schema::hasTable('crm_quote_lines')) {
            return collect();
        }

        return DB::table('crm_quote_lines')->where('quote_id', $quoteId)->orderBy('sort_order')->orderBy('id')->get()
            ->map(function ($l) {
                $service = trim((string) $l->service);
                $text = trim((string) $l->description);
                // the description names the work; the service is only its heading
                [$name, $details] = $text === '' ? [$service, ''] : (mb_strlen($text) <= 120 && !str_contains($text, "\n") ? [$text, ''] : [$service ?: mb_substr($text, 0, 120), $text]);

                return (object) ['id' => null, 'item_id' => null, 'name' => $name, 'description' => $details, 'sac' => $l->sac, 'unit' => $l->unit,
                    'qty' => (float) $l->qty, 'rate' => (float) $l->rate, 'gst' => 18.0, 'billed' => 0, 'in_draft' => 0, 'left' => (float) $l->qty];
            })->filter(fn ($l) => $l->name !== '')->values();
    }

    /**
     * The form's rows, cleaned. Rows keep their id, so invoices stay linked; a billed row cannot go, nor drop below what is billed.
     *
     * @return array{0: array, 1: ?string} rows, the problem
     */
    public static function validate(array $in, ?int $poId): array
    {
        $num = fn ($v) => ($v = str_replace(',', '', trim((string) $v))) === '' ? 0.0 : (is_numeric($v) ? (float) $v : null);
        $have = $poId ? self::of($poId)->keyBy('id') : collect();
        $rows = [];
        $n = 0;

        foreach (array_values($in) as $r) {
            $r = (array) $r;
            $name = mb_substr(trim((string) ($r['name'] ?? '')), 0, 190);
            $id = (int) ($r['id'] ?? 0);
            $id = $have->has($id) ? $id : null;
            if ($name === '' && !$id && trim((string) ($r['rate'] ?? '')) === '') {
                continue;   // an empty row
            }
            $n++;
            $qty = $num($r['qty'] ?? '');
            $rate = $num($r['rate'] ?? '');
            $sac = strtoupper(trim((string) ($r['sac'] ?? '')));
            $gst = (float) ($r['gst'] ?? 18);

            if ($name === '') {
                return [[], 'PO line ' . $n . ' needs a name.'];
            }
            if ($qty === null || $qty <= 0 || $rate === null || $rate < 0) {
                return [[], 'PO line ' . $n . ' needs a quantity and a rate.'];
            }
            if ($sac !== '' && !preg_match('/^\d{4,8}$/', $sac)) {
                return [[], 'PO line ' . $n . ': the HSN / SAC code is 4 to 8 digits.'];
            }
            if ($id && round($qty, 3) < $have[$id]->billed) {
                return [[], 'PO line ' . $n . ': ' . self::qty($have[$id]->billed) . ' is already billed, so the quantity cannot be less.'];
            }

            $rows[] = ['id' => $id, 'item_id' => (int) ($r['item_id'] ?? 0) ?: null, 'name' => $name, 'description' => mb_substr(trim((string) ($r['description'] ?? '')), 0, 2000) ?: null,
                'sac' => $sac ?: null, 'unit' => mb_substr(trim((string) ($r['unit'] ?? '')), 0, 20) ?: null, 'qty' => round($qty, 3), 'rate' => round($rate, 2),
                'gst' => in_array($gst, [0.0, 5.0, 12.0, 18.0, 28.0], true) ? $gst : 18.0, 'amount' => round($qty * $rate, 2)];
        }

        $gone = $have->whereNotIn('id', array_filter(array_column($rows, 'id')))->first(fn ($h) => $h->billed > 0);

        return $gone ? [[], '"' . $gone->name . '" is already billed on an invoice, so it cannot be taken off the PO.'] : [$rows, null];
    }

    public static function save(int $poId, array $rows): void
    {
        $have = DB::table('crm_po_items')->where('po_id', $poId)->get()->keyBy('id');
        $text = fn ($r) => $r->name . ' ' . self::qty($r->qty) . ($r->unit ? ' ' . $r->unit : '') . ' @ ' . self::qty($r->rate);
        $before = $have->sortBy('sort_order')->map($text)->implode('; ');
        $kept = [];

        foreach ($rows as $i => $r) {
            $id = $r['id'];
            unset($r['id']);
            $r += ['sort_order' => $i + 1, 'updated_at' => now()];
            if ($id && $have->has($id)) {
                DB::table('crm_po_items')->where('id', $id)->update($r);
                $kept[] = $id;
            } else {
                $kept[] = DB::table('crm_po_items')->insertGetId($r + ['po_id' => $poId, 'created_at' => now()]);
            }
        }

        $gone = $have->keys()->diff($kept)->all();
        if ($gone) {   // only lines no issued invoice bills get here: drafts keep the line, without the link
            DB::table('invoice_items')->whereIn('po_item_id', $gone)->update(['po_item_id' => null]);
            DB::table('crm_po_items')->whereIn('id', $gone)->delete();
        }

        $after = DB::table('crm_po_items')->where('po_id', $poId)->orderBy('sort_order')->get()->map($text)->implode('; ');
        if ($before !== $after) {
            Audit::changes('po', $poId, ['lines' => mb_substr($before, 0, 1000)], ['lines' => mb_substr($after, 0, 1000)], ['lines']);
        }
    }
}
