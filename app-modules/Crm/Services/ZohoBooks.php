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
 * The ERP link for Zoho Books (2026-12-17; the user chose Zoho Books). Every 5 minutes, when switched on:
 *  Out: accounts -> Books customers, projects -> Books projects, issued invoices -> Books invoices with the same number
 *       (GST by the Books tax of the same rate: IGST across states, the GST group within the state); a cancelled one is voided.
 *  In:  Books customer payments on those invoices -> receipts here; Books expenses on those projects -> project costs here.
 * Zoho sign-in: the Zoho client of the Connections tab, with its own refresh token for the scope ZohoBooks.fullaccess.all.
 */
class ZohoBooks
{
    private ?string $token = null;

    private ?array $taxes = null;

    private array $n = ['customers' => 0, 'projects' => 0, 'invoices' => 0, 'payments' => 0, 'costs' => 0, 'errors' => []];

    public function __construct(private int $cid)
    {
    }

    public static function on(int $cid): bool
    {
        return CrmSettings::get('books.on', '0', $cid) === '1' && CrmSettings::get('books.org', '', $cid) !== '' && CrmSettings::get('books.refresh', '', $cid) !== ''
            && CrmSettings::get('zoho.client', '', $cid) !== '' && CrmSettings::get('zoho.secret', '', $cid) !== '';
    }

    /** Sign in and read the organisation's name; nothing is sent. */
    public function check(): string
    {
        return (string) ($this->api('get', 'organizations/' . CrmSettings::get('books.org', '', $this->cid))['organization']['name'] ?? 'signed in');
    }

    public function run(): array
    {
        $until = now()->subSeconds(5)->toDateTimeString();
        foreach (['customers', 'projects', 'invoices'] as $kind) {
            $since = CrmSettings::get('books.cursor.' . $kind, null, $this->cid) ?: '2000-01-01 00:00:00';
            $stopAt = null;
            foreach ($this->changed($kind, $since, $until) as $row) {
                try {
                    $this->{'push' . ucfirst($kind)}($row);
                } catch (RuntimeException $e) {
                    $this->log('out', $kind, $row->ref, false, $e->getMessage());
                    $this->n['errors'][] = $kind . ' ' . $row->ref . ': ' . $e->getMessage();
                    $stopAt = $row->updated_at;
                    break;
                }
            }
            CrmSettings::put(['books.cursor.' . $kind => $stopAt ? Carbon::parse($stopAt)->subSecond()->toDateTimeString() : $until], $this->cid);
        }
        try {
            $this->pullPayments();
            $this->pullCosts();
        } catch (RuntimeException $e) {
            $this->n['errors'][] = $e->getMessage();
        }

        return $this->n;
    }

    // ------------------------------------------------------------------ out

    private function changed(string $kind, string $since, string $until): \Illuminate\Support\Collection
    {
        $win = fn ($q, $col) => $q->where($col, '>', $since)->where($col, '<=', $until)->orderBy($col)->limit(100);

        return match ($kind) {
            'customers' => $win(DB::table('client_details as cd')->join('users as u', 'u.id', '=', 'cd.user_id')->where('cd.company_id', $this->cid), 'cd.updated_at')
                ->get(['cd.*', 'u.email', 'u.mobile', 'cd.updated_at', DB::raw('COALESCE(cd.client_code, cd.user_id) as ref')]),
            'projects' => $win(DB::table('projects as p')->where('p.company_id', $this->cid)->whereNull('p.deleted_at')->whereNotNull('p.client_id'), 'p.updated_at')
                ->get(['p.*', DB::raw('COALESCE(p.project_short_code, p.id) as ref')]),
            'invoices' => $win(DB::table('invoices as i')->where('i.company_id', $this->cid)->whereIn('i.status', ['unpaid', 'partial', 'paid', 'canceled']), 'i.updated_at')
                ->get(['i.*', 'i.invoice_number as ref']),
        };
    }

