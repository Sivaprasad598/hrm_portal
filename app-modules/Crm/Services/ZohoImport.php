<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One-time move from Zoho CRM (SRS 6.5: "migrate, then retire overlapping screens"), 2026-12-17: accounts, contacts, leads and
 * deals, read through the Zoho CRM API with a self-client refresh token, in pages of 200. Each Zoho record is brought in once
 * (crm_zoho_links), so the import can be run again to pick up what was added since. Nothing is written back to Zoho.
 */
class ZohoImport
{
    public const MODULES = ['Accounts' => 'Accounts', 'Contacts' => 'Contacts', 'Leads' => 'Leads', 'Deals' => 'Deals'];

    public const DCS = ['com' => 'zoho.com (US)', 'in' => 'zoho.in (India)', 'eu' => 'zoho.eu (Europe)', 'com.au' => 'zoho.com.au (Australia)'];

    private ?string $token = null;

    private array $counts = [];

    public function __construct(private int $companyId, private int $userId)
    {
    }

    public static function ready(int $cid): bool
    {
        return CrmSettings::get('zoho.client', '', $cid) !== '' && CrmSettings::get('zoho.secret', '', $cid) !== '' && CrmSettings::get('zoho.refresh', '', $cid) !== '';
    }

    /** Sign in and read who we are; nothing is imported. */
    public function check(): string
    {
        $u = $this->get('crm/v6/users', ['type' => 'CurrentUser'])['users'][0] ?? [];

        return trim(($u['full_name'] ?? '') . ' ' . (isset($u['email']) ? '(' . $u['email'] . ')' : '')) ?: 'signed in';
    }

    /** One pass: up to $pages pages of each module, from where the last run stopped. @return array<string, array{new: int, seen: int, skipped: int, done: bool}> */
    public function run(int $pages = 5): array
    {
        foreach (array_keys(self::MODULES) as $module) {
            $this->counts[$module] = ['new' => 0, 'seen' => 0, 'skipped' => 0, 'done' => false];
            $page = max(1, (int) CrmSettings::get('zoho.page.' . $module, 1, $this->companyId));
            for ($i = 0; $i < $pages; $i++) {
                $res = $this->get('crm/v6/' . $module, ['page' => $page, 'per_page' => 200, 'fields' => self::fields($module)]);
                foreach ($res['data'] ?? [] as $row) {
                    $this->one($module, $row);
                }
                $more = (bool) ($res['info']['more_records'] ?? false);
                if (!$more) {
                    $this->counts[$module]['done'] = true;
                    CrmSettings::put(['zoho.page.' . $module => '1'], $this->companyId);   // next run: from the start (only new ones are added)
                    break;
                }
                $page++;
                CrmSettings::put(['zoho.page.' . $module => (string) $page], $this->companyId);
            }
        }
        CrmSettings::put(['zoho.last_run' => now()->toDateTimeString(), 'zoho.last_counts' => json_encode($this->counts)], $this->companyId);

        return $this->counts;
    }

    private function one(string $module, array $r): void
    {
        $zid = (string) ($r['id'] ?? '');
        if ($zid === '' || DB::table('crm_zoho_links')->where('company_id', $this->companyId)->where('module', $module)->where('zoho_id', $zid)->exists()) {
            $this->counts[$module]['seen']++;

            return;
        }
        $made = DB::transaction(fn () => match ($module) {
            'Accounts' => $this->account($r), 'Contacts' => $this->contact($r), 'Leads' => $this->lead($r), 'Deals' => $this->deal($r),
        });
        if (!$made) {
            $this->counts[$module]['skipped']++;

            return;
        }
        DB::table('crm_zoho_links')->insert(['company_id' => $this->companyId, 'module' => $module, 'zoho_id' => $zid, 'local_type' => $made[0], 'local_id' => $made[1], 'created_at' => now()]);
        $this->counts[$module]['new']++;
    }

    private function account(array $r): ?array
    {
        $name = trim((string) ($r['Account_Name'] ?? ''));
        if ($name === '') {
            return null;
        }
        // the same company already here: link to it
        $have = DB::table('client_details')->where('company_id', $this->companyId)->get(['user_id', 'company_name'])
            ->first(fn ($a) => Accounts::normalName($a->company_name) === Accounts::normalName($name));
        if ($have) {
            return ['account', (int) $have->user_id];
        }
        $user = \App\Models\User::create(['name' => $name, 'email' => null, 'mobile' => mb_substr((string) ($r['Phone'] ?? ''), 0, 30) ?: null,
            'password' => bcrypt(Str::random(32)), 'locale' => 'en', 'email_notifications' => 0, 'login' => 'disable', 'company_id' => $this->companyId]);
        $user->clientDetails()->create(['company_name' => $name, 'website' => $r['Website'] ?? null, 'address' => $r['Billing_Street'] ?? null, 'city' => $r['Billing_City'] ?? null,
            'state' => $r['Billing_State'] ?? null, 'postal_code' => $r['Billing_Code'] ?? null]);
        DB::table('client_details')->where('user_id', $user->id)->update(['client_code' => $this->code($name), 'account_owner_id' => $this->owner($r),
            'default_currency' => CrmSettings::get('default_currency', 'INR', $this->companyId), 'lifecycle_status' => 'prospect', 'company_id' => $this->companyId]);
        $role = \App\Models\Role::where('name', 'client')->where('company_id', $this->companyId)->first(['id']) ?: \App\Models\Role::where('name', 'client')->first(['id']);
        $user->attachRole($role->id);
        Audit::event('account', (int) $user->id, 'created', 'From Zoho CRM');

        return ['account', (int) $user->id];
    }

