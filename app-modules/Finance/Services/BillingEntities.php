<?php

namespace AppModules\Finance\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing companies besides the main one (2026-12-17): who raises an invoice. Null = the main company (Invoice settings).
 * Each has its own number series (its prefix), so two companies never share an invoice number.
 */
class BillingEntities
{
    public static function ready(): bool
    {
        return Schema::hasTable('finance_billing_entities');
    }

    public static function all(bool $activeOnly = true): \Illuminate\Support\Collection
    {
        return self::ready() ? DB::table('finance_billing_entities')->where('company_id', company()->id)->when($activeOnly, fn ($q) => $q->where('active', 1))->orderBy('name')->get() : collect();
    }

    public static function find(?int $id): ?object
    {
        return $id && self::ready() ? DB::table('finance_billing_entities')->where('company_id', company()->id)->where('id', $id)->first() : null;
    }

    /** The main settings with this company's own details in place. */
    public static function overlay(object $s, ?object $e): object
    {
        if (!$e) {
            return $s;
        }

        return (object) (array_merge((array) $s, array_filter([
            'entity_id' => (int) $e->id, 'company' => $e->name, 'address' => (string) $e->address, 'phone' => (string) $e->phone, 'email' => (string) $e->email,
            'gstin' => strtoupper(trim((string) $e->gstin)), 'state_code' => $e->state_code, 'prefix' => $e->prefix, 'digits' => max(1, min(6, (int) $e->digits)),
            'bank' => (string) $e->bank, 'bank_foreign' => (string) $e->bank_foreign, 'lut' => trim((string) $e->lut_number), 'lut_until' => $e->lut_valid_until,
            'signatory' => (string) $e->signatory, 'terms' => $e->terms !== null && $e->terms !== '' ? $e->terms : $s->terms,
        ], fn ($v) => $v !== null)));
    }

    /** @return array{0: array, 1: array<string, string>} values, errors */
    public static function validate(array $in, ?int $id): array
    {
        $t = fn ($k, $len = 191) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $len);
        $v = ['name' => $t('name'), 'address' => $t('address', 2000) ?: null, 'phone' => $t('phone', 60) ?: null, 'email' => $t('email') ?: null,
            'gstin' => strtoupper(preg_replace('/\s+/', '', $t('gstin', 20))) ?: null, 'state_code' => $t('state_code', 2),
            'prefix' => strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $t('prefix', 12))), 'digits' => max(1, min(6, (int) ($in['digits'] ?? 3) ?: 3)),
            'bank' => $t('bank', 2000) ?: null, 'bank_foreign' => $t('bank_foreign', 2000) ?: null, 'lut_number' => $t('lut', 60) ?: null,
            'lut_valid_until' => Receivables::date($in['lut_until'] ?? null), 'signatory' => $t('signatory', 120) ?: null, 'terms' => $t('terms', 4000) ?: null,
            'active' => !empty($in['active']) || $id === null ? 1 : 0];
        $e = [];
        if ($v['name'] === '') {
            $e['name'] = 'Give the company name as it is registered.';
        }
        if (!isset(GstInvoice::STATES[$v['state_code']])) {
            $e['state_code'] = 'Choose the state it is registered in.';
        }
        if ($v['gstin'] && !preg_match(GstInvoice::GSTIN, $v['gstin'])) {
            $e['gstin'] = 'The GSTIN is not valid (15 characters, e.g. 37AAACA1234A1Z5).';
        } elseif ($v['gstin'] && substr($v['gstin'], 0, 2) !== $v['state_code']) {
            $e['gstin'] = 'The GSTIN starts with ' . substr($v['gstin'], 0, 2) . ', which is not the state chosen.';
        }
        $main = GstInvoice::settings();
        $taken = self::all(false)->where('id', '!=', $id)->pluck('prefix')->map(fn ($p) => strtoupper($p))->push(strtoupper($main->prefix))->all();
        if ($v['prefix'] === '') {
            $e['prefix'] = 'Give its invoice number prefix, e.g. ACPL-SUK.';
        } elseif (in_array($v['prefix'], $taken, true)) {
            $e['prefix'] = 'This prefix is used by another billing company: each needs its own number series.';
        } elseif (strlen($v['prefix'] . '/26-27/' . str_repeat('9', $v['digits'])) > 16) {
            $e['prefix'] = 'With that prefix the number would be longer than the 16 characters GST allows.';
        }

        return [$v, $e];
    }
}
