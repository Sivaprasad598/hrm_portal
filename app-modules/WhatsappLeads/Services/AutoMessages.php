<?php

namespace AppModules\WhatsappLeads\Services;

use AppModules\Crm\Services\ContactMatch;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\Engage;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * WhatsApp messages the CRM sends by itself, each with its own switch and approved template (all off at first):
 *   welcome   to a lead added after the switch went on, from the chosen lead sources
 *   meeting   the day before a planned meeting (a changed time is told again)
 *   quote     some days after a quote was sent, when the client has not answered on WhatsApp
 * Only within the chosen hours and up to the daily number; never to a lead that opted out or a number that answered
 * STOP; each message once (whatsapp_chats.auto_key).
 */
class AutoMessages
{
    public const KINDS = ['welcome' => 'Welcome a new lead', 'meeting' => 'Remind of a meeting', 'quote' => 'Follow up a quote'];

    private int $left = 0;

    private array $out = ['sent' => 0, 'failed' => 0];

    private WaConfig $config;

    public static function settings(?int $cid = null): array
    {
        $g = fn ($k, $d = '') => CrmSettings::get('wa.' . $k, $d, $cid);
        $s = ['from' => (int) $g('hour_from', 9), 'to' => (int) $g('hour_to', 19), 'daily_max' => (int) $g('daily_max', 50), 'last_error' => (string) $g('last_error'),
            'sources' => array_values(array_filter(explode(',', (string) $g('welcome.sources')))), 'since' => (string) $g('welcome.since'), 'quote_days' => max(1, (int) $g('quote.days', 3))];

        foreach (array_keys(self::KINDS) as $k) {
            $s[$k] = ['on' => (string) $g($k . '.on', '0') === '1', 'template' => (int) $g($k . '.template', 0)];
        }

        return $s;
    }

    /** One company's messages that are due now. Needs the company in the session. @return array{sent: int, failed: int} */
    public static function run(int $cid): array
    {
        return (new self())->go($cid);
    }

    private function go(int $cid): array
    {
        $s = self::settings($cid);
        $tz = company()->timezone ?: config('app.timezone');
        $hour = now($tz)->hour;

        if (!Chat::ready($cid) || $hour < $s['from'] || $hour >= $s['to']) {
            return $this->out;
        }

        $this->config = WaConfig::forCompany($cid);
        $this->left = $s['daily_max'] - DB::table('whatsapp_chats')->where('company_id', $cid)->where('auto_key', 'not like', 'answer:%')->where('auto_key', 'not like', 'p:%')->where('created_at', '>=', now($tz)->startOfDay()->utc())->count();
        $error = '';

        try {
            foreach (array_keys(self::KINDS) as $kind) {
                $template = $s[$kind]['on'] ? DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->find($s[$kind]['template']) : null;

                if ($template && Chat::approved($template, $this->config)) {
                    $this->{$kind}($cid, $template, $s, $tz);
                }
            }
        } catch (WaRefused $e) {   // the same would happen to every message: stop, the next run tries again
            $error = $e->getMessage();
            $this->out['failed']++;
        }

        if ($error !== $s['last_error']) {
            CrmSettings::put(['wa.last_error' => $error], $cid);
        }

        return $this->out;
    }

    private function welcome(int $cid, object $template, array $s, string $tz): void
    {
        if (!$s['sources'] || !$s['since']) {
            return;
        }

        $leads = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)->whereIn('source', $s['sources'])->where('email_opt_out', 0)
            ->where('created_at', '>=', max($s['since'], now()->subDays(2)->toDateTimeString()))->orderBy('id')->get();