    private function contact(array $r): ?array
    {
        $client = $this->local('Accounts', (string) ($r['Account_Name']['id'] ?? ''));
        $name = trim(($r['First_Name'] ?? '') . ' ' . ($r['Last_Name'] ?? ''));
        if (!$client || $name === '') {
            return null;
        }
        $email = mb_strtolower(trim((string) ($r['Email'] ?? ''))) ?: null;
        if ($email && ($id = DB::table('client_contacts')->where('user_id', $client)->whereRaw('LOWER(email) = ?', [$email])->value('id'))) {
            return ['contact', (int) $id];
        }
        $id = DB::table('client_contacts')->insertGetId(['company_id' => $this->companyId, 'user_id' => $client, 'contact_name' => mb_substr($name, 0, 191), 'first_name' => $r['First_Name'] ?? null, 'last_name' => $r['Last_Name'] ?? null,
            'email' => $email, 'phone' => mb_substr((string) ($r['Phone'] ?? ''), 0, 40) ?: null, 'mobile' => mb_substr((string) ($r['Mobile'] ?? ''), 0, 40) ?: null,
            'title' => mb_substr((string) ($r['Title'] ?? ''), 0, 191) ?: null, 'email_opt_out' => !empty($r['Email_Opt_Out']) ? 1 : 0, 'owner_id' => $this->owner($r),
            'added_by' => $this->userId, 'created_at' => now(), 'updated_at' => now()]);

        return ['contact', (int) $id];
    }

