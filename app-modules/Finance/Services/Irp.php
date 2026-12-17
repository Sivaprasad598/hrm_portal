<?php

namespace AppModules\Finance\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The GST e-invoice portal (2026-12-17): the NIC e-invoice API v1.03 / auth v1.04, directly or through a GSP that offers the
 * same API. Authenticate (user name + password + an app key, RSA-encrypted with the portal's public key; the session key it
 * returns is AES-256-ECB encrypted with the app key), then send the invoice (schema 1.1, encrypted with the session key) and
 * keep the IRN, acknowledgement and signed QR; cancel within 24 hours. One link per billing company (its own GSTIN).
 * Nothing is sent unless the link is switched on and someone presses the button.
 */
class Irp
{
    public const REASONS = ['1' => 'Duplicate', '2' => 'Data entry mistake', '3' => 'Order cancelled', '4' => 'Other'];

    public static function settings(?int $entityId): ?object
    {
        return DB::table('finance_irp_settings')->where('company_id', company()->id)
            ->where(fn ($q) => $entityId ? $q->where('billing_entity_id', $entityId) : $q->whereNull('billing_entity_id'))->first();
    }

    public static function ready(?int $entityId): bool
    {
        $s = self::settings($entityId);

        return $s && $s->enabled && $s->client_id && $s->client_secret && $s->username && $s->password && $s->public_key && GstInvoice::settings($entityId)->gstin;
    }

    public static function save(?int $entityId, array $in): array
    {
        $e = [];
        $url = rtrim(trim((string) ($in['base_url'] ?? '')), '/');
        if (!preg_match('#^https://[^\s/]+#', $url)) {
            $e['base_url'] = 'The portal address starts with https://, e.g. https://einv-apisandbox.nic.in';
        }
        $key = trim((string) ($in['public_key'] ?? ''));
        if ($key !== '' && !openssl_pkey_get_public(self::pem($key))) {
            $e['public_key'] = 'This is not a public key (the .pem text the portal gives).';
        }
        $row = self::settings($entityId);
        $v = ['enabled' => !empty($in['enabled']) ? 1 : 0, 'base_url' => $url, 'client_id' => trim((string) ($in['client_id'] ?? '')) ?: null, 'username' => trim((string) ($in['username'] ?? '')) ?: null,
            'public_key' => $key !== '' ? $key : ($row->public_key ?? null), 'last_error' => null, 'updated_at' => now()];
        foreach (['client_secret', 'password'] as $k) {   // secrets: typed = replace, empty = keep
            $v[$k] = trim((string) ($in[$k] ?? '')) !== '' ? Crypt::encryptString(trim((string) $in[$k])) : ($row->$k ?? null);
        }
        if ($v['enabled'] && (!$v['client_id'] || !$v['client_secret'] || !$v['username'] || !$v['password'] || !$v['public_key'])) {
            $e['enabled'] = 'To switch it on, give the client ID and secret, the user name and password, and the public key.';
        }
        if ($v['enabled'] && !GstInvoice::settings($entityId)->gstin) {
            $e['enabled'] = 'This billing company has no GSTIN yet (Invoice settings).';
        }
        if ($e) {
            return $e;
        }
        $v += ['token' => null, 'sek' => null, 'token_expires_at' => null];
        if ($row) {
            DB::table('finance_irp_settings')->where('id', $row->id)->update($v);
        } else {
            DB::table('finance_irp_settings')->insert($v + ['company_id' => company()->id, 'billing_entity_id' => $entityId, 'created_at' => now()]);
        }

        return [];
    }

    // ------------------------------------------------------------------ the calls

