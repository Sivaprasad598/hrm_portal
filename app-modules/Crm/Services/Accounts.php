<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\GstStates;
use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\DB;

/**
 * CRM accounts = the existing clients (users + client_details) with the CRM columns. The account id on
 * screen is ACC-<client_details.id padded>; links and activities use the client's user id, as the rest of
 * the portal does. Clients are still added in Clients; here their CRM details are kept.
 */
class Accounts
{
    /** The fields this screen changes, and the ones whose changes are written to the audit trail. */
    public const FIELDS = ['client_code', 'organisation_type', 'industry', 'account_owner_id', 'default_currency', 'default_payment_terms',
        'gst_registration_type', 'gst_number', 'state_code', 'lifecycle_status', 'account_tier'];

    public const WATCHED = ['client_code', 'account_owner_id', 'default_currency', 'default_payment_terms', 'gst_registration_type',
        'gst_number', 'state_code', 'lifecycle_status', 'account_tier', 'organisation_type'];

    public static function query()
    {
        return DB::table('client_details as cd')
            ->join('users as u', 'u.id', '=', 'cd.user_id')
            ->leftJoin('users as o', 'o.id', '=', 'cd.account_owner_id')
            ->where('cd.company_id', company()->id)
            ->select('cd.*', 'u.name', 'u.email', 'u.mobile', 'u.status as user_status', 'o.name as owner_name');
    }

    /** One account by the client's user id. */
    public static function find(int $userId): ?object
    {
        return self::query()->where('cd.user_id', $userId)->first();
    }

    public static function number(object $account): string
    {
        return 'ACC-' . str_pad((string) $account->id, 4, '0', STR_PAD_LEFT);
    }

    /** Only what this user may see: everything, or the accounts they own. */
    public static function visible($query)
    {
        return CrmAccess::accounts('view') === 'all' ? $query : $query->where('cd.account_owner_id', user()->id);
    }

    /** The billing state code: as saved, else from the GSTIN, else from the state's name. */
    public static function stateCode(object $account): ?string
    {
        return $account->state_code ?: (GstStates::validGstin($account->gst_number) ? substr(strtoupper($account->gst_number), 0, 2) : GstStates::codeFor($account->state));
    }

    /**
     * Check the input; returns [clean values, errors by field].
     *
     * @return array{0: array, 1: array<string, string>}
     */
    public static function validate(array $in, object $account): array
    {
        $errors = [];
        $v = [];

        $code = strtoupper(trim((string) ($in['client_code'] ?? '')));
        $v['client_code'] = $code === '' ? null : $code;

        if ($code === '') {
            $errors['client_code'] = 'Client Code is required (2-12 letters / digits, e.g. IRONLINE).';
        } elseif (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,11}$/', $code)) {
            $errors['client_code'] = 'Client Code: 2-12 capital letters, digits or "-", starting with a letter or digit.';
        } elseif (DB::table('client_details')->where('company_id', company()->id)->where('client_code', $code)->where('id', '!=', $account->id)->exists()) {
            $other = DB::table('client_details')->where('company_id', company()->id)->where('client_code', $code)->value('company_name');
            $errors['client_code'] = 'Client Code ' . $code . ' is already used by ' . ($other ?: 'another account') . '.';
        }

        foreach (['organisation_type' => 'organisation_type', 'industry' => 'industry', 'default_currency' => 'currency',
            'default_payment_terms' => 'payment_terms', 'gst_registration_type' => 'gst_registration', 'lifecycle_status' => 'lifecycle',
            'account_tier' => 'account_tier'] as $field => $list) {
            $value = trim((string) ($in[$field] ?? ''));
            $v[$field] = $value === '' ? null : $value;

            if ($value !== '' && !Options::find($list, $value)) {
                $errors[$field] = 'Choose a value from the list.';
            }
        }

        $v['lifecycle_status'] ??= $account->lifecycle_status ?: 'prospect';