    private function lead(array $r): ?array
    {
        $company = trim((string) ($r['Company'] ?? ''));
        $last = trim((string) ($r['Last_Name'] ?? ''));
        if ($company === '' && $last === '') {
            return null;
        }
        $status = mb_strtolower((string) ($r['Lead_Status'] ?? ''));
        $id = DB::table('crm_leads')->insertGetId([
            'company_id' => $this->companyId, 'number' => Numbering::next('lead', null, null, $this->companyId),
            'first_name' => $r['First_Name'] ?? null, 'last_name' => $last ?: 'Not given', 'company_name' => $company ?: $last, 'title' => $r['Designation'] ?? null,
            'email' => mb_strtolower(trim((string) ($r['Email'] ?? ''))) ?: null, 'phone' => mb_substr((string) ($r['Phone'] ?? ''), 0, 30) ?: null, 'mobile' => mb_substr((string) ($r['Mobile'] ?? ''), 0, 30) ?: null,
            'website' => $r['Website'] ?? null, 'city' => $r['City'] ?? null, 'state' => $r['State'] ?? null, 'street' => $r['Street'] ?? null, 'postcode' => $r['Zip_Code'] ?? null,
            'service_line' => array_key_first(Options::pairs('service_line')), 'source' => $this->option('lead_source', (string) ($r['Lead_Source'] ?? ''), 'other'),
            'status' => str_contains($status, 'contact') ? 'contacted' : (str_contains($status, 'junk') || str_contains($status, 'not qualified') || str_contains($status, 'lost') ? 'disqualified' : 'new'),
            'owner_id' => $this->owner($r), 'description' => trim('From Zoho CRM' . (!empty($r['Description']) ? ":\n" . $r['Description'] : '.')),
            'email_opt_out' => !empty($r['Email_Opt_Out']) ? 1 : 0, 'next_action' => 'Check the lead brought in from Zoho', 'next_action_date' => now()->addWeekday()->toDateString(),
            'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now()]);
        Audit::event('lead', (int) $id, 'created', 'From Zoho CRM');

        return ['lead', (int) $id];
    }

    private function deal(array $r): ?array
    {
        $client = $this->local('Accounts', (string) ($r['Account_Name']['id'] ?? ''));
        $name = trim((string) ($r['Deal_Name'] ?? ''));
        if (!$client || $name === '' || !class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class)) {
            return null;
        }
        $s = mb_strtolower((string) ($r['Stage'] ?? ''));
        $stage = match (true) {
            str_contains($s, 'won') => 'closed_won', str_contains($s, 'lost') => 'closed_lost', str_contains($s, 'negotiat') => 'negotiate',
            str_contains($s, 'proposal') || str_contains($s, 'quote') => 'propose', str_contains($s, 'analysis') || str_contains($s, 'decision') => 'solve', default => 'discover',
        };
        $owner = $this->owner($r);
        $id = DB::table('crm_opportunities')->insertGetId([
            'company_id' => $this->companyId, 'number' => Numbering::next('opportunity', null, null, $this->companyId), 'name' => mb_substr($name, 0, 255), 'client_id' => $client,
            'contact_id' => $this->local('Contacts', (string) ($r['Contact_Name']['id'] ?? '')) ?: null, 'service_line' => array_key_first(Options::pairs('service_line')),
            'opp_type' => 'new_business', 'stage' => $stage, 'probability' => \AppModules\CrmOpportunities\Services\Opportunities::probability($stage),
            'estimated_value' => is_numeric($r['Amount'] ?? null) ? (float) $r['Amount'] : null, 'currency' => CrmSettings::get('default_currency', 'INR', $this->companyId),
            'expected_close_date' => !empty($r['Closing_Date']) ? substr((string) $r['Closing_Date'], 0, 10) : now()->addDays(60)->toDateString(),
            'closed_at' => in_array($stage, ['closed_won', 'closed_lost'], true) ? (!empty($r['Closing_Date']) ? substr((string) $r['Closing_Date'], 0, 10) : now()) : null,
            'loss_reason' => $stage === 'closed_lost' ? 'other' : null, 'description' => trim('From Zoho CRM' . (!empty($r['Description']) ? ":\n" . $r['Description'] : '.')),
            'owner_id' => $owner, 'followup_owner_id' => $owner, 'created_by' => $this->userId,
            'next_step' => in_array($stage, ['closed_won', 'closed_lost'], true) ? null : 'Check the deal brought in from Zoho', 'next_step_date' => in_array($stage, ['closed_won', 'closed_lost'], true) ? null : now()->addWeekdays(2)->toDateString(),
            'created_at' => now(), 'updated_at' => now()]);
        Audit::event('opportunity', (int) $id, 'created', 'From Zoho CRM');

        return ['opportunity', (int) $id];
    }

    private function local(string $module, string $zid): ?int
    {
        return $zid === '' ? null : ((int) DB::table('crm_zoho_links')->where('company_id', $this->companyId)->where('module', $module)->where('zoho_id', $zid)->value('local_id') ?: null);
    }

    /** The Zoho owner by e-mail, else the person running the import. */
    private function owner(array $r): int
    {
        $email = mb_strtolower((string) ($r['Owner']['email'] ?? ''));

        return (int) ($email ? DB::table('users')->where('company_id', $this->companyId)->where('status', 'active')->whereRaw('LOWER(email) = ?', [$email])->value('id') : 0) ?: $this->userId;
    }

    private function option(string $list, string $label, string $else): ?string
    {
        $hit = collect(Options::pairs($list))->search(fn ($l) => strcasecmp($l, $label) === 0);

        return $hit !== false ? $hit : (Options::valid($list, $else) ? $else : (Options::of($list)->first()->value ?? null));
    }

    private function code(string $name): string
    {
        $base = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', Accounts::normalName($name) ?: $name)), 0, 10) ?: 'ZOHO';
        $code = $base;
        for ($n = 2; DB::table('client_details')->where('company_id', $this->companyId)->where('client_code', $code)->exists(); $n++) {
            $code = substr($base, 0, 9) . $n;
        }

        return $code;
    }

    private static function fields(string $module): string
    {
        return ['Accounts' => 'Account_Name,Website,Phone,Billing_Street,Billing_City,Billing_State,Billing_Code,Owner',
            'Contacts' => 'First_Name,Last_Name,Email,Phone,Mobile,Title,Account_Name,Email_Opt_Out,Owner',
            'Leads' => 'First_Name,Last_Name,Company,Designation,Email,Phone,Mobile,Website,Street,City,State,Zip_Code,Lead_Source,Lead_Status,Description,Email_Opt_Out,Owner',
            'Deals' => 'Deal_Name,Amount,Stage,Closing_Date,Account_Name,Contact_Name,Description,Owner'][$module];
    }

    private function get(string $path, array $query): array
    {
        $this->token ??= $this->signIn();
        $dc = CrmSettings::get('zoho.dc', 'in', $this->companyId);
        $res = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken ' . $this->token])->timeout(60)->get('https://www.zohoapis.' . $dc . '/' . $path, $query);
        if ($res->status() === 204) {
            return ['data' => [], 'info' => ['more_records' => false]];
        }
        if (!$res->successful()) {
            throw new RuntimeException('Zoho answered ' . $res->status() . ($res->json('code') ? ' (' . $res->json('code') . ')' : '') . '.');
        }

        return (array) $res->json();
    }

    private function signIn(): string
    {
        $c = $this->companyId;
        $res = Http::asForm()->timeout(30)->post('https://accounts.zoho.' . CrmSettings::get('zoho.dc', 'in', $c) . '/oauth/v2/token', [
            'refresh_token' => Crypt::decryptString((string) CrmSettings::get('zoho.refresh', '', $c)), 'client_id' => CrmSettings::get('zoho.client', '', $c),
            'client_secret' => Crypt::decryptString((string) CrmSettings::get('zoho.secret', '', $c)), 'grant_type' => 'refresh_token']);
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RuntimeException('Zoho refused the sign-in' . ($res->json('error') ? ' (' . $res->json('error') . ')' : '') . '. Check the client ID, secret and refresh token, and the data centre.');
        }

        return (string) $res->json('access_token');
    }
}