    private function pushCustomers(object $a): void
    {
        $gst = ['registered' => 'business_gst', 'composition' => 'business_registered_composition', 'sez' => 'business_sez', 'overseas' => 'overseas', 'unregistered' => 'business_none'][$a->gst_registration_type ?? ''] ?? ($a->gst_number ? 'business_gst' : 'business_none');
        $body = array_filter(['contact_name' => $a->company_name ?: ('Client ' . $a->user_id), 'company_name' => $a->company_name, 'contact_type' => 'customer',
            'gst_treatment' => $gst, 'gst_no' => $a->gst_number ?: null, 'place_of_contact' => $a->state_code ? (\AppModules\Crm\Support\GstStates::ABBR[$a->state_code] ?? null) : null,
            'billing_address' => array_filter(['address' => $a->address, 'city' => $a->city, 'state' => $a->state, 'zip' => $a->postal_code]),
            'email' => $a->email ?: null, 'notes' => $a->client_code ? 'CRM client code ' . $a->client_code : null], fn ($v) => $v !== null && $v !== []);
        $id = $this->link('books_contact', (int) $a->user_id);
        $res = $id ? $this->api('put', 'contacts/' . $id, $body) : $this->api('post', 'contacts', $body);
        if (!$id) {
            $this->keep('books_contact', (string) $res['contact']['contact_id'], 'account', (int) $a->user_id);
        }
        $this->n['customers']++;
        $this->log('out', 'customer', $a->ref, true);
    }

    private function pushProjects(object $p): void
    {
        $customer = $this->link('books_contact', (int) $p->client_id) ?: $this->pushCustomerNow((int) $p->client_id);
        $body = ['project_name' => mb_substr(trim(($p->project_short_code ? $p->project_short_code . ' ' : '') . $p->project_name), 0, 100), 'customer_id' => $customer,
            'billing_type' => 'fixed_cost_for_project', 'rate' => (float) $p->project_budget, 'description' => 'From the CRM'];
        $id = $this->link('books_project', (int) $p->id);
        $res = $id ? $this->api('put', 'projects/' . $id, $body) : $this->api('post', 'projects', $body);
        if (!$id) {
            $this->keep('books_project', (string) $res['project']['project_id'], 'project', (int) $p->id);
        }
        $this->n['projects']++;
        $this->log('out', 'project', $p->ref, true);
    }

    private function pushInvoices(object $i): void
    {
        $id = $this->link('books_invoice', (int) $i->id);
        if ($i->status === 'canceled') {
            if ($id) {
                $this->api('post', 'invoices/' . $id . '/status/void');
                $this->log('out', 'invoice void', $i->ref, true);
            }

            return;
        }
        if ($id) {
            return;   // issued invoices do not change; payments come back from Books
        }
        if (!$i->client_id) {
            throw new RuntimeException('The invoice has no saved client.');
        }
        $customer = $this->link('books_contact', (int) $i->client_id) ?: $this->pushCustomerNow((int) $i->client_id);
        $c = \AppModules\Finance\Services\GstInvoice::compute(\AppModules\Finance\Services\GstInvoice::toForm($i));
        $lines = [];
        foreach ($c['lines'] as $l) {
            $lines[] = array_filter(['name' => mb_substr($l['name'], 0, 100), 'description' => $l['description'] ?: null, 'rate' => (float) $l['rate'], 'quantity' => (float) $l['qty'],
                'hsn_or_sac' => $l['hsn'] ?: null, 'discount' => $l['discount'] > 0 ? (float) $l['discount'] : null, 'tax_id' => $this->taxId((float) $l['gst'], $c['supply_type'] === 'intra'),
                'project_id' => ($lp = (int) ($l['project_id'] ?? 0) ?: (int) $i->project_id) ? $this->link('books_project', $lp) : null], fn ($v) => $v !== null && $v !== '');
        }
        $body = array_filter(['customer_id' => $customer, 'invoice_number' => $i->invoice_number, 'date' => substr((string) $i->issue_date, 0, 10), 'due_date' => substr((string) $i->due_date, 0, 10),
            'reference_number' => mb_substr((string) ($c['po'] ?? ''), 0, 50) ?: null, 'place_of_supply' => \AppModules\Crm\Support\GstStates::ABBR[$c['place_of_supply']] ?? null,
            'currency_code' => $c['currency'] !== 'INR' ? $c['currency'] : null, 'exchange_rate' => $c['currency'] !== 'INR' ? (float) $c['exchange_rate'] : null,
            'is_reverse_charge_applied' => $c['reverse_charge'] ?: null, 'notes' => $c['notes'] ?: null, 'line_items' => $lines], fn ($v) => $v !== null);
        $res = $this->api('post', 'invoices', $body, ['ignore_auto_number_generation' => 'true']);
        $books = (string) $res['invoice']['invoice_id'];
        $this->keep('books_invoice', $books, 'invoice', (int) $i->id);
        $this->api('post', 'invoices/' . $books . '/status/sent');
        $this->n['invoices']++;
        $this->log('out', 'invoice', $i->ref, true);
    }

