<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\Options;
use Illuminate\Support\Facades\DB;

/** The people at the accounts (SRS 4.3): CON-00001, their roles, who they report to, and who takes over when one leaves. */
class Contacts
{
    public const STATUSES = ['active' => 'Active', 'left' => 'Left company', 'do_not_contact' => 'Do not contact'];

    private const WATCHED = ['contact_name', 'email', 'contact_status', 'owner_id', 'contact_roles', 'email_opt_out', 'reports_to_id'];

    public static function query()
    {
        return DB::table('client_contacts as c')->join('client_details as cd', 'cd.user_id', '=', 'c.user_id')->leftJoin('users as o', 'o.id', '=', 'c.owner_id')
            ->leftJoin('client_contacts as r', 'r.id', '=', 'c.reports_to_id')->leftJoin('client_details as v', 'v.user_id', '=', 'c.vendor_firm_id')
            ->where('cd.company_id', company()->id)
            ->select('c.*', 'cd.company_name', 'cd.client_code', 'cd.account_owner_id', 'o.name as owner_name', 'r.contact_name as reports_to', 'v.company_name as firm_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('c.id', $id)->first();
    }

    public static function number(int $id): string
    {
        return 'CON-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /** @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in, ?object $current): array
    {
        $e = [];
        $t = fn ($k, $max) => ($x = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($x, 0, $max);
        $id = (int) ($current->id ?? 0);
        $v = ['user_id' => (int) ($in['user_id'] ?? $current->user_id ?? 0), 'salutation' => $t('salutation', 20), 'first_name' => $t('first_name', 100), 'last_name' => $t('last_name', 100),
            'title' => $t('title', 191), 'department' => $t('department', 120), 'email' => $t('email', 191), 'email2' => $t('email2', 191), 'phone' => $t('phone', 40), 'mobile' => $t('mobile', 40),
            'other_phone' => $t('other_phone', 40), 'assistant_name' => $t('assistant_name', 120), 'assistant_phone' => $t('assistant_phone', 40), 'address' => $t('address', 500), 'other_address' => $t('other_address', 500),
            'lead_source' => $t('lead_source', 60), 'description' => $t('description', 3000), 'preferred_contact' => $t('preferred_contact', 20), 'reports_to_id' => (int) ($in['reports_to_id'] ?? 0) ?: null,
            'vendor_firm_id' => (int) ($in['vendor_firm_id'] ?? 0) ?: null, 'owner_id' => (int) ($in['owner_id'] ?? 0) ?: null, 'email_opt_out' => (int) !empty($in['email_opt_out']),
            'contact_status' => (string) ($in['contact_status'] ?? 'active'), 'contact_roles' => implode(',', array_filter((array) ($in['contact_roles'] ?? []), fn ($r) => Options::find('contact_role', (string) $r))) ?: null];

        $account = $v['user_id'] ? Accounts::find($v['user_id']) : null;
        if (!$account || !CrmAccess::canEditAccount($account)) {
            $e['user_id'] = 'Choose an account you may change.';
        }
        if (!$v['last_name']) {
            $e['last_name'] = 'Last name is required.';
        }
        foreach (['salutation' => 'salutation', 'lead_source' => 'lead_source', 'preferred_contact' => 'preferred_contact'] as $f => $list) {
            if ($v[$f] && $v[$f] !== ($current->$f ?? null) && !Options::find($list, $v[$f])) {
                $e[$f] = 'Choose a value from the list.';
            }
        }
        foreach (['email', 'email2'] as $f) {
            if (!$v[$f]) {
                continue;
            }
            $v[$f] = mb_strtolower($v[$f]);
            if (!filter_var($v[$f], FILTER_VALIDATE_EMAIL)) {
                $e[$f] = 'This e-mail address is not valid.';
            } elseif ($other = DB::table('client_contacts')->where('company_id', company()->id)->where('id', '!=', $id)->where(fn ($q) => $q->where('email', $v[$f])->orWhere('email2', $v[$f]))->value('contact_name')) {
                $e[$f] = 'This e-mail address is already used by ' . $other . '.';
            }
        }
        if ($v['email'] && $v['email'] === $v['email2']) {
            $e['email2'] = 'Give another address, or leave it empty.';
        }
        foreach (['phone', 'mobile', 'other_phone', 'assistant_phone'] as $f) {
            if ($v[$f] && !preg_match('/^[0-9+()\-.\s\/x]{6,40}$/i', $v[$f])) {
                $e[$f] = 'This phone number is not valid.';
            }
        }
        if (!isset(self::STATUSES[$v['contact_status']])) {
            $e['contact_status'] = 'Choose the status.';
        }
        if (!$v['owner_id'] || !DB::table('users')->where('id', $v['owner_id'])->where('company_id', company()->id)->where('status', 'active')->exists()) {
            $e['owner_id'] = 'Choose the contact owner.';
        }
        if ($v['vendor_firm_id'] && !DB::table('client_details')->where('company_id', company()->id)->where('user_id', $v['vendor_firm_id'])->exists()) {
            $e['vendor_firm_id'] = 'Choose a firm from the list.';
        }
        if ($v['reports_to_id']) {
            // same account, and no circle: walk up from the chosen person
            $up = $v['reports_to_id'];
            for ($i = 0; $up && $i < 20; $i++) {
                $row = DB::table('client_contacts')->where('id', $up)->first(['id', 'user_id', 'reports_to_id']);
                if (!$row || (int) $row->user_id !== $v['user_id'] || ($id && (int) $row->id === $id)) {
                    $e['reports_to_id'] = $row && (int) $row->id === $id ? 'These people would report to each other.' : 'Choose a contact of the same account.';
                    break;
                }
                $up = (int) $row->reports_to_id;
            }
        }
        $v['contact_name'] = mb_substr(trim(($v['salutation'] ? Options::label('salutation', $v['salutation']) . ' ' : '') . $v['first_name'] . ' ' . $v['last_name']), 0, 191);

        return [$v, $e];
    }

    public static function save(?object $current, array $v): int
    {
        return DB::transaction(function () use ($current, $v) {
            $v['left_on'] = $v['contact_status'] === 'left' ? ($current->left_on ?? now(company()->timezone)->toDateString()) : null;
            $v += ['last_updated_by' => user()->id, 'updated_at' => now()];

            if ($current) {
                DB::table('client_contacts')->where('id', $current->id)->update($v);
                Audit::changes('account', $v['user_id'], $current, $v, self::WATCHED, 'Contact ' . $v['contact_name']);

                return (int) $current->id;
            }

            $id = (int) DB::table('client_contacts')->insertGetId($v + ['company_id' => company()->id, 'added_by' => user()->id, 'created_at' => now()]);
            Audit::event('account', $v['user_id'], 'Contact added', $v['contact_name']);

            return $id;
        });
    }

    /** "Dr. Ravi Kumar Rao" -> [dr, Ravi Kumar, Rao]; for contacts added in Clients, which has one name box. */
    public static function nameParts(string $name): array
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $first = strtolower(rtrim($words[0] ?? '', '.'));
        $salutation = count($words) > 1 && in_array($first, ['mr', 'ms', 'mrs', 'dr', 'prof', 'er'], true) ? $first : null;
        $words = $salutation ? array_slice($words, 1) : $words;
        $last = (string) array_pop($words);

        return ['salutation' => $salutation, 'first_name' => mb_substr(implode(' ', $words), 0, 100) ?: null, 'last_name' => mb_substr($last, 0, 100)];
    }

    /** Open work that names this person: [what, id, label, field, field label]. */
    public static function openWork(int $id): array
    {
        $out = [];
        foreach (DB::table('crm_opportunities')->where('company_id', company()->id)->whereNull('deleted_at')->whereIn('stage', ['discover', 'solve', 'propose', 'negotiate'])
            ->where(fn ($q) => $q->where('contact_id', $id)->orWhere('decision_maker_id', $id))->orderBy('number')->get(['id', 'number', 'name', 'contact_id', 'decision_maker_id']) as $o) {
            foreach (['contact_id' => 'Contact', 'decision_maker_id' => 'Decision maker'] as $f => $label) {
                if ((int) $o->$f === $id) {
                    $out[] = ['what' => 'opportunity', 'id' => (int) $o->id, 'label' => $o->number . ' · ' . $o->name, 'field' => $f, 'role' => $label];
                }
            }
        }
        foreach (DB::table('crm_project_details as d')->join('projects as p', 'p.id', '=', 'd.project_id')->where('d.company_id', company()->id)->whereNull('p.deleted_at')
            ->whereNotIn('p.status', ['finished', 'canceled'])->where('d.client_pm_contact_id', $id)->get(['p.id', 'p.project_short_code', 'p.project_name']) as $p) {
            $out[] = ['what' => 'project', 'id' => (int) $p->id, 'label' => trim($p->project_short_code . ' · ' . $p->project_name, ' ·'), 'field' => 'client_pm_contact_id', 'role' => 'Client project manager'];
        }

        return $out;
    }

    /** People who can take over: the account's other contacts still there. */
    public static function others(object $contact): \Illuminate\Support\Collection
    {
        return DB::table('client_contacts')->where('user_id', $contact->user_id)->where('id', '!=', $contact->id)->where(fn ($q) => $q->whereNull('contact_status')->orWhere('contact_status', 'active'))
            ->orderBy('contact_name')->get(['id', 'contact_name', 'title']);
    }

    /** $chosen: "opportunity-12-contact_id" => new contact id. @return int how many places changed */
    public static function replace(object $contact, array $chosen): int
    {
        $allowed = self::others($contact)->pluck('contact_name', 'id');
        $n = 0;
        DB::transaction(function () use ($contact, $chosen, $allowed, &$n) {
            foreach (self::openWork((int) $contact->id) as $w) {
                $to = (int) ($chosen[$w['what'] . '-' . $w['id'] . '-' . $w['field']] ?? 0);
                if (!$to || !isset($allowed[$to])) {
                    continue;
                }
                $w['what'] === 'project' ? DB::table('crm_project_details')->where('project_id', $w['id'])->update([$w['field'] => $to, 'updated_at' => now()])
                    : DB::table('crm_opportunities')->where('id', $w['id'])->update([$w['field'] => $to, 'updated_by' => user()->id, 'updated_at' => now()]);
                Audit::event($w['what'], $w['id'], $w['role'] . ' changed', $contact->contact_name . ' left → ' . $allowed[$to]);
                $n++;
            }
        });

        return $n;
    }
}
