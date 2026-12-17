<?php

namespace AppModules\Finance\Services;

use Illuminate\Support\Facades\DB;

/**
 * One invoice can bill several projects (a project on each line; a line without one belongs to the invoice's project).
 * Each project's part of an invoice = its lines' taxable value out of all of them. Receipts follow the same parts, unless the
 * person recording the payment split it by hand (payments.allocation). Everything here is in rupees unless it says otherwise.
 */
class ProjectShares
{
    /** @return array<int, array<int, float>> invoice id => [project id (0 = none) => part of 1] */
    public static function parts(array $invoiceIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($invoiceIds)), 500) as $ids) {
            $rows = DB::table('invoices as i')->leftJoin('invoice_items as it', fn ($j) => $j->on('it.invoice_id', '=', 'i.id')->where('it.type', 'item'))
                ->whereIn('i.id', $ids)->groupBy('i.id', 'p')->selectRaw('i.id, COALESCE(it.project_id, i.project_id, 0) as p, sum(COALESCE(it.amount, 0)) as v')->get()->groupBy('id');
            foreach ($rows as $id => $lines) {
                $all = (float) $lines->sum('v');
                foreach ($lines as $l) {
                    $out[$id][(int) $l->p] = $all > 0 ? (float) $l->v / $all : 1 / $lines->count();
                }
            }
        }

        return $out;
    }

    /** Issued invoices with a line (or the whole) on the project. @return \Illuminate\Support\Collection rows with ->part */
    public static function invoices(int $projectId, array $statuses = ['unpaid', 'partial', 'paid'])
    {
        $rows = DB::table('invoices')->whereIn('status', $statuses)->where(fn ($q) => self::on($q, [$projectId]))->orderBy('issue_date')->orderBy('id')
            ->get(['id', 'invoice_number', 'status', 'issue_date', 'due_date', 'sub_total', 'total', 'due_amount', 'currency_code', 'exchange_rate', 'project_id', 'invoice_kind']);
        $parts = self::parts($rows->pluck('id')->all());

        return $rows->each(fn ($i) => $i->part = $parts[$i->id][$projectId] ?? 0.0)->filter(fn ($i) => $i->part > 0)->values();
    }

    /** Where for a query on invoices: the invoice, or one of its lines, is on one of these projects. */
    public static function on($query, array $projectIds, string $alias = 'invoices')
    {
        return $query->whereIn($alias . '.project_id', $projectIds ?: [0])
            ->orWhereExists(fn ($q) => $q->from('invoice_items as pit')->whereColumn('pit.invoice_id', $alias . '.id')->whereIn('pit.project_id', $projectIds ?: [0])->selectRaw('1'));
    }

    /** What a receipt settles for the project, in the invoice's currency. */
    private static function settled(object $payment, int $projectId, float $part): float
    {
        $split = json_decode((string) ($payment->allocation ?? ''), true);

        return $split ? (float) ($split[$projectId] ?? 0) : round(((float) $payment->amount + (float) $payment->tds_amount + (float) $payment->bank_charges) * $part, 2);
    }

    /** Invoiced (before tax and with it), received and still owed on the project, in rupees. */
    public static function money(int $projectId): array
    {
        $out = ['invoices' => 0, 'before_tax' => 0.0, 'invoiced' => 0.0, 'received' => 0.0, 'outstanding' => 0.0, 'overdue' => 0.0];
        $rows = self::invoices($projectId);
        $payments = DB::table('payments')->whereIn('invoice_id', $rows->pluck('id')->all() ?: [0])->where('status', 'complete')->get()->groupBy('invoice_id');
        foreach ($rows as $i) {
            $rate = (float) $i->exchange_rate ?: 1;
            $billed = Receivables::balance($i)['billed'] * $i->part;
            $settled = ($payments[$i->id] ?? collect())->sum(fn ($p) => self::settled($p, $projectId, $i->part));
            $left = max(0, round($billed - $settled, 2));
            $out['invoices']++;
            $out['before_tax'] += (float) $i->sub_total * $i->part * $rate;
            $out['invoiced'] += $billed * $rate;
            $out['received'] += $settled * $rate;
            $out['outstanding'] += $left * $rate;
            $out['overdue'] += $i->due_date && substr((string) $i->due_date, 0, 10) < now()->toDateString() ? $left * $rate : 0;
        }

        return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $out);
    }

    /** @return \Illuminate\Support\Collection "2026-12" => rupees billed on the project */
    public static function billedByMonth(int $projectId)
    {
        return self::invoices($projectId)->groupBy(fn ($i) => substr((string) $i->issue_date, 0, 7))
            ->map(fn ($g) => round($g->sum(fn ($i) => (float) $i->total * $i->part * ((float) $i->exchange_rate ?: 1)), 2));
    }

    /** @return \Illuminate\Support\Collection "2026-12" => rupees received on the project */
    public static function receivedByMonth(int $projectId)
    {
        $rows = self::invoices($projectId)->keyBy('id');
        $payments = DB::table('payments')->where('status', 'complete')
            ->where(fn ($q) => $q->whereIn('invoice_id', $rows->keys()->all() ?: [0])->orWhere(fn ($w) => $w->whereNull('invoice_id')->where('project_id', $projectId)))->get();

        return $payments->groupBy(fn ($p) => substr((string) $p->paid_on, 0, 7))->map(fn ($g) => round($g->sum(function ($p) use ($rows, $projectId) {
            $whole = (float) $p->amount + (float) $p->tds_amount + (float) $p->bank_charges;
            $part = isset($rows[$p->invoice_id]) ? ($whole > 0 ? self::settled($p, $projectId, $rows[$p->invoice_id]->part) / $whole : 0) : 1;

            return (float) $p->amount * $part * ((float) $p->exchange_rate ?: 1);
        }), 2));
    }
}