    /** IRN for an issued invoice; it is saved on the invoice. */
    public static function generate(object $invoice): array
    {
        $entity = (int) ($invoice->billing_entity_id ?? 0) ?: null;
        $data = self::call($entity, '/eicore/v1.03/Invoice', self::payload($invoice));
        foreach (['Irn', 'AckNo', 'AckDt'] as $k) {
            if (empty($data[$k])) {
                throw new RuntimeException('The portal answered without ' . $k . '.');
            }
        }
        DB::table('invoices')->where('id', $invoice->id)->update(['irn' => strtolower($data['Irn']), 'irn_ack_no' => (string) $data['AckNo'],
            'irn_ack_date' => Carbon::parse($data['AckDt'])->format('Y-m-d H:i:s'), 'irn_qr' => mb_substr((string) ($data['SignedQRCode'] ?? ''), 0, 4000) ?: null, 'updated_at' => now()]);

        return $data;
    }

    public static function cancel(object $invoice, string $reason, string $remark): void
    {
        if (!$invoice->irn) {
            throw new RuntimeException('This invoice has no IRN.');
        }
        if ($invoice->irn_ack_date && Carbon::parse($invoice->irn_ack_date)->lt(now()->subHours(24))) {
            throw new RuntimeException('An IRN can be cancelled only within 24 hours; after that issue a credit note.');
        }
        self::call((int) ($invoice->billing_entity_id ?? 0) ?: null, '/eicore/v1.03/Invoice/Cancel',
            ['Irn' => $invoice->irn, 'CnlRsn' => isset(self::REASONS[$reason]) ? $reason : '4', 'CnlRem' => mb_substr($remark ?: self::REASONS[$reason] ?? 'Other', 0, 100)]);
        DB::table('invoices')->where('id', $invoice->id)->update(['irn_cancelled' => $invoice->irn, 'irn_cancelled_at' => now(), 'irn' => null, 'irn_ack_no' => null,
            'irn_ack_date' => null, 'irn_qr' => null, 'updated_at' => now()]);
    }

    /** Check the link: sign in only. */
    public static function test(?int $entityId): void
    {
        self::auth(self::settings($entityId), true);
    }

    private static function call(?int $entityId, string $path, array $body): array
    {
        $s = self::settings($entityId);
        if (!$s || !$s->enabled) {
            throw new RuntimeException('The e-invoice portal link is not switched on for this billing company (Invoice settings).');
        }
        [$token, $sek] = self::auth($s);
        $res = Http::timeout(40)->withHeaders(self::headers($s) + ['AuthToken' => $token, 'user_name' => $s->username])
            ->post($s->base_url . $path, ['Data' => self::aes(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $sek)]);
        $j = $res->json() ?: [];
        if (!$res->successful() || (string) ($j['Status'] ?? '') !== '1') {
            $msg = self::error($j) ?: 'The portal did not accept it (HTTP ' . $res->status() . ').';
            DB::table('finance_irp_settings')->where('id', $s->id)->update(['last_error' => mb_substr($msg, 0, 500)]);
            throw new RuntimeException($msg);
        }
        $plain = self::aesDecrypt((string) ($j['Data'] ?? ''), $sek);

        return json_decode($plain, true) ?: [];
    }

