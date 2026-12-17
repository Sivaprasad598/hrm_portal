<?php

namespace AppModules\Finance\Services;

use AppModules\CrmPurchaseOrders\Services\PoItems;
use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An invoice against the client's purchase order (Sales -> Purchase Orders): the PO it bills (invoices.crm_po_id) and, per
 * line, the PO line it bills (invoice_items.po_item_id), so ordered / billed / left can be followed on both sides.
 * To issue: the PO is the same client's, verified by Finance, open, and no line bills more than is left. A draft only needs
 * the right client. A PO in another currency: an invoice in that currency takes its rates as they are, one in rupees at the PO's rate.
 * Everything here is quiet when the Purchase Orders module is not there.
 */
class InvoicePo
{
    public static function ready(): bool
    {
        return class_exists(PoItems::class) && PoItems::ready();
    }

    private static function po(int $id): ?object
    {
        return $id && self::ready() ? DB::table('crm_purchase_orders as p')->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')
            ->where('p.company_id', company()->id)->whereNull('p.deleted_at')->where('p.id', $id)->first(['p.*', 'cd.company_name as client_name']) : null;
    }

    /** POs to choose from: open ones not refused by Finance (and the one already attached). */
    public static function options(?int $current = null): array
    {
        if (!self::ready()) {
            return [];
        }

        return DB::table('crm_purchase_orders as p')->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')
            ->where('p.company_id', company()->id)->whereNull('p.deleted_at')
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNotIn('p.status', ['closed', 'cancelled'])->where('p.verification', '!=', 'rejected'))->orWhere('p.id', (int) $current))
            ->orderByDesc('p.po_date')->orderByDesc('p.id')->limit(1000)
            ->get(['p.id', 'p.number', 'p.client_po_number', 'p.client_id', 'p.verification', 'cd.company_name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'client' => (int) $p->client_id, 'label' => $p->client_po_number . ' · ' . $p->number,
                'sub' => implode(' · ', array_filter([(string) $p->company_name, $p->verification === 'verified' ? '' : __('not verified yet')]))])->all();
    }

    /** The PO for the form: what it is worth, what is billed and its lines with what is left. $except = the invoice being edited. */
    public static function details(int $poId, ?int $except = null): ?array
    {
        $p = self::po($poId);
        if (!$p) {
            return null;
        }

        $factor = $p->currency === 'INR' || !$p->currency ? 1.0 : (float) ($p->exchange_rate ?: 1);
        $value = PurchaseOrders::inr($p);
        $billed = PurchaseOrders::invoiced($p);
        $projects = PurchaseOrders::projects($poId);

        return [
            'id' => (int) $p->id, 'number' => $p->number, 'client_po_number' => $p->client_po_number, 'client_id' => (int) $p->client_id, 'client' => (string) $p->client_name,
            'verified' => $p->verification === 'verified', 'reference' => $p->client_po_number . ($p->po_date ? ' dated ' . Carbon::parse($p->po_date)->format('d-m-Y') : ''),
            'value' => $value, 'billed' => $billed, 'left' => round(max(0, $value - $billed), 2),
            'currency' => $factor === 1.0 ? null : $p->currency . ' 1 = ₹' . PoItems::qty($factor),
            'currency_code' => InvoiceKinds::code((string) $p->currency), 'factor' => $factor, 'payment_terms' => (string) $p->payment_terms, 'sac' => GstRates::sacOfPo((int) $p->id),
            'milestones' => PurchaseOrders::milestonesWithInvoiced($p)->map(fn ($m) => ['id' => (int) $m->id, 'name' => $m->name, 'percent' => (float) $m->percent,
                'amount' => (float) $m->amount, 'state' => $m->state])->values()->all(),
            'project_id' => $projects->count() === 1 ? (int) $projects->first()->id : null,
            'items' => PoItems::of($poId, $except)->map(fn ($i) => ['id' => (int) $i->id, 'item_id' => $i->item_id ? (int) $i->item_id : null, 'name' => $i->name,
                'description' => (string) $i->description, 'hsn' => (string) $i->sac, 'unit' => (string) $i->unit, 'rate' => round((float) $i->rate * $factor, 2), 'own_rate' => (float) $i->rate,
                'gst' => (float) $i->gst, 'qty' => (float) $i->qty, 'billed' => $i->billed, 'in_draft' => $i->in_draft, 'left' => $i->left])->values()->all(),
        ];
    }

    /** A new invoice opened from a PO: its reference, project and the lines still to bill. */
    public static function prefill(int $poId): array
    {
        $d = self::details($poId);
        if (!$d) {
            return [];
        }

        $foreign = $d['currency_code'] !== 'INR';

        return ($foreign ? ['invoice_kind' => 'export_lut', 'currency' => $d['currency_code'], 'exchange_rate' => $d['factor']] : [])
            + ['payment_terms' => isset(InvoiceKinds::TERMS[$d['payment_terms']]) ? $d['payment_terms'] : null]
            + ['crm_po_id' => $d['id'], 'po' => mb_substr($d['reference'], 0, 80), 'client_id' => $d['client_id'], 'project_id' => $d['project_id'],
            'lines' => collect($d['items'])->where('left', '>', 0)->map(fn ($i) => ['name' => $i['name'], 'description' => $i['description'], 'hsn' => $i['hsn'],
                'unit' => $i['unit'], 'qty' => $i['left'], 'rate' => $foreign ? $i['own_rate'] : $i['rate'], 'gst' => $foreign ? 0 : $i['gst'], 'item_id' => $i['item_id'], 'po_item_id' => $i['id']])->values()->all()];
    }

    /** The line for a payment milestone not billed yet, in the invoice's currency; null when it is billed. */
    public static function milestoneLine(int $poId, int $milestoneId): ?array
    {
        $d = self::details($poId);
        $m = collect($d['milestones'] ?? [])->firstWhere('id', $milestoneId);
        if (!$m || $m['state'] === 'invoiced') {
            return null;
        }

        return ['name' => $m['name'], 'description' => 'Milestone ' . rtrim(rtrim(number_format($m['percent'], 2), '0'), '.') . '% of PO ' . $d['client_po_number'], 'hsn' => $d['sac'], 'unit' => 'Job', 'qty' => 1,
            'rate' => $m['amount'], 'gst' => $d['currency_code'] === 'INR' ? 18 : 0];
    }

    /** Put the links right on a computed invoice: no PO = no PO lines; a line of another PO loses its link. */
    public static function tidy(array &$c): void
    {
        $po = self::po((int) ($c['crm_po_id'] ?? 0));
        $c['crm_po_id'] = $po ? (int) $po->id : null;
        $of = $po ? DB::table('crm_po_items')->where('po_id', $po->id)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $items = Items::ready() ? DB::table('finance_items')->where('company_id', company()->id)
            ->whereIn('id', array_filter(array_column($c['lines'], 'item_id')) ?: [0])->pluck('id')->map(fn ($v) => (int) $v)->all() : [];

        foreach ($c['lines'] as $i => $l) {
            $c['lines'][$i]['po_item_id'] = in_array((int) ($l['po_item_id'] ?? 0), $of, true) ? (int) $l['po_item_id'] : null;
            $c['lines'][$i]['item_id'] = in_array((int) ($l['item_id'] ?? 0), $items, true) ? (int) $l['item_id'] : null;
        }
    }

    /** Why the invoice cannot be saved / issued against its PO (empty = it can). Call after tidy(). */
    public static function problems(array $c, ?int $clientId, ?int $projectId, bool $issuing, ?int $invoiceId = null): array
    {
        $po = self::po((int) ($c['crm_po_id'] ?? 0));
        if (!$po) {
            return [];
        }
        if ((int) $po->client_id !== (int) $clientId) {
            return ['PO ' . $po->client_po_number . ' is from another client. Choose the client\'s own PO, or none.'];
        }
        if (!$issuing) {
            return [];
        }

        $p = [];
        if (in_array($po->status, ['cancelled', 'closed'], true)) {
            $p[] = 'PO ' . $po->client_po_number . ' is closed or cancelled, so it cannot be billed.';
        } elseif ($po->verification !== 'verified') {
            $p[] = 'PO ' . $po->client_po_number . ' is not verified by Finance yet. Verify it first, or save this as a draft.';
        }
        $funds = DB::table('crm_po_projects')->where('po_id', $po->id)->pluck('project_id')->map(fn ($v) => (int) $v)->all();
        foreach (array_unique(array_filter(array_merge([(int) $projectId], array_map('intval', array_column($c['lines'], 'project_id'))))) as $onProject) {
            if ($funds && !in_array($onProject, $funds, true)) {
                $p[] = 'The project chosen is not one this PO pays for.';
                break;
            }
        }
        if (!empty($c['crm_milestone_id']) && $c['title'] !== 'Proforma Invoice' && ($other = DB::table('invoices')->where('crm_milestone_id', $c['crm_milestone_id'])
            ->whereNotIn('status', ['draft', 'canceled'])->where('id', '!=', (int) $invoiceId)->where('details', 'not like', '%"title":"Proforma Invoice"%')->value('invoice_number'))) {
            $p[] = 'That milestone of the PO is billed already on ' . $other . '.';
        }

        $asked = [];
        foreach ($c['lines'] as $l) {
            if ($l['po_item_id']) {
                $asked[$l['po_item_id']] = round(($asked[$l['po_item_id']] ?? 0) + $l['qty'], 3);
            }
        }
        // a proforma asks for money, it does not bill: the tax invoice after it does
        if ($asked && $c['title'] !== 'Proforma Invoice') {
            foreach (PoItems::of((int) $po->id, $invoiceId)->whereIn('id', array_keys($asked)) as $i) {
                if ($asked[$i->id] > $i->left + 0.0005) {
                    $p[] = '"' . $i->name . '": only ' . PoItems::qty($i->left) . ' left on the PO (' . PoItems::qty($i->qty) . ' ordered, ' . PoItems::qty($i->billed) . ' billed).';
                }
            }
        }

        return $p;
    }

    /** Two people billing the same PO at once wait for each other. Inside a transaction. */
    public static function lock(array $c): void
    {
        if (!empty($c['crm_po_id']) && self::ready()) {
            DB::table('crm_purchase_orders')->where('id', $c['crm_po_id'])->lockForUpdate()->first(['id']);
        }
    }

    /** The invoice row's column. */
    public static function column(array $c): array
    {
        return self::ready() ? ['crm_po_id' => $c['crm_po_id'] ?? null] : [];
    }

    /** An invoice line's columns. */
    public static function lineColumns(array $l): array
    {
        return Items::ready() ? ['item_id' => $l['item_id'] ?? null, 'po_item_id' => $l['po_item_id'] ?? null] : [];
    }

    /** For the invoice's page: its PO and, per PO line it bills, ordered / here / billed in all / left. */
    public static function forInvoice(object $invoice): ?array
    {
        $po = self::po((int) ($invoice->crm_po_id ?? 0));
        if (!$po) {
            return null;
        }
        $here = DB::table('invoice_items')->where('invoice_id', $invoice->id)->whereNotNull('po_item_id')->groupBy('po_item_id')
            ->selectRaw('po_item_id, sum(quantity) as q')->pluck('q', 'po_item_id');

        return ['po' => $po, 'value' => PurchaseOrders::inr($po), 'billed' => PurchaseOrders::invoiced($po),
            'lines' => PoItems::of((int) $po->id)->whereIn('id', $here->keys())->each(fn ($i) => $i->here = (float) $here[$i->id])->values()];
    }
}
