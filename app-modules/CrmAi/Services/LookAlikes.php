<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Accounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records that look like the same company or person (phase 5, 2026-12-17), for a manager to open and merge by hand:
 * accounts with the same or a very close name, website or phone; open leads of a company that is already an account but
 * not linked to it; contacts with the same e-mail or mobile. No AI and nothing is changed here.
 */
class LookAlikes
{
    /** @return array<int, array{kind: string, why: string, a: array, b: array}> */
    public static function find(int $limit = 60): array
    {
        $cid = (int) company()->id;
        $out = [];
        $digits = fn ($p) => substr(preg_replace('/\D+/', '', (string) $p), -10);

        $accounts = DB::table('client_details as cd')->join('users as u', 'u.id', '=', 'cd.user_id')->where('cd.company_id', $cid)->where('u.status', 'active')
            ->get(['cd.user_id as id', 'cd.company_name', 'cd.client_code', 'cd.website', 'u.mobile'])
            ->map(function ($a) use ($digits) {
                $a->norm = Accounts::normalName($a->company_name);
                $a->dom = Accounts::domain($a->website);
                $a->tel = strlen($digits($a->mobile)) === 10 ? $digits($a->mobile) : '';

                return $a;
            })->filter(fn ($a) => $a->norm !== '')->values();
        $acc = fn ($a) => ['type' => 'account', 'id' => (int) $a->id, 'title' => $a->company_name, 'sub' => $a->client_code];

        for ($i = 0; $i < $accounts->count(); $i++) {
            for ($j = $i + 1; $j < $accounts->count(); $j++) {
                [$a, $b] = [$accounts[$i], $accounts[$j]];
                $why = match (true) {
                    $a->norm === $b->norm => 'Same name',
                    $a->dom !== '' && $a->dom === $b->dom => 'Same website',
                    $a->tel !== '' && $a->tel === $b->tel => 'Same phone',
                    strlen($a->norm) >= 6 && strlen($b->norm) >= 6 && (str_starts_with($a->norm, $b->norm) || str_starts_with($b->norm, $a->norm) || self::close($a->norm, $b->norm)) => 'Very close name',
                    default => null,
                };
                if ($why) {
                    $out[] = ['kind' => 'Accounts', 'why' => $why, 'a' => $acc($a), 'b' => $acc($b)];
                }
            }
        }

        if (Schema::hasTable('crm_leads')) {
            $byName = $accounts->keyBy('norm');
            $byDom = $accounts->filter(fn ($a) => $a->dom !== '')->keyBy('dom');
            $leads = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereNull('client_id')->whereNotIn('status', ['converted', 'disqualified'])
                ->get(['id', 'number', 'company_name', 'email', 'website']);
            foreach ($leads as $l) {
                $dom = Accounts::domain($l->website) ?: (str_contains((string) $l->email, '@') ? strtolower(substr(strrchr($l->email, '@'), 1)) : '');
                $hit = $byName[Accounts::normalName($l->company_name)] ?? (!in_array($dom, ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'rediffmail.com', ''], true) ? ($byDom[$dom] ?? null) : null);
                if ($hit) {
                    $out[] = ['kind' => 'Leads', 'why' => 'Lead not linked to this account', 'a' => ['type' => 'lead', 'id' => (int) $l->id, 'title' => $l->company_name, 'sub' => $l->number], 'b' => $acc($hit)];
                }
            }
        }

        if (Schema::hasTable('client_contacts')) {
            $contacts = DB::table('client_contacts as c')->leftJoin('client_details as cd', 'cd.user_id', '=', 'c.user_id')->where('cd.company_id', $cid)
                ->get(['c.id', 'c.user_id', 'c.contact_name', 'c.email', 'c.mobile', 'cd.company_name']);
            foreach (['email' => fn ($c) => mb_strtolower(trim((string) $c->email)), 'mobile' => fn ($c) => strlen($digits($c->mobile)) === 10 ? $digits($c->mobile) : ''] as $field => $key) {
                foreach ($contacts->groupBy($key) as $k => $group) {
                    if ($k === '' || $group->count() < 2) {
                        continue;
                    }
                    [$a, $b] = [$group[0], $group[1]];
                    $out[] = ['kind' => 'Contacts', 'why' => $field === 'email' ? 'Same e-mail' : 'Same mobile',
                        'a' => ['type' => 'account', 'id' => (int) $a->user_id, 'title' => $a->contact_name, 'sub' => $a->company_name],
                        'b' => ['type' => 'account', 'id' => (int) $b->user_id, 'title' => $b->contact_name, 'sub' => $b->company_name]];
                }
            }
        }

        return array_slice($out, 0, $limit);
    }

    /** One or two letters apart (typing slips: "Ironline" / "Ironlne"). */
    private static function close(string $a, string $b): bool
    {
        return abs(strlen($a) - strlen($b)) <= 2 && strlen($a) <= 255 && strlen($b) <= 255 && levenshtein($a, $b) <= (min(strlen($a), strlen($b)) >= 10 ? 2 : 1);
    }
}