    private function pushCustomerNow(int $clientId): string
    {
        $a = DB::table('client_details as cd')->join('users as u', 'u.id', '=', 'cd.user_id')->where('cd.user_id', $clientId)
            ->first(['cd.*', 'u.email', 'u.mobile', 'cd.updated_at', DB::raw('COALESCE(cd.client_code, cd.user_id) as ref')]);
        if (!$a) {
            throw new RuntimeException('The client is not on record.');
        }
        $this->pushCustomers($a);

        return (string) $this->link('books_contact', $clientId);
    }

    /** The Books tax for a rate: the GST group within the state, IGST across states. */
    private function taxId(float $rate, bool $intra): ?string
    {
        if ($rate <= 0) {
            return null;
        }
        $this->taxes ??= $this->api('get', 'settings/taxes')['taxes'] ?? [];
        foreach ($this->taxes as $t) {
            if (abs((float) ($t['tax_percentage'] ?? -1) - $rate) > 0.001) {
                continue;
            }
            $igst = str_contains(strtolower(($t['tax_specific_type'] ?? '') . ' ' . ($t['tax_name'] ?? '')), 'igst');
            if ($intra ? (($t['tax_type'] ?? '') === 'tax_group' && !$igst) : $igst) {
                return (string) $t['tax_id'];
            }
        }
        throw new RuntimeException('Zoho Books has no ' . ($intra ? 'GST group' : 'IGST tax') . ' of ' . rtrim(rtrim(number_format($rate, 2), '0'), '.') . '%.');
    }

    // ------------------------------------------------------------------ in

    private function pullPayments(): void
    {
        $since = CrmSettings::get('books.pulled.payments', now()->subDays(7)->toDateString(), $this->cid);
        $list = $this->api('get', 'customerpayments', null, ['date_start' => substr($since, 0, 10), 'per_page' => 200])['customerpayments'] ?? [];
        foreach ($list as $p) {
            $full = $this->api('get', 'customerpayments/' . $p['payment_id'])['payment'] ?? [];
            foreach ($full['invoices'] ?? [] as $applied) {
                $local = $this->local('books_invoice', (string) ($applied['invoice_id'] ?? ''));
                $ref = mb_substr((string) (($full['reference_number'] ?? '') ?: ('BOOKS-' . $full['payment_number'])), 0, 90) . (count($full['invoices']) > 1 ? '/' . $applied['invoice_id'] : '');
                if (!$local || DB::table('payments')->where('company_id', $this->cid)->where('reference', $ref)->exists()) {
                    continue;
                }
                $inv = DB::table('invoices')->find($local);
                $amount = (float) ($applied['amount_applied'] ?? 0);
                try {
                    ErpLink::payment($this->cid, ['invoice_number' => $inv->invoice_number, 'amount' => $amount, 'paid_on' => $full['date'] ?? now()->toDateString(), 'reference' => $ref,
                        'mode' => 'bank', 'inr_received' => ($inv->currency_code ?? 'INR') !== 'INR' ? round($amount * (float) ($full['exchange_rate'] ?? 1), 2) : null,
                        'tds' => (float) ($full['tax_amount_withheld'] ?? 0)]);
                    $this->n['payments']++;
                    $this->log('in', 'payment', $inv->invoice_number, true);
                } catch (RuntimeException $e) {
                    $this->log('in', 'payment', $inv->invoice_number, false, $e->getMessage());
                }
            }
        }
        CrmSettings::put(['books.pulled.payments' => now()->subDay()->toDateString()], $this->cid);
    }

