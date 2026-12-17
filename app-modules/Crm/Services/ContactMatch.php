<?php

namespace AppModules\Crm\Services;

use Illuminate\Support\Facades\DB;

/**
 * Whose e-mail address or phone number is it? The open lead with it, else the client account (its main contact or one
 * of its contacts), else the newest closed lead. Addresses of our own employees belong to no client.
 * Works without anyone signed in: the company is given. Added 2026-12-16.
 */
class ContactMatch
{
    private const OPEN = ['new', 'researching', 'contacted', 'qualified', 'nurture', 'returned'];

    /** @return object{type: string, id: int, client_id: ?int, owner_id: ?int, name: string, label: string, open: bool}|null */
    public static function byEmail(string $email, int $companyId): ?object
    {
        $email = mb_strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')->where('u.company_id', $companyId)->where('u.email', $email)->exists()) {
            return null;
        }

        return self::pick($companyId,
            self::leads($companyId)->where(fn ($q) => $q->where('email', $email)->orWhere('email2', $email))->get(),
            DB::table('client_contacts')->where('company_id', $companyId)->where(fn ($q) => $q->where('email', $email)->orWhere('email2', $email))->orderBy('id')->get(['user_id', 'contact_name']),
            DB::table('users')->where('company_id', $companyId)->where('email', $email)->get(['id', 'name']));
    }

    /** The number with its country code, digits only. */
    public static function byNumber(string $digits, int $companyId): ?object
    {
        $end = '%' . substr($digits, -1);   // numbers are typed with spaces and dashes: the digits are compared below
        $same = fn ($v) => self::digits($v) === $digits;

        return self::pick($companyId,
            self::leads($companyId)->where(fn ($q) => $q->where('mobile', 'like', $end)->orWhere('phone', 'like', $end))->get()
                ->filter(fn ($l) => $same($l->mobile) || $same($l->phone)),
            DB::table('client_contacts')->where('company_id', $companyId)->where(fn ($q) => $q->where('phone', 'like', $end)->orWhere('mobile', 'like', $end))->orderBy('id')->get(['user_id', 'contact_name', 'phone', 'mobile'])->filter(fn ($c) => $same($c->phone) || $same($c->mobile)),
            DB::table('users')->where('company_id', $companyId)->where('mobile', 'like', $end)->get(['id', 'name', 'mobile'])->filter(fn ($u) => $same($u->mobile)));
    }

    /** A record already known (the one last written to), in the same shape; null when it is gone. */
    public static function record(string $type, int $id, int $companyId): ?object
    {
        if ($type === 'lead') {
            $lead = self::leads($companyId)->where('id', $id)->first();

            return $lead ? self::lead($lead) : null;
        }

        return self::account($companyId, $id, null);
    }

    /** "98765 43210", "+91 98765-43210", "098765 43210" -> "919876543210"; null when it is no full number. */
    public static function digits(?string $phone): ?string
    {
        $d = ltrim(preg_replace('/\D+/', '', (string) $phone), '0');

        return strlen($d) < 10 || strlen($d) > 15 ? null : (strlen($d) === 10 ? '91' . $d : $d);
    }

    private static function leads(int $companyId)
    {
        return DB::table('crm_leads')->where('company_id', $companyId)->whereNull('deleted_at')->orderByDesc('id')
            ->select(['id', 'number', 'status', 'owner_id', 'client_id', 'first_name', 'last_name', 'company_name', 'mobile', 'phone']);
    }

    private static function pick(int $companyId, $leads, $contacts, $users): ?object
    {
        if ($open = $leads->first(fn ($l) => in_array($l->status, self::OPEN, true))) {
            return self::lead($open);
        }

        foreach ($contacts as $c) {
            if ($hit = self::account($companyId, (int) $c->user_id, $c->contact_name)) {
                return $hit;
            }
        }

        foreach ($users as $u) {
            if ($hit = self::account($companyId, (int) $u->id, $u->name)) {
                return $hit;
            }
        }

        return $leads->isNotEmpty() ? self::lead($leads->first()) : null;
    }

    private static function lead(object $l): object
    {
        return (object) ['type' => 'lead', 'id' => (int) $l->id, 'client_id' => $l->client_id ? (int) $l->client_id : null, 'owner_id' => $l->owner_id ? (int) $l->owner_id : null,
            'name' => trim($l->first_name . ' ' . $l->last_name), 'label' => $l->number . ' ' . $l->company_name, 'open' => in_array($l->status, self::OPEN, true)];
    }

    private static function account(int $companyId, int $userId, ?string $name): ?object
    {
        $a = DB::table('client_details as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('d.company_id', $companyId)->where('d.user_id', $userId)
            ->first(['d.company_name', 'd.account_owner_id', 'u.name']);

        return $a ? (object) ['type' => 'account', 'id' => $userId, 'client_id' => $userId, 'owner_id' => $a->account_owner_id ? (int) $a->account_owner_id : null,
            'name' => (string) ($name ?: $a->name), 'label' => (string) ($a->company_name ?: $a->name), 'open' => true] : null;
    }
}
