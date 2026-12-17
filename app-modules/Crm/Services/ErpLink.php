<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The link to the company's ERP / accounting system (SRS 6.5), 2026-12-17. No particular ERP is assumed:
 *  Out: every 5 minutes, accounts, purchase orders, projects and issued invoices changed since the last run are POSTed as
 *       JSON to the ERP's address, signed (X-Signature: sha256 HMAC of the body with the shared secret). Off until switched on.
 *  In:  the ERP posts payments received (against an invoice number) and project costs (against a project number) to
 *       /api/erp/v1/payments and /api/erp/v1/costs with its bearer token. See ErpController.
 */
class ErpLink
{
    public const KINDS = ['account', 'po', 'project', 'invoice'];

    public static function on(int $cid): bool
    {
        return CrmSettings::get('erp.out', '0', $cid) === '1' && CrmSettings::get('erp.url', '', $cid) !== '' && CrmSettings::get('erp.secret', '', $cid) !== '';
    }

    /** @return array{sent: int, failed: int} */
    public static function push(int $cid): array
    {
        $n = ['sent' => 0, 'failed' => 0];
        if (!self::on($cid)) {
            return $n;
        }
        $url = (string) CrmSettings::get('erp.url', '', $cid);
        $secret = Crypt::decryptString((string) CrmSettings::get('erp.secret', '', $cid));
        foreach (self::KINDS as $kind) {
            $since = CrmSettings::get('erp.cursor.' . $kind, null, $cid) ?: '2000-01-01 00:00:00';
            $until = now()->subSeconds(5)->toDateTimeString();
            $failedAt = null;
            foreach (self::changed($cid, $kind, $since, $until) as [$ref, $changedAt, $payload]) {
                $body = json_encode(['event' => $kind . '.changed', 'sent_at' => now()->toIso8601String(), 'data' => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                try {
                    $res = Http::timeout(20)->withHeaders(['X-Event' => $kind . '.changed', 'X-Signature' => 'sha256=' . hash_hmac('sha256', $body, $secret)])
                        ->withBody($body, 'application/json')->post($url);
                    $ok = $res->successful();
                    $note = $ok ? null : 'HTTP ' . $res->status();
                } catch (\Throwable $e) {
                    [$ok, $note] = [false, mb_substr($e->getMessage(), 0, 200)];
                }
                DB::table('crm_erp_log')->insert(['company_id' => $cid, 'direction' => 'out', 'event' => $kind . '.changed', 'ref' => $ref, 'ok' => $ok, 'note' => $note, 'created_at' => now()]);
                if (!$ok) {
                    $n['failed']++;
                    $failedAt = $changedAt;   // the cursor stops before it: it is sent again next time
                    break;
                }
                $n['sent']++;
            }
            CrmSettings::put(['erp.cursor.' . $kind => $failedAt ? Carbon::parse($failedAt)->subSecond()->toDateTimeString() : $until], $cid);
        }

        return $n;
    }

    /** [reference, changed at, data] of what changed in the window, oldest first. */
    private static function changed(int $cid, string $kind, string $since, string $until): \Generator
    {
        $win = fn ($q, $col) => $q->where($col, '>', $since)->where($col, '<=', $until)->orderBy($col)->limit(200);
        if ($kind === 'account') {
            foreach ($win(DB::table('client_details as cd')->join('users as u', 'u.id', '=', 'cd.user_id')->where('cd.company_id', $cid), 'cd.updated_at')
                ->get(['cd.user_id', 'cd.client_code', 'cd.company_name', 'cd.gst_number', 'cd.state_code', 'cd.address', 'cd.city', 'cd.state', 'cd.postal_code', 'cd.default_currency',
                    'cd.default_payment_terms', 'u.email', 'u.mobile', 'cd.updated_at']) as $a) {
                yield [$a->client_code ?: '#' . $a->user_id, $a->updated_at, ['id' => (int) $a->user_id, 'client_code' => $a->client_code, 'name' => $a->company_name, 'gstin' => $a->gst_number,
                    'state_code' => $a->state_code, 'address' => trim(implode(', ', array_filter([$a->address, $a->city, $a->state, $a->postal_code]))), 'email' => $a->email, 'phone' => $a->mobile,
                    'currency' => $a->default_currency, 'payment_terms' => $a->default_payment_terms]];
            }
        } elseif ($kind === 'po' && Schema::hasTable('crm_purchase_orders')) {
            foreach ($win(DB::table('crm_purchase_orders as p')->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')->where('p.company_id', $cid)->whereNull('p.deleted_at'), 'p.updated_at')
                ->get(['p.*', 'cd.client_code']) as $p) {
                yield [$p->number, $p->updated_at, ['id' => (int) $p->id, 'number' => $p->number, 'client_po_number' => $p->client_po_number, 'client_code' => $p->client_code, 'po_date' => $p->po_date,
                    'value' => (float) $p->value, 'currency' => $p->currency, 'exchange_rate' => (float) $p->exchange_rate, 'payment_terms' => $p->payment_terms, 'verification' => $p->verification, 'status' => $p->status]];
            }
        } elseif ($kind === 'project') {
            foreach ($win(DB::table('projects as p')->leftJoin('client_details as cd', 'cd.user_id', '=', 'p.client_id')->where('p.company_id', $cid)->whereNull('p.deleted_at'), 'p.updated_at')
                ->get(['p.id', 'p.project_short_code', 'p.project_name', 'p.status', 'p.start_date', 'p.deadline', 'p.project_budget', 'cd.client_code', 'p.updated_at']) as $p) {
                yield [$p->project_short_code ?: '#' . $p->id, $p->updated_at, ['id' => (int) $p->id, 'number' => $p->project_short_code, 'name' => $p->project_name, 'client_code' => $p->client_code,
                    'status' => $p->status, 'start_date' => $p->start_date, 'due_date' => $p->deadline, 'budget' => (float) $p->project_budget]];
            }
        } elseif ($kind === 'invoice') {
            foreach ($win(DB::table('invoices as i')->leftJoin('client_details as cd', 'cd.user_id', '=', 'i.client_id')->where('i.company_id', $cid)->where('i.status', '!=', 'draft'), 'i.updated_at')
                ->get(['i.*', 'cd.client_code']) as $i) {
                yield [$i->invoice_number, $i->updated_at, ['id' => (int) $i->id, 'number' => $i->invoice_number, 'client_code' => $i->client_code, 'issue_date' => $i->issue_date, 'due_date' => $i->due_date,
                    'status' => $i->status, 'currency' => $i->currency_code ?? 'INR', 'sub_total' => (float) $i->sub_total, 'cgst' => (float) $i->cgst, 'sgst' => (float) $i->sgst, 'igst' => (float) $i->igst,
                    'total' => (float) $i->total, 'due_amount' => (float) $i->due_amount, 'place_of_supply' => $i->place_of_supply, 'irn' => $i->irn ?? null,
                    'lines' => DB::table('invoice_items')->where('invoice_id', $i->id)->where('type', 'item')->orderBy('field_order')->get(['item_name', 'hsn_sac_code', 'quantity', 'unit_price', 'amount', 'gst_rate', 'tax_amount'])
                        ->map(fn ($l) => (array) $l)->all()]];
            }
        }
    }

    /** The company a bearer token belongs to, or null. */
    public static function companyOf(?string $token): ?int
    {
        if (!$token || strlen($token) < 32) {
            return null;
        }
        foreach (DB::table('crm_settings')->where('key', 'erp.token')->get(['company_id', 'value']) as $row) {
            if ($row->value && hash_equals((string) $row->value, hash('sha256', $token))) {
                return (int) $row->company_id;
            }
        }

        return null;
    }

    /** A payment the ERP recorded. Returns the receipt number. */
    public static function payment(int $cid, array $in): string
    {
        $invoice = DB::table('invoices')->where('company_id', $cid)->where('invoice_number', (string) ($in['invoice_number'] ?? ''))->first();
        $amount = round((float) ($in['amount'] ?? 0), 2);
        $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 100);
        $date = \AppModules\Finance\Services\Receivables::date($in['paid_on'] ?? null);
        $mode = (string) ($in['mode'] ?? 'bank');
        $problem = match (true) {
            !$invoice => 'No invoice with that number.',
            !in_array($invoice->status, ['unpaid', 'partial'], true) => 'The invoice is ' . $invoice->status . '.',
            $amount <= 0 => 'Give the amount.',
            !$date || $date > now()->toDateString() => 'Give the date it came in (not in the future).',
            $ref === '' => 'Give the UTR / transaction ID.',
            DB::table('payments')->where('company_id', $cid)->where('status', 'complete')->where('reference', $ref)->exists() => 'That UTR is already recorded.',
            $amount > \AppModules\Finance\Services\Receivables::balance($invoice)['due'] + 0.01 => 'That is more than is owed on the invoice.',
            default => null,
        };
        if ($problem) {
            throw new RuntimeException($problem);
        }
        $foreign = ($invoice->currency_code ?? 'INR') !== 'INR';
        $inr = $foreign ? round((float) ($in['inr_received'] ?? 0), 2) : null;
        if ($foreign && $inr <= 0) {
            throw new RuntimeException('For a foreign-currency invoice give inr_received (the rupees that reached the bank).');
        }
        $number = DB::transaction(function () use ($cid, $invoice, $amount, $ref, $date, $mode, $foreign, $inr, $in) {
            [$number, $seq, $fy] = \AppModules\Finance\Services\Receivables::nextNumber('receipt', Carbon::parse($date));
            DB::table('payments')->insert(['company_id' => $cid, 'project_id' => $invoice->project_id, 'invoice_id' => $invoice->id, 'client_id' => $invoice->client_id,
                'amount' => $amount, 'tds_amount' => round(max(0, (float) ($in['tds'] ?? 0)), 2), 'bank_charges' => round(max(0, (float) ($in['bank_charges'] ?? 0)), 2),
                'currency_id' => $invoice->currency_id, 'default_currency_id' => $invoice->default_currency_id ?? $invoice->currency_id,
                'exchange_rate' => $foreign ? round($inr / $amount, 6) : 1, 'inr_received' => $inr, 'gateway' => 'Offline', 'status' => 'complete', 'paid_on' => $date . ' 12:00:00',
                'mode' => isset(\AppModules\Finance\Services\Receivables::MODES[$mode]) ? $mode : 'bank', 'reference' => $ref, 'transaction_id' => $ref, 'remarks' => 'From the ERP',
                'receipt_number' => $number, 'receipt_seq' => $seq, 'financial_year' => $fy, 'created_at' => now(), 'updated_at' => now()]);

            return $number;
        });
        \AppModules\Finance\Services\Receivables::settle((int) $invoice->id);

        return $number;
    }

    /** A project cost the ERP booked (an expense against the project, so the project's actual cost includes it). */
    public static function cost(int $cid, array $in): int
    {
        $project = DB::table('projects')->where('company_id', $cid)->where('project_short_code', (string) ($in['project_number'] ?? ''))->whereNull('deleted_at')->first(['id']);
        $amount = round((float) ($in['amount'] ?? 0), 2);
        $date = \AppModules\Finance\Services\Receivables::date($in['date'] ?? null);
        $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 100);
        $problem = match (true) {
            !$project => 'No project with that number.',
            $amount <= 0 => 'Give the amount.',
            !$date => 'Give the date.',
            $ref === '' => 'Give the ERP reference.',
            DB::table('expenses')->where('company_id', $cid)->where('bill_no', 'ERP:' . $ref)->exists() => 'That reference is already recorded.',
            default => null,
        };
        if ($problem) {
            throw new RuntimeException($problem);
        }
        $cat = DB::table('expenses_category')->where('company_id', $cid)->where('category_name', 'Project costs (ERP)')->value('id')
            ?: DB::table('expenses_category')->insertGetId(['company_id' => $cid, 'category_name' => 'Project costs (ERP)', 'cost_type' => 'direct', 'created_at' => now(), 'updated_at' => now()]);
        $admin = (int) DB::table('role_user as ru')->join('roles as r', 'r.id', '=', 'ru.role_id')->where('r.name', 'admin')->where('r.company_id', $cid)->min('ru.user_id');

        return (int) DB::table('expenses')->insertGetId(['company_id' => $cid, 'item_name' => mb_substr(trim((string) ($in['description'] ?? '')) ?: 'Project cost from the ERP', 0, 191),
            'purchase_date' => $date, 'price' => $amount, 'currency_id' => DB::table('currencies')->where('company_id', $cid)->where('currency_code', 'INR')->value('id'),
            'project_id' => $project->id, 'category_id' => $cat, 'status' => 'approved', 'can_claim' => 0, 'user_id' => $admin ?: null, 'added_by' => $admin ?: null,
            'bill_no' => 'ERP:' . $ref, 'description' => 'From the ERP', 'created_at' => now(), 'updated_at' => now()]);
    }
}
