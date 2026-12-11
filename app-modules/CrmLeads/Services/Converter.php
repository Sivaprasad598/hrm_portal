<?php

namespace AppModules\CrmLeads\Services;

use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use Illuminate\Support\Facades\DB;

/**
 * Convert a qualified lead (ARO-CRM-SRS-001 3.10): link an existing account or create one (a client, made the way
 * Clients -> Add makes it, without the welcome email), add the person as a contact of that account (and the decision
 * maker as a second contact when different), move the lead's activities onto the account's timeline, and close the
 * lead (read-only). The opportunity comes with phase 4: until then the lead is marked "opportunity pending".
 */
class Converter
{
    /** @return array{0: array, 1: array<string, string>} clean values, errors */
    public static function validate(object $lead, array $in): array
    {
        $e = [];
        $mode = ($in['account_mode'] ?? 'new') === 'existing' ? 'existing' : 'new';
        $v = ['mode' => $mode, 'client_id' => null, 'client_code' => null, 'company_name' => null,
            'add_decision_maker' => !empty($in['add_decision_maker'])];

        if ($lead->status !== 'qualified') {
            $e['account_mode'] = 'Only a qualified lead can be converted.';
        }

        if ($lead->handoff_status === 'pending') {
            $e['account_mode'] = 'The hand-off to Sales is still waiting to be accepted.';
        }

        if ($mode === 'existing') {
            $v['client_id'] = (int) ($in['client_id'] ?? 0);

            if (!$v['client_id'] || !DB::table('client_details')->where('company_id', company()->id)->where('user_id', $v['client_id'])->exists()) {
                $e['client_id'] = 'Choose the account.';
            }
        } else {
            $v['company_name'] = trim((string) ($in['company_name'] ?? '')) ?: $lead->company_name;
            $code = strtoupper(trim((string) ($in['client_code'] ?? '')));
            $v['client_code'] = $code;

            if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,11}$/', $code)) {
                $e['client_code'] = 'Client Code: 2-12 capital letters, digits or "-" (e.g. IRONLINE).';
            } elseif (DB::table('client_details')->where('company_id', company()->id)->where('client_code', $code)->exists()) {
                $e['client_code'] = 'Client Code ' . $code . ' is already used.';
            }

            if ($lead->email && DB::table('users')->where('company_id', company()->id)->whereRaw('LOWER(email) = ?', [mb_strtolower($lead->email)])->exists()) {
                $e['account_mode'] = 'The lead\'s email already belongs to a user: link the existing account instead.';
            }
        }

        return [$v, $e];
    }

    /** @return int the account (client user id) */
    public static function convert(object $lead, array $v): int
    {
        return DB::transaction(function () use ($lead, $v) {
            $lead = DB::table('crm_leads')->where('id', $lead->id)->lockForUpdate()->first();
            $clientId = $v['mode'] === 'existing' ? (int) $v['client_id'] : self::createAccount($lead, $v);

            $contactId = self::contact($clientId, trim(($lead->salutation ? \AppModules\Crm\Support\Options::label('salutation', $lead->salutation) . ' ' : '')
                . Leads::name($lead)), $lead->email, $lead->mobile ?: $lead->phone, $lead->title, $lead->contact_role, $lead->preferred_contact);

            if ($v['add_decision_maker'] && trim((string) $lead->decision_maker_name) !== ''
                && mb_strtolower(trim($lead->decision_maker_name)) !== mb_strtolower(Leads::name($lead))) {
                self::contact($clientId, $lead->decision_maker_name, null, null, $lead->decision_maker_title, 'economic_buyer_decision_maker', null);
            }

            // the lead's activities show on the account's timeline from now on
            DB::table('crm_activities')->where('subject_type', 'lead')->where('subject_id', $lead->id)->update(['client_id' => $clientId]);

            $set = ['status' => 'converted', 'client_id' => $clientId, 'contact_id' => $contactId, 'converted_at' => now(), 'converted_by' => user()->id,
                'pending_opportunity' => 1, 'next_action' => null, 'next_action_date' => null, 'updated_by' => user()->id, 'updated_at' => now()];
            DB::table('crm_leads')->where('id', $lead->id)->update($set);
            Audit::changes('lead', (int) $lead->id, $lead, $set, Leads::WATCHED, 'Converted');
            Audit::event('account', $clientId, 'lead_converted', $lead->number);

            // phase 4: its opportunity is made at once (Discover); without Opportunities it stays "opportunity pending"
            if (class_exists(\AppModules\CrmOpportunities\Services\Opportunities::class) && \Illuminate\Support\Facades\Schema::hasTable('crm_opportunities')) {
                \AppModules\CrmOpportunities\Services\Opportunities::fromLead((int) $lead->id);
            }

            return $clientId;
        });
    }

    /** A client, as Clients -> Add makes it (user + client details + client role); no password mail. */
    protected static function createAccount(object $lead, array $v): int
    {
        $user = \App\Models\User::create([
            'name' => Leads::name($lead), 'email' => $lead->email ?: null, 'mobile' => $lead->mobile ?: $lead->phone,
            'country_id' => $lead->country_id, 'password' => bcrypt(\Illuminate\Support\Str::random(32)),
            'locale' => 'en', 'email_notifications' => 0, 'login' => 'disable',
        ]);

        $user->clientDetails()->create([
            'company_name' => $v['company_name'], 'website' => $lead->website, 'state' => $lead->state, 'city' => $lead->city,
            'postal_code' => $lead->postcode, 'address' => $lead->street,
        ]);

        DB::table('client_details')->where('user_id', $user->id)->update([
            'client_code' => $v['client_code'], 'account_owner_id' => $lead->owner_id, 'industry' => $lead->industry,
            'default_currency' => $lead->currency ?: CrmSettings::get('default_currency', 'INR'), 'lifecycle_status' => 'prospect',
        ]);

        $role = \App\Models\Role::where('name', 'client')->first(['id']);
        $user->attachRole($role->id);

        if (method_exists($user, 'assignUserRolePermission')) {
            $user->assignUserRolePermission($role->id);
        }

        Audit::event('account', (int) $user->id, 'created', 'From lead ' . $lead->number);

        return (int) $user->id;
    }

    protected static function contact(int $clientId, string $name, ?string $email, ?string $phone, ?string $title, ?string $role, ?string $preferred): int
    {
        return (int) DB::table('client_contacts')->insertGetId([
            'user_id' => $clientId, 'contact_name' => mb_substr($name, 0, 191), 'email' => $email, 'phone' => $phone, 'title' => $title,
            'contact_roles' => $role, 'preferred_contact' => $preferred, 'contact_status' => 'active',
            'added_by' => user()->id, 'last_updated_by' => user()->id, 'company_id' => company()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Accounts to pick from on the convert screen: the linked one first, then lookalikes, then all. */
    public static function accountChoices(object $lead): \Illuminate\Support\Collection
    {
        return Accounts::query()->orderByRaw('cd.user_id = ? desc', [(int) $lead->client_id])->orderBy('cd.company_name')->get();
    }
}