        foreach ($leads as $lead) {
            $number = ContactMatch::digits($lead->mobile) ?? ContactMatch::digits($lead->phone);

            if ($number) {
                $this->one($this->lead($lead), $number, trim($lead->first_name . ' ' . $lead->last_name), $template, Engage::context('lead', $lead), $lead->owner_id, 'welcome:' . $number);
            }
        }
    }

    private function meeting(int $cid, object $template, array $s, string $tz): void
    {
        $meetings = DB::table('crm_meetings')->where('company_id', $cid)->where('status', 'planned')->whereIn('subject_type', ['lead', 'opportunity', 'account'])
            ->whereBetween('starts_at', [now()->addHour(), now()->addDay()])
            // placed by the CRM at 11:00 and not looked at yet: its time is not agreed
            ->where(fn ($q) => $q->whereNotNull('created_by')->orWhereColumn('updated_at', '>', 'created_at'))->orderBy('starts_at')->get();

        foreach ($meetings as $m) {
            if ($to = $this->person($cid, $m->subject_type, (int) $m->subject_id)) {
                [$who, $number, $name, $context, $owner] = $to;
                $at = Carbon::parse($m->starts_at, 'UTC')->setTimezone($tz);
                $this->one($who, $number, $name, $template, ['meeting_title' => $m->title, 'meeting_date' => $at->format('d M Y'), 'meeting_time' => $at->format('h:i A')] + $context,
                    $m->organiser_id ?: $owner, 'meeting:' . $m->id . ':' . $at->format('YmdHi'));
            }
        }
    }

    private function quote(int $cid, object $template, array $s, string $tz): void
    {
        $today = now($tz)->startOfDay();
        $quotes = DB::table('crm_quotes')->where('company_id', $cid)->whereNull('deleted_at')->where('is_latest', 1)->where('status', 'sent')
            // three days to catch up (a weekend, the daily number), so switching it on does not write to everyone
            ->whereDate('sent_at', '<=', $today->copy()->subDays($s['quote_days'])->toDateString())->whereDate('sent_at', '>=', $today->copy()->subDays($s['quote_days'] + 3)->toDateString())
            ->where(fn ($q) => $q->whereNull('validity_date')->orWhere('validity_date', '>=', $today->toDateString()))->orderBy('id')->get(['id', 'number', 'opportunity_id', 'sent_at']);

        foreach ($quotes as $q) {
            if ($to = $this->person($cid, 'opportunity', (int) $q->opportunity_id)) {
                [$who, $number, $name, $context, $owner] = $to;

                if (!DB::table('whatsapp_chats')->where('company_id', $cid)->where('number', $number)->where('direction', 'in')->where('created_at', '>=', $q->sent_at)->exists()) {
                    $this->one($who, $number, $name, $template, ['quote_number' => $q->number] + $context, $owner, 'quote:' . $q->id);
                }
            }
        }
    }

    /** Whom to write to for a record. @return array{0: object, 1: string, 2: string, 3: array, 4: ?int}|null */
    public function person(int $cid, string $type, int $id): ?array
    {
        if ($type === 'lead') {
            $lead = DB::table('crm_leads')->where('company_id', $cid)->whereNull('deleted_at')->where('email_opt_out', 0)->find($id);
            $number = $lead ? (ContactMatch::digits($lead->mobile) ?? ContactMatch::digits($lead->phone)) : null;

            return $number ? [$this->lead($lead), $number, trim($lead->first_name . ' ' . $lead->last_name), Engage::context('lead', $lead), $lead->owner_id] : null;
        }

        $contact = null;
        $owner = null;

        if ($type === 'opportunity') {
            $o = DB::table('crm_opportunities')->where('company_id', $cid)->whereNull('deleted_at')->whereNull('closed_at')->find($id);

            if (!$o || !$o->client_id) {
                return null;
            }

            $contact = $o->contact_id ? DB::table('client_contacts')->where('user_id', $o->client_id)->find($o->contact_id) : null;
            [$id, $owner] = [(int) $o->client_id, $o->owner_id];
        }

        $a = DB::table('client_details as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('d.company_id', $cid)->where('d.user_id', $id)
            ->first(['d.user_id', 'd.company_name', 'd.client_code', 'd.account_owner_id', 'u.name', 'u.mobile']);
        $owner = $owner ?: ($a->account_owner_id ?? null);
        $number = $a ? ContactMatch::digits($contact ? $contact->phone : $a->mobile) : null;

        if (!$number) {
            return null;
        }

        $name = (string) ($contact->contact_name ?? $a->name);

        return [(object) ['type' => 'account', 'id' => $id, 'client_id' => $id], $number, $name,
            ['name' => $name, 'first_name' => explode(' ', trim($name))[0]] + Engage::context('account', $a), $owner];
    }

    private function lead(object $lead): object
    {
        return (object) ['type' => 'lead', 'id' => (int) $lead->id, 'client_id' => $lead->client_id ? (int) $lead->client_id : null];
    }

    private function one(object $who, string $number, string $name, object $template, array $context, ?int $ownerId, string $key): void
    {
        $cid = $this->config->companyId();

        if ($this->left <= 0 || Chat::optedOut($cid, $number) || CardLeads::employeeFor($number, $cid)
            || DB::table('whatsapp_chats')->where('company_id', $cid)->where('auto_key', $key)->exists()) {
            return;
        }

        // nobody is signed in: the message is signed by the owner
        $owner = $ownerId ? DB::table('users')->where('id', $ownerId)->where('status', 'active')->first(['name', 'mobile', 'email']) : null;
        $company = (string) company()->company_name;
        $context = ['my_name' => $owner->name ?? $company, 'my_phone' => $owner->mobile ?? '', 'my_email' => $owner->email ?? '', 'owner' => $owner->name ?? $company] + $context;

        try {
            $this->out['sent'] += Chat::send($this->config, $who, $number, $name, null, $template, $context, null, $key) ? 1 : 0;
            $this->left--;
        } catch (WaRefused $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->out['failed']++;   // kept on the message, shown in Client messages
            $this->left--;
        }
    }
}