        $owner = (int) ($in['account_owner_id'] ?? 0);
        $v['account_owner_id'] = $owner ?: null;

        if (!$owner) {
            $errors['account_owner_id'] = 'Choose the account owner.';
        } elseif (!DB::table('users')->where('id', $owner)->where('company_id', company()->id)->where('status', 'active')->exists()) {
            $errors['account_owner_id'] = 'The owner must be an active user.';
        }

        $gstin = strtoupper(preg_replace('/\s+/', '', (string) ($in['gst_number'] ?? '')));
        $state = trim((string) ($in['state_code'] ?? ''));
        $v['gst_number'] = $gstin === '' ? null : $gstin;
        $v['state_code'] = $state === '' ? null : $state;

        if ($state !== '' && !isset(GstStates::STATES[$state])) {
            $errors['state_code'] = 'Choose the billing state from the list.';
        }

        if ($v['gst_registration_type'] === 'registered' || $v['gst_registration_type'] === 'sez' || $v['gst_registration_type'] === 'composition') {
            if ($gstin === '') {
                $errors['gst_number'] = 'A registered account needs its GSTIN.';
            } elseif (!GstStates::validGstin($gstin)) {
                $errors['gst_number'] = 'GSTIN should be 15 characters like 37AABCV1234F1Z5.';
            } elseif ($state === '') {
                $errors['state_code'] = 'Choose the billing state (its code must match the GSTIN).';
            } elseif (substr($gstin, 0, 2) !== $state) {
                $errors['gst_number'] = 'GSTIN starts with ' . substr($gstin, 0, 2) . ' but the billing state is ' . $state . ' (' . (GstStates::STATES[$state] ?? '') . ').';
            }
        } elseif ($gstin !== '' && !GstStates::validGstin($gstin)) {
            $errors['gst_number'] = 'GSTIN should be 15 characters like 37AABCV1234F1Z5.';
        }

        if ($v['gst_registration_type'] === 'overseas' && $gstin !== '') {
            $errors['gst_number'] = 'An overseas account has no GSTIN; leave it empty or change the registration type.';
        }

        return [$v, $errors];
    }

    /** Save the CRM details (already validated) with the audit trail. */
    public static function save(object $account, array $values): void
    {
        DB::transaction(function () use ($account, $values) {
            $before = DB::table('client_details')->where('id', $account->id)->lockForUpdate()->first();
            DB::table('client_details')->where('id', $account->id)->update($values + ['last_updated_by' => user()->id, 'updated_at' => now()]);
            Audit::changes('account', (int) $account->user_id, $before, $values, self::WATCHED);
        });
    }

    /** Is a duplicate on file? (same website domain or the same normalised company name) */
    public static function lookalikes(?string $companyName, ?string $website, ?int $exceptId = null): \Illuminate\Support\Collection
    {
        $name = self::normalName($companyName);
        $domain = self::domain($website);

        if ($name === '' && $domain === '') {
            return collect();
        }

        return self::query()->when($exceptId, fn ($q) => $q->where('cd.id', '!=', $exceptId))->get()
            ->filter(fn ($a) => ($name !== '' && self::normalName($a->company_name) === $name) || ($domain !== '' && self::domain($a->website) === $domain))
            ->values();
    }

    public static function normalName(?string $name): string
    {
        $name = mb_strtolower((string) $name);
        $name = preg_replace('/\((.*?)\)/', ' ', $name);
        $name = preg_replace('/\b(private|pvt|limited|ltd|llp|inc|co|company|corp|corporation|the)\b\.?/', ' ', $name);

        return trim(preg_replace('/[^a-z0-9]+/', '', $name));
    }

    public static function domain(?string $website): string
    {
        $website = trim(mb_strtolower((string) $website));

        if ($website === '') {
            return '';
        }

        $host = parse_url(str_contains($website, '://') ? $website : 'http://' . $website, PHP_URL_HOST) ?: $website;

        return preg_replace('/^www\./', '', $host);
    }
}
