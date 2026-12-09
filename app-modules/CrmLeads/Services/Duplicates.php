<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\Accounts;
use Illuminate\Support\Facades\DB;

/**
 * Duplicate check on save (ARO-CRM-SRS-001 3.6):
 *  - the same email as another lead, a client or a client contact: refused, with where it is;
 *  - the same phone (last 10 digits), website domain or company name: a warning; saving anyway needs a reason
 *    and flags the lead for review;
 *  - a company that is already an account: the lead is linked to it.
 */
class Duplicates
{
    /** @return array{block: ?string, warnings: array<int, string>, account: ?object} */
    public static function check(array $v, ?int $exceptLeadId = null): array
    {
        $out = ['block' => null, 'warnings' => [], 'account' => null];
        $cid = company()->id;
        $leads = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->when($exceptLeadId, fn ($q) => $q->where('id', '!=', $exceptLeadId));

        foreach (array_filter([$v['email'] ?? null, $v['email2'] ?? null]) as $email) {
            $email = mb_strtolower(trim($email));

            if ($l = (clone $leads)->where(fn ($q) => $q->whereRaw('LOWER(email) = ?', [$email])->orWhereRaw('LOWER(email2) = ?', [$email]))->first(['number', 'company_name'])) {
                $out['block'] = "The email $email is already on lead {$l->number} ({$l->company_name}).";

                return $out;
            }

            $client = DB::table('users as u')->join('client_details as cd', 'cd.user_id', '=', 'u.id')->where('u.company_id', $cid)
                ->whereRaw('LOWER(u.email) = ?', [$email])->first(['cd.company_name', 'u.name']);

            if ($client) {
                $out['block'] = "The email $email belongs to the account {$client->company_name} ({$client->name}). Link the lead to that account instead of adding the person again.";

                return $out;
            }

            $contact = DB::table('client_contacts as c')->join('client_details as cd', 'cd.user_id', '=', 'c.user_id')
                ->whereRaw('LOWER(c.email) = ?', [$email])->first(['c.contact_name', 'cd.company_name']);

            if ($contact) {
                $out['block'] = "The email $email is the contact {$contact->contact_name} of {$contact->company_name}.";

                return $out;
            }
        }

        foreach (array_filter([$v['phone'] ?? null, $v['mobile'] ?? null]) as $phone) {
            $digits = substr(preg_replace('/\D/', '', $phone), -10);

            if (strlen($digits) < 8) {
                continue;
            }

            $hit = (clone $leads)->where(fn ($q) => $q->whereRaw("RIGHT(REGEXP_REPLACE(COALESCE(phone,''), '[^0-9]', ''), 10) = ?", [$digits])
                ->orWhereRaw("RIGHT(REGEXP_REPLACE(COALESCE(mobile,''), '[^0-9]', ''), 10) = ?", [$digits]))->first(['number', 'company_name']);

            if ($hit) {
                $out['warnings'][] = "Same phone as lead {$hit->number} ({$hit->company_name}).";
            }
        }

        $name = Accounts::normalName($v['company_name'] ?? '');
        $domain = Accounts::domain($v['website'] ?? '');

        if ($name !== '' || $domain !== '') {
            foreach ((clone $leads)->whereNotIn('status', ['disqualified'])->get(['number', 'company_name', 'website']) as $l) {
                if (($name !== '' && Accounts::normalName($l->company_name) === $name) || ($domain !== '' && Accounts::domain($l->website) === $domain)) {
                    $out['warnings'][] = "Same company as lead {$l->number} ({$l->company_name}).";
                }
            }

            $accounts = Accounts::lookalikes($v['company_name'] ?? null, $v['website'] ?? null);

            if ($accounts->isNotEmpty()) {
                $out['account'] = $accounts->first();
            }
        }

        $out['warnings'] = array_values(array_unique($out['warnings']));

        return $out;
    }
}