    /** [AuthToken, session key]: kept until 10 minutes before it runs out. */
    private static function auth(?object $s, bool $fresh = false): array
    {
        if (!$s) {
            throw new RuntimeException('Set up the e-invoice portal link first (Invoice settings).');
        }
        if (!$fresh && $s->token && $s->sek && $s->token_expires_at && Carbon::parse($s->token_expires_at)->gt(now()->addMinutes(10))) {
            return [Crypt::decryptString($s->token), base64_decode(Crypt::decryptString($s->sek))];
        }
        $appKey = random_bytes(32);
        $payload = json_encode(['UserName' => $s->username, 'Password' => Crypt::decryptString((string) $s->password), 'AppKey' => base64_encode($appKey), 'ForceRefreshAccessToken' => true]);
        if (!openssl_public_encrypt(base64_encode($payload), $enc, openssl_pkey_get_public(self::pem((string) $s->public_key)), OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('The portal public key could not be used.');
        }
        $res = Http::timeout(30)->withHeaders(self::headers($s))->post($s->base_url . '/eivital/v1.04/auth', ['Data' => base64_encode($enc)]);
        $j = $res->json() ?: [];
        if (!$res->successful() || (string) ($j['Status'] ?? '') !== '1' || empty($j['Data']['AuthToken']) || empty($j['Data']['Sek'])) {
            $msg = self::error($j) ?: 'Signing in to the portal failed (HTTP ' . $res->status() . ').';
            DB::table('finance_irp_settings')->where('id', $s->id)->update(['last_error' => mb_substr($msg, 0, 500)]);
            throw new RuntimeException($msg);
        }
        $sek = self::aesDecrypt((string) $j['Data']['Sek'], $appKey, false);
        DB::table('finance_irp_settings')->where('id', $s->id)->update(['token' => Crypt::encryptString($j['Data']['AuthToken']), 'sek' => Crypt::encryptString(base64_encode($sek)),
            'token_expires_at' => !empty($j['Data']['TokenExpiry']) ? Carbon::parse($j['Data']['TokenExpiry']) : now()->addHours(6), 'last_error' => null]);

        return [$j['Data']['AuthToken'], $sek];
    }

    private static function headers(object $s): array
    {
        return ['client_id' => (string) $s->client_id, 'client_secret' => Crypt::decryptString((string) $s->client_secret),
            'gstin' => GstInvoice::settings($s->billing_entity_id ? (int) $s->billing_entity_id : null)->gstin, 'Content-Type' => 'application/json'];
    }

    private static function aes(string $plain, string $key): string
    {
        return base64_encode((string) openssl_encrypt($plain, 'aes-256-ecb', $key, OPENSSL_RAW_DATA));
    }

    private static function aesDecrypt(string $b64, string $key, bool $asText = true): string
    {
        $out = openssl_decrypt(base64_decode($b64), 'aes-256-ecb', $key, OPENSSL_RAW_DATA);
        if ($out === false) {
            throw new RuntimeException('The portal reply could not be read.');
        }

        return $asText && preg_match('/^[A-Za-z0-9+\/=]+$/', $out) && ($d = base64_decode($out, true)) !== false && json_decode($d) !== null ? $d : $out;
    }

    private static function pem(string $key): string
    {
        return str_contains($key, 'BEGIN') ? $key : "-----BEGIN PUBLIC KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $key), 64) . "-----END PUBLIC KEY-----\n";
    }

    private static function error(array $j): ?string
    {
        $e = $j['ErrorDetails'] ?? $j['error'] ?? null;
        if (is_array($e)) {
            $e = collect($e)->map(fn ($x) => is_array($x) ? trim(($x['ErrorCode'] ?? '') . ' ' . ($x['ErrorMessage'] ?? '')) : (string) $x)->implode('; ');
        }

        return $e ? mb_substr((string) $e, 0, 400) : null;
    }

    // ------------------------------------------------------------------ the invoice as the portal wants it (schema 1.1)

    public static function payload(object $invoice): array
    {
        $c = GstInvoice::compute(GstInvoice::toForm($invoice));
        $s = GstInvoice::settings((int) ($invoice->billing_entity_id ?? 0) ?: null);
        $rate = $c['currency'] === 'INR' ? 1.0 : (float) ($c['exchange_rate'] ?: 1);
        $inr = fn ($v) => round((float) $v * $rate, 2);
        $kind = $c['invoice_kind'];
        $export = in_array($kind, ['export_lut', 'export_igst'], true);
        $supTyp = match ($kind) { 'export_lut' => 'EXPWOP', 'export_igst' => 'EXPWP', 'sez' => $c['tax'] > 0 ? 'SEZWP' : 'SEZWOP', default => 'B2B' };
        if ($supTyp === 'B2B' && !$c['bill_to']['gstin']) {
            throw new RuntimeException('The client has no GSTIN: e-invoicing is for business-to-business, SEZ and export invoices.');
        }
        if (!$s->gstin) {
            throw new RuntimeException('Our GSTIN is not set (Invoice settings).');
        }
        $pin = fn ($a) => preg_match('/\b([1-9][0-9]{5})\b/', (string) $a, $m) ? (int) $m[1] : null;
        $place = fn ($a) => mb_substr(trim((string) (preg_split('/\n|,/', trim((string) $a))[count(preg_split('/\n|,/', trim((string) $a))) - 1] ?? '')), 0, 50) ?: 'India';
        $sellerPin = $pin($s->address);
        if (!$sellerPin) {
            throw new RuntimeException('Our address needs its 6-digit PIN code (Invoice settings / billing company).');
        }
        $buyerPin = $export ? 999999 : $pin($c['bill_to']['address']);
        if (!$buyerPin) {
            throw new RuntimeException('The client\'s address needs its 6-digit PIN code.');
        }

        $items = [];
        foreach ($c['lines'] as $i => $l) {
            $igst = $c['supply_type'] === 'intra' ? 0 : $inr($l['tax']);
            $items[] = ['SlNo' => (string) ($i + 1), 'PrdDesc' => mb_substr($l['name'], 0, 300), 'IsServc' => str_starts_with((string) $l['hsn'], '99') ? 'Y' : 'N',
                'HsnCd' => (string) $l['hsn'], 'Qty' => (float) $l['qty'], 'Unit' => 'OTH', 'UnitPrice' => $inr($l['rate']), 'TotAmt' => $inr($l['gross']),
                'Discount' => $inr($l['discount']), 'AssAmt' => $inr($l['taxable']), 'GstRt' => (float) $l['gst'],
                'IgstAmt' => $igst, 'CgstAmt' => $inr($l['cgst'] ?? 0), 'SgstAmt' => $inr($l['sgst'] ?? 0),
                'TotItemVal' => $inr($l['taxable'] + $l['tax'])];
        }
        $out = [
            'Version' => '1.1',
            'TranDtls' => ['TaxSch' => 'GST', 'SupTyp' => $supTyp, 'RegRev' => $c['reverse_charge'] ? 'Y' : 'N', 'IgstOnIntra' => 'N'],
            'DocDtls' => ['Typ' => 'INV', 'No' => $invoice->invoice_number, 'Dt' => Carbon::parse($invoice->issue_date)->format('d/m/Y')],
            'SellerDtls' => ['Gstin' => $s->gstin, 'LglNm' => mb_substr($s->company, 0, 100), 'Addr1' => mb_substr(trim(strtok((string) $s->address, "\n")), 0, 100) ?: $s->company,
                'Loc' => $place($s->address), 'Pin' => $sellerPin, 'Stcd' => $s->state_code],
            'BuyerDtls' => ['Gstin' => $export ? 'URP' : $c['bill_to']['gstin'], 'LglNm' => mb_substr($c['bill_to']['name'], 0, 100), 'Pos' => $export ? '96' : $c['place_of_supply'],
                'Addr1' => mb_substr(trim(strtok((string) $c['bill_to']['address'], "\n")) ?: $c['bill_to']['name'], 0, 100), 'Loc' => $place($c['bill_to']['address']),
                'Pin' => $buyerPin, 'Stcd' => $export ? '96' : ($c['bill_to']['state'] ?: $c['place_of_supply'])],
            'ItemList' => $items,
            'ValDtls' => ['AssVal' => $inr($c['sub_total']), 'CgstVal' => $inr($c['cgst']), 'SgstVal' => $inr($c['sgst']), 'IgstVal' => $inr($c['igst']),
                'OthChrg' => $inr($c['other']['amount'] + $c['other']['tax']), 'RndOffAmt' => $inr($c['round_off']), 'TotInvVal' => $inr($c['total'])],
        ];
        if ($export) {
            $out['ExpDtls'] = ['ForCur' => $c['currency'], 'CntCode' => self::countryCode($c['country'])];
        }

        return $out;
    }

    private static function countryCode(string $country): string
    {
        return (string) (DB::table('countries')->where('nicename', $country)->orWhere('name', strtoupper($country))->value('iso') ?: 'US');
    }
}
