<?php

namespace AppModules\Finance\Services;

use AppModules\Crm\Services\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Who changed an invoice's status, amounts and tax, and when (SRS 6.4). Kept in the sales audit trail (crm_audits);
 * where that module is not installed nothing is written and nothing is shown.
 */
class InvoiceTrail
{
    public const WATCH = ['status', 'issue_date', 'due_date', 'client_id', 'project_id', 'place_of_supply', 'supply_type', 'currency_code', 'exchange_rate',
        'sub_total', 'other_charges', 'cgst', 'sgst', 'igst', 'total', 'irn'];

    public const LABELS = ['status' => 'Status', 'issue_date' => 'Invoice date', 'due_date' => 'Due date', 'client_id' => 'Client', 'project_id' => 'Project',
        'place_of_supply' => 'Place of supply', 'supply_type' => 'Supply', 'currency_code' => 'Currency', 'exchange_rate' => 'Exchange rate', 'sub_total' => 'Value before tax',
        'other_charges' => 'Other charges', 'cgst' => 'CGST', 'sgst' => 'SGST', 'igst' => 'IGST', 'total' => 'Total', 'irn' => 'IRN'];

    public const EVENTS = ['invoice_created' => 'Draft made', 'invoice_issued' => 'Issued', 'invoice_cancelled' => 'Cancelled', 'invoice_imported' => 'Brought in from the old register', 'irn_generated' => 'IRN received', 'irn_cancelled' => 'IRN cancelled'];

    private const MONEY = ['sub_total', 'other_charges', 'cgst', 'sgst', 'igst', 'total'];

    public static function on(): bool
    {
        return class_exists(Audit::class) && company();
    }

    public static function row(int $id): ?object
    {
        return self::on() ? DB::table('invoices')->where('id', $id)->first() : null;
    }

    /** After a save: the changed fields against $before, and the event if there is one. Never stops the save itself. */
    public static function changed(int $id, ?object $before, ?string $event = null, ?string $note = null): void
    {
        rescue(function () use ($id, $before, $event, $note) {
            if (!self::on() || !($after = self::row($id))) {
                return;
            }
            if ($before) {
                Audit::changes('invoice', $id, self::plain($before), self::plain($after), self::WATCH);
            }
            if ($event) {
                Audit::event('invoice', $id, $event, $note ?? ($after->status === 'draft' ? '' : $after->invoice_number . ' · ') . ($after->currency_code ?? 'INR') . ' ' . ($after->currency_code === 'INR' || !$after->currency_code ? GstInvoice::money($after->total) : number_format((float) $after->total, 2)));
            }
        });
    }

    /** For the invoice page: [when, who, what, from, to, note], newest first. */
    public static function of(int $id): \Illuminate\Support\Collection
    {
        if (!self::on()) {
            return collect();
        }
        $rows = Audit::history('invoice', $id);
        $people = DB::table('users as u')->leftJoin('client_details as cd', 'cd.user_id', '=', 'u.id')->whereIn('u.id', self::ids($rows, 'client_id'))->selectRaw("u.id, COALESCE(NULLIF(cd.company_name, ''), u.name) as name")->pluck('name', 'id');
        $projects = DB::table('projects')->whereIn('id', self::ids($rows, 'project_id'))->pluck('project_name', 'id');
        $status = ['draft' => 'Draft', 'unpaid' => 'Unpaid', 'partial' => 'Partly paid', 'paid' => 'Paid', 'canceled' => 'Cancelled'];
        $show = fn ($field, $v) => match (true) {
            $v === null || $v === '' => '--',
            in_array($field, self::MONEY, true) => GstInvoice::money($v),
            $field === 'client_id' => $people[$v] ?? '#' . $v,
            $field === 'project_id' => $projects[$v] ?? '#' . $v,
            $field === 'place_of_supply' => GstInvoice::STATES[$v] ?? $v,
            $field === 'status' => __t($status[$v] ?? $v),
            str_ends_with($field, '_date') => \Carbon\Carbon::parse($v)->format(company()->date_format),
            default => $v,
        };

        return $rows->map(fn ($r) => (object) ['when' => $r->created_at, 'who' => $r->user_name, 'event' => self::EVENTS[$r->field] ?? null, 'what' => self::LABELS[$r->field] ?? $r->field,
            'from' => $show($r->field, $r->old_value), 'to' => $show($r->field, $r->new_value), 'note' => $r->note]);
    }

    private static function ids($rows, string $field): array
    {
        return $rows->where('field', $field)->flatMap(fn ($r) => [$r->old_value, $r->new_value])->filter()->unique()->all();
    }

    private static function plain(object $row): array
    {
        $row = (array) $row;
        foreach (['issue_date', 'due_date'] as $f) {
            $row[$f] = substr((string) ($row[$f] ?? ''), 0, 10);
        }
        foreach (array_merge(self::MONEY, ['exchange_rate']) as $f) {
            $row[$f] = isset($row[$f]) ? (float) $row[$f] : null;
        }

        return $row;
    }
}
