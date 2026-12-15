<?php

namespace AppModules\Finance\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The saved items / services (finance_items) an invoice line or a PO line is picked from: name, details, HSN / SAC, unit,
 * rate and GST. Picking one copies its values into the line; changing the item later does not change old lines.
 */
class Items
{
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('finance_items');
    }

    /** For the dropdown: the active ones, as the line's fields. */
    public static function choices(): array
    {
        if (!self::ready()) {
            return [];
        }

        return DB::table('finance_items')->where('company_id', company()->id)->where('is_active', 1)->orderBy('name')->limit(1000)->get()
            ->map(fn ($i) => self::shape($i))->all();
    }

    public static function shape(object $i): array
    {
        return ['id' => (int) $i->id, 'name' => $i->name, 'description' => (string) $i->description, 'hsn' => (string) $i->hsn,
            'unit' => (string) $i->unit, 'rate' => (float) $i->rate, 'gst' => (float) $i->gst];
    }

    /** The list, with how many invoice and PO lines use each. */
    public static function all(): Collection
    {
        $rows = DB::table('finance_items')->where('company_id', company()->id)->orderByDesc('is_active')->orderBy('name')->get();
        $used = [];
        foreach (['invoice_items', 'crm_po_items'] as $table) {
            if (Schema::hasTable($table)) {
                foreach (DB::table($table)->whereNotNull('item_id')->groupBy('item_id')->selectRaw('item_id, count(*) as n')->pluck('n', 'item_id') as $id => $n) {
                    $used[$id] = ($used[$id] ?? 0) + (int) $n;
                }
            }
        }

        return $rows->each(fn ($r) => $r->used = $used[$r->id] ?? 0);
    }

    public static function find(int $id): ?object
    {
        return DB::table('finance_items')->where('company_id', company()->id)->where('id', $id)->first();
    }

    /** @return array{0: array, 1: string[]} clean values, problems */
    public static function validate(array $in, ?int $id): array
    {
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $v = [
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 190),
            'description' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 1000) ?: null,
            'hsn' => strtoupper(trim((string) ($in['hsn'] ?? ''))) ?: null,
            'unit' => mb_substr(trim((string) ($in['unit'] ?? '')), 0, 20) ?: null,
            'rate' => round($num($in['rate'] ?? 0), 2),
            'gst' => in_array($num($in['gst'] ?? 18), array_map('floatval', GstInvoice::RATES), true) ? $num($in['gst'] ?? 18) : 18.0,
        ];
        $p = [];
        if ($v['name'] === '') {
            $p[] = 'Give the item a name.';
        } elseif (DB::table('finance_items')->where('company_id', company()->id)->where('name', $v['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            $p[] = 'There is an item with that name already.';
        }
        if ($v['hsn'] && !preg_match('/^\d{4,8}$/', $v['hsn'])) {
            $p[] = 'The HSN / SAC code is 4 to 8 digits.';
        }
        if ($v['rate'] < 0) {
            $p[] = 'The rate cannot be below zero.';
        }

        return [$v, $p];
    }

    public static function save(array $v, ?int $id): int
    {
        $v += ['updated_by' => user()->id, 'updated_at' => now()];
        if ($id) {
            DB::table('finance_items')->where('company_id', company()->id)->where('id', $id)->update($v);

            return $id;
        }

        return (int) DB::table('finance_items')->insertGetId($v + ['company_id' => company()->id, 'is_active' => 1, 'created_by' => user()->id, 'created_at' => now()]);
    }
}