    private function pullCosts(): void
    {
        $since = CrmSettings::get('books.pulled.costs', now()->subDays(7)->toDateString(), $this->cid);
        $list = $this->api('get', 'expenses', null, ['date_start' => substr($since, 0, 10), 'per_page' => 200])['expenses'] ?? [];
        foreach ($list as $e) {
            $project = $this->local('books_project', (string) ($e['project_id'] ?? ''));
            if (!$project || DB::table('expenses')->where('company_id', $this->cid)->where('bill_no', 'ERP:BOOKS-' . $e['expense_id'])->exists()) {
                continue;
            }
            $code = DB::table('projects')->where('id', $project)->value('project_short_code');
            try {
                ErpLink::cost($this->cid, ['project_number' => $code, 'amount' => (float) ($e['total'] ?? $e['amount'] ?? 0), 'date' => $e['date'] ?? null, 'reference' => 'BOOKS-' . $e['expense_id'],
                    'description' => trim(($e['account_name'] ?? 'Expense') . ($e['description'] ?? '' ? ': ' . $e['description'] : ''))]);
                $this->n['costs']++;
                $this->log('in', 'cost', $code, true);
            } catch (RuntimeException $x) {
                $this->log('in', 'cost', $code, false, $x->getMessage());
            }
        }
        CrmSettings::put(['books.pulled.costs' => now()->subDay()->toDateString()], $this->cid);
    }

    // ------------------------------------------------------------------ plumbing

    private function link(string $module, int $localId): ?string
    {
        return DB::table('crm_zoho_links')->where('company_id', $this->cid)->where('module', $module)->where('local_id', $localId)->value('zoho_id');
    }

    private function local(string $module, string $zid): ?int
    {
        return $zid === '' ? null : ((int) DB::table('crm_zoho_links')->where('company_id', $this->cid)->where('module', $module)->where('zoho_id', $zid)->value('local_id') ?: null);
    }

    private function keep(string $module, string $zid, string $type, int $localId): void
    {
        DB::table('crm_zoho_links')->insertOrIgnore(['company_id' => $this->cid, 'module' => $module, 'zoho_id' => $zid, 'local_type' => $type, 'local_id' => $localId, 'created_at' => now()]);
    }

    private function log(string $dir, string $event, $ref, bool $ok, ?string $note = null): void
    {
        DB::table('crm_erp_log')->insert(['company_id' => $this->cid, 'direction' => $dir, 'event' => 'books ' . $event, 'ref' => mb_substr((string) $ref, 0, 120), 'ok' => $ok,
            'note' => $note ? mb_substr($note, 0, 500) : null, 'created_at' => now()]);
    }

    private function api(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $this->token ??= $this->signIn();
        $query['organization_id'] = CrmSettings::get('books.org', '', $this->cid);
        $url = 'https://www.zohoapis.' . CrmSettings::get('zoho.dc', 'in', $this->cid) . '/books/v3/' . $path;
        $req = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken ' . $this->token])->timeout(40);
        $res = match ($method) {
            'get' => $req->get($url, $query),
            'post' => $req->post($url . '?' . http_build_query($query), $body ?? []),
            'put' => $req->put($url . '?' . http_build_query($query), $body ?? []),
        };
        if (!$res->successful() || (int) $res->json('code', 0) !== 0) {
            throw new RuntimeException('Zoho Books: ' . ($res->json('message') ?: 'answered ' . $res->status()));
        }

        return (array) $res->json();
    }

    private function signIn(): string
    {
        $c = $this->cid;
        $res = Http::asForm()->timeout(30)->post('https://accounts.zoho.' . CrmSettings::get('zoho.dc', 'in', $c) . '/oauth/v2/token', [
            'refresh_token' => Crypt::decryptString((string) CrmSettings::get('books.refresh', '', $c)), 'client_id' => CrmSettings::get('zoho.client', '', $c),
            'client_secret' => Crypt::decryptString((string) CrmSettings::get('zoho.secret', '', $c)), 'grant_type' => 'refresh_token']);
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RuntimeException('Zoho refused the sign-in for Books' . ($res->json('error') ? ' (' . $res->json('error') . ')' : '') . '.');
        }

        return (string) $res->json('access_token');
    }
}
