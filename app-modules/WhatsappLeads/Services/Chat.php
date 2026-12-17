<?php

namespace AppModules\WhatsappLeads\Services;

use AppModules\Crm\Services\ContactMatch;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmEngage\Services\Engage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * WhatsApp messages with clients, from the CRM (WhatsApp Leads -> Client messages; off until switched on).
 *
 *   send()             to the contact of a lead or account. WhatsApp's rule: own words only within 24 hours of the client's
 *                      last message; at other times an approved template. Nothing goes to a number that answered STOP.
 *   meta() / twilio()  the webhook's calls: delivery reports, and messages from known clients, which go on the lead's
 *                      activities with a bell notice to its owner. Employees' messages are left to the business cards.
 *
 * Every message is a row in whatsapp_chats. Added 2026-12-16.
 */
class Chat
{
    public const STATUSES = ['sending' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Not sent', 'received' => 'Received'];

    /** Fields only the automatic messages can fill. */
    public const AUTO_FIELDS = ['meeting_title' => 'Meeting title', 'meeting_date' => 'Meeting date', 'meeting_time' => 'Meeting time', 'quote_number' => 'Quote number'];

    /** The short answer to a client's message, when none is written in the settings. */
    public const ANSWER = 'Okay, thank you for your message. We will reply to you soon.';

    private const RANK = ['sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public static function on(?int $companyId = null): bool
    {
        return (string) CrmSettings::get('wa.on', '0', $companyId) === '1';
    }

    /** Switched on, and the connection can send. */
    public static function ready(int $companyId): bool
    {
        return self::on($companyId) && WaConfig::forCompany($companyId)->canSend();
    }

    // ------------------------------------------------------------------ who, and what may be sent

    /** The people of a record with a usable number: digits => name. */
    public static function people(string $type, object $record): array
    {
        $people = [];
        $add = function ($phone, $name) use (&$people) {
            if ($d = ContactMatch::digits($phone)) {
                $people[$d] ??= trim((string) $name) ?: '+' . $d;
            }
        };

        if ($type === 'lead') {
            $add($record->mobile, $record->first_name . ' ' . $record->last_name);
            $add($record->phone, $record->first_name . ' ' . $record->last_name);

            return $people;
        }

        $add($record->mobile, $record->name);

        foreach (DB::table('client_contacts')->where('user_id', $record->user_id)->where(fn ($q) => $q->whereNull('contact_status')->orWhereNotIn('contact_status', ['left', 'do_not_contact']))
            ->orderBy('contact_name')->get(['contact_name', 'phone', 'mobile']) as $c) {
            $add($c->mobile, $c->contact_name);
            $add($c->phone, $c->contact_name);
        }

        return $people;
    }

    /** May we answer in our own words? Until 24 hours after the client's last message. */
    public static function windowOpen(int $companyId, string $number): bool
    {
        $since = now()->subHours(24)->addMinutes(5);

        return DB::table('whatsapp_chats')->where('company_id', $companyId)->where('number', $number)->where('direction', 'in')->where('created_at', '>=', $since)->exists()
            || DB::table('whatsapp_messages')->where('company_id', $companyId)->whereIn('from_number', [$number, '+' . $number])->where('is_sample', 0)->where('received_at', '>=', $since)->exists();
    }

    public static function optedOut(int $companyId, string $number): bool
    {
        return DB::table('whatsapp_optouts')->where('company_id', $companyId)->where('number', $number)->exists();
    }

    /** Has the template what the connection in use needs? */
    public static function approved(object $template, WaConfig $config): bool
    {
        return (bool) ($config->isTwilio() ? $template->twilio_sid : $template->meta_name);
    }

    /** The {fields} of a template, in the order WhatsApp counts them. @return string[] */
    public static function fields(string $body): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $body, $m);

        return array_values(array_unique($m[1]));
    }

    // ------------------------------------------------------------------ sending

    /**
     * @param object  $who  type, id, client_id of the lead / account (or, from PortalMessages, an employee / candidate / formlink)
     * @param ?string $text own words (within 24 hours) - or
     * @param ?object $template a whatsapp_templates row, filled from $context
     * @param ?string $autoKey an automatic message: sent once per key
     * @return ?object the message's row; null when this automatic message was already sent
     * @throws RuntimeException with the reason in plain words
     */
    public static function send(WaConfig $config, object $who, string $number, string $name, ?string $text, ?object $template, array $context, ?int $userId, ?string $autoKey = null): ?object
    {
        $cid = $config->companyId();

        if (!self::on($cid) || !$config->canSend()) {
            throw new RuntimeException(__('Sending on WhatsApp is switched off.'));
        }
        if (self::optedOut($cid, $number)) {
            throw new RuntimeException(__('This person answered STOP, so nothing is sent to them.'));
        }

        $open = self::windowOpen($cid, $number);
        $body = trim($template ? Engage::fill($template->body, $context) : (string) $text);

        if ($body === '') {
            throw new RuntimeException(__('Write the message.'));
        }
        if (mb_strlen($body) > WaSender::MAX) {
            throw new RuntimeException(__('Keep the message under :n characters.', ['n' => WaSender::MAX]));
        }
        if (!$open && !$template) {
            throw new RuntimeException(__('The client has not written in the last 24 hours, so WhatsApp takes only an approved template.'));
        }
        if (!$open && !self::approved($template, $config)) {
            throw new RuntimeException(__('This template has no approved ID for the WhatsApp connection in use.'));
        }

        // a personal link is sent, but not kept
        $kept = empty($who->secret) ? $body : str_replace($who->secret, '[personal link]', $body);

        // written first: an automatic message that is already there is not sent again
        $fresh = DB::table('whatsapp_chats')->insertOrIgnore(['company_id' => $cid, 'direction' => 'out', 'number' => $number, 'name' => mb_substr($name, 0, 150), 'subject_type' => $who->type,
            'subject_id' => $who->id, 'client_id' => $who->client_id, 'body' => $kept, 'template_id' => $template->id ?? null, 'auto_key' => $autoKey, 'provider' => $config->provider(),
            'status' => 'sending', 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        if (!$fresh) {
            return null;
        }

        $id = (int) DB::getPdo()->lastInsertId();

        try {
            $sender = new WaSender($config);
            $sent = $open ? $sender->text($number, $body)
                : $sender->template($number, $template, array_map(fn ($f) => $context[$f] ?? '', self::fields($template->body)));
            DB::table('whatsapp_chats')->where('id', $id)->update(['provider_id' => $sent, 'status' => 'sent', 'updated_at' => now()]);
        } catch (Throwable $e) {
            // the connection refused an automatic message: it did not go, so a later run may send it
            $e instanceof WaRefused && $autoKey ? DB::table('whatsapp_chats')->where('id', $id)->delete()
                : DB::table('whatsapp_chats')->where('id', $id)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);

            throw $e;
        }

        if (in_array($who->type, PortalMessages::PRIVATE, true)) {
            PortalMessages::timeline($cid, $who, 'WhatsApp to ' . $name . "\n" . $kept);
        } elseif ($autoKey) {
            // in the history, not an activity: a message nobody wrote is no contact by the owner
            DB::table('crm_audits')->insert(['company_id' => $cid, 'subject_type' => $who->type, 'subject_id' => $who->id, 'field' => 'whatsapp_sent',
                'note' => mb_substr('Automatic WhatsApp to ' . $name . ': ' . $body, 0, 250), 'user_id' => null, 'created_at' => now()]);
        } else {
            self::log($cid, $who, 'WhatsApp to ' . $name . ': ' . $body, $userId);
        }

        return DB::table('whatsapp_chats')->find($id);
    }

    private static function log(int $cid, object $who, string $summary, ?int $userId): void
    {
        if (in_array($who->type, PortalMessages::PRIVATE, true)) {
            PortalMessages::timeline($cid, $who, $summary);

            return;
        }

        DB::table('crm_activities')->insert(['company_id' => $cid, 'subject_type' => $who->type, 'subject_id' => $who->id, 'client_id' => $who->client_id, 'type' => 'whatsapp',
            'summary' => $summary, 'happened_at' => now(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ the webhook

    /** Meta's call: takes delivery reports and clients' messages out of it; the rest goes on to the business cards. */
    public static function meta(WaConfig $config, array $payload): array
    {
        if (!self::on($config->companyId())) {
            return $payload;
        }

        foreach ((array) ($payload['entry'] ?? []) as $e => $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $c => $change) {
                $value = (array) ($change['value'] ?? []);

                if (($change['field'] ?? '') !== 'messages' || (string) ($value['metadata']['phone_number_id'] ?? '') !== (string) $config->row->phone_number_id) {
                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $s) {
                    self::status($config->companyId(), (string) ($s['id'] ?? ''), (string) ($s['status'] ?? ''), $s['errors'][0]['error_data']['details'] ?? $s['errors'][0]['title'] ?? null);
                }

                if (empty($value['messages'])) {
                    continue;
                }

                $names = collect((array) ($value['contacts'] ?? []))->mapWithKeys(fn ($x) => [(string) ($x['wa_id'] ?? '') => (string) ($x['profile']['name'] ?? '')]);
                $left = [];

                foreach ((array) $value['messages'] as $m) {
                    $type = (string) ($m['type'] ?? '');
                    $file = in_array($type, ['image', 'document', 'audio', 'video'], true) ? (array) ($m[$type] ?? []) : [];
                    $text = $m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? $file['caption'] ?? '';

                    if (!self::receive($config, (string) ($m['from'] ?? ''), (string) ($m['id'] ?? ''), $type, (string) $text, $file['id'] ?? null, $file['filename'] ?? null, $names[(string) ($m['from'] ?? '')] ?? '')) {
                        $left[] = $m;
                    }
                }

                $payload['entry'][$e]['changes'][$c]['value']['messages'] = $left;
            }
        }

        return $payload;
    }

    /** Twilio's call (one message or one report). True = handled here. */
    public static function twilio(WaConfig $config, array $p): bool
    {
        if (!self::on($config->companyId()) || (string) ($p['AccountSid'] ?? '') !== (string) $config->row->twilio_account_sid) {
            return false;
        }

        $sid = (string) ($p['MessageSid'] ?? $p['SmsMessageSid'] ?? '');

        if (isset($p['MessageStatus']) && $p['MessageStatus'] !== 'received') {
            $code = (string) ($p['ErrorCode'] ?? '');
            self::status($config->companyId(), $sid, (string) $p['MessageStatus'], match ($code) {
                '' => null,
                '63016' => 'The client has not written in the last 24 hours: use an approved template.',
                '63015' => 'This number has not joined the Twilio test number yet.',
                '63024' => 'This number cannot get WhatsApp messages.',
                default => 'Twilio error ' . $code . '.',
            });

            return true;
        }

        $mime = strtolower(trim(explode(';', (string) ($p['MediaContentType0'] ?? ''))[0]));
        $media = (int) ($p['NumMedia'] ?? 0) > 0 && !empty($p['MediaUrl0']) ? (string) $p['MediaUrl0'] : null;
        $first = explode('/', $mime)[0];
        $type = !$media ? 'text' : (str_contains($mime, 'vcard') ? 'contacts' : (in_array($first, ['image', 'audio', 'video'], true) ? $first : 'document'));

        return self::receive($config, (string) ($p['WaId'] ?? $p['From'] ?? ''), $sid, $type, (string) ($p['Body'] ?? ''), $media, null, (string) ($p['ProfileName'] ?? ''));
    }

    private static function status(int $cid, string $id, string $status, ?string $error): void
    {
        $status = ['queued' => 'sending', 'accepted' => 'sending', 'undelivered' => 'failed'][$status] ?? $status;
        $row = $id === '' ? null : DB::table('whatsapp_chats')->where('company_id', $cid)->where('provider_id', $id)->where('direction', 'out')->first();

        if (!$row || $row->status === 'failed') {
            return;
        }

        if ($status === 'failed') {
            $error = $error ?: 'WhatsApp could not deliver it.';
            DB::table('whatsapp_chats')->where('id', $row->id)->update(['status' => 'failed', 'error' => mb_substr($error, 0, 500), 'updated_at' => now()]);

            if ($row->user_id) {
                Notices::send($row->user_id, 'client_whatsapp', 'WhatsApp not delivered: ' . $row->name, $error, self::url($row->subject_type, (int) $row->subject_id));
            }
        } elseif ((self::RANK[$status] ?? -1) > (self::RANK[$row->status] ?? 0)) {   // reports can come out of order
            DB::table('whatsapp_chats')->where('id', $row->id)->update(['status' => $status, 'updated_at' => now()]);
        }
    }

    /** A message from outside. True = from a known client (or already taken); false = not ours to take. */
    private static function receive(WaConfig $config, string $from, string $id, string $type, string $text, ?string $media, ?string $fileName, string $profile): bool
    {
        $cid = $config->companyId();
        $number = ContactMatch::digits($from);

        if (!$number || $id === '') {
            return false;
        }

        $word = mb_strtoupper(trim($text, " \t\n\r.!"));

        if (CardLeads::employeeFor($number, $cid)) {
            return self::stopWord($cid, $number, $word);   // the rest of an employee's messages are business cards
        }

        // the record we last wrote to this number about, else whoever has the number
        $last = DB::table('whatsapp_chats')->where('company_id', $cid)->where('number', $number)->where('direction', 'out')->where('created_at', '>=', now()->subDays(30))->orderByDesc('id')->first();
        $private = $last && in_array($last->subject_type, PortalMessages::PRIVATE, true);
        $who = ($private ? PortalMessages::person($last, $cid) : ($last && $last->subject_type ? ContactMatch::record($last->subject_type, (int) $last->subject_id, $cid) : null))
            ?? ContactMatch::byNumber($number, $cid);

        if (!$who) {
            return $private && self::stopWord($cid, $number, $word);
        }

        $name = $last->name ?? ($who->name ?: ($profile ?: '+' . $number));
        $what = ['image' => 'photo', 'document' => 'file', 'audio' => 'voice message', 'video' => 'video', 'contacts' => 'contact', 'location' => 'location', 'sticker' => 'sticker'][$type] ?? null;
        $body = trim(($what ? '[' . $what . '] ' : '') . mb_substr(trim($text), 0, 4000)) ?: '[' . ($type ?: 'message') . ']';
        $busy = DB::table('whatsapp_chats')->where('company_id', $cid)->where('number', $number)->where('direction', 'in')->where('created_at', '>=', now()->subMinutes(10))->exists();

        if (!DB::table('whatsapp_chats')->insertOrIgnore(['company_id' => $cid, 'direction' => 'in', 'number' => $number, 'name' => mb_substr($name, 0, 150), 'subject_type' => $who->type,
            'subject_id' => $who->id, 'client_id' => $who->client_id, 'body' => $body, 'provider' => $config->provider(), 'provider_id' => mb_substr($id, 0, 191), 'status' => 'received',
            'created_at' => now(), 'updated_at' => now()])) {
            return true;   // the same message again
        }

        DB::table('whatsapp_settings')->where('id', $config->row->id)->update(['last_webhook_at' => now()]);
        self::log($cid, $who, 'WhatsApp from ' . $name . ': ' . $body, null);

        $stop = self::stopWord($cid, $number, $word);

        $thanks = $stop || in_array($who->type, PortalMessages::PRIVATE, true) ? null : PortalMessages::meetingReply($cid, $who, $number, $name, $word);

        if ($thanks === null && $who->owner_id && !$busy) {   // several messages in a row: one notice
            Notices::send($who->owner_id, 'client_whatsapp', 'WhatsApp from ' . $name, Str::limit($body, 150), PortalMessages::url($who->type, $who->id));
        }

        if (!$stop && $thanks !== '') {
            app()->terminating(fn () => self::answer($config, $who, $number, $name, $id, $thanks));
        }

        if ($media && in_array($type, ['image', 'document'], true) && !in_array($who->type, PortalMessages::PRIVATE, true)) {
            app()->terminating(fn () => self::attach($config, $who, $media, $fileName, $name));   // after the answer has gone
        }

        return true;
    }

    /** STOP and START: kept for every message we send. True when it was one of them. */
    private static function stopWord(int $cid, string $number, string $word): bool
    {
        if (in_array($word, ['STOP', 'STOP ALL', 'STOPALL', 'UNSUBSCRIBE'], true)) {
            DB::table('whatsapp_optouts')->insertOrIgnore(['company_id' => $cid, 'number' => $number, 'created_at' => now()]);

            return true;
        }

        if (in_array($word, ['START', 'UNSTOP'], true)) {
            DB::table('whatsapp_optouts')->where('company_id', $cid)->where('number', $number)->delete();

            return true;
        }

        return false;
    }

    /** "Okay, we will reply soon" - not when we wrote to this person in the last 12 hours. No template: they just wrote to us. */
    private static function answer(WaConfig $config, object $who, string $number, string $name, string $id, ?string $thanks = null): void
    {
        $cid = $config->companyId();

        if ($thanks === null && ((string) CrmSettings::get('wa.answer.on', '0', $cid) !== '1' || DB::table('whatsapp_chats')->where('company_id', $cid)->where('number', $number)
            ->where('direction', 'out')->where('status', '!=', 'failed')->where('created_at', '>=', now()->subHours(12))->exists())) {
            return;
        }

        try {
            self::send($config, $who, $number, $name, $thanks ?? (string) CrmSettings::get('wa.answer.text', self::ANSWER, $cid), null, [], null, 'answer:' . sha1($id));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A client's photo or file, on the record's Files. */
    private static function attach(WaConfig $config, object $who, string $media, ?string $fileName, string $name): void
    {
        try {
            [$bytes, $mime] = WaApi::for($config)->media($media);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
                'application/zip' => 'zip', 'text/plain' => 'txt', 'text/csv' => 'csv'][strtolower(trim(explode(';', $mime)[0]))] ?? null;

            if (!$ext) {
                return;
            }

            $path = 'crm/' . $who->type . '/' . $who->id . '/' . Str::random(24) . '.' . $ext;
            Files::disk()->put($path, $bytes);
            DB::table('crm_files')->insert(['company_id' => $config->companyId(), 'subject_type' => $who->type, 'subject_id' => $who->id, 'category' => 'other',
                'name' => mb_substr(pathinfo((string) $fileName, PATHINFO_FILENAME) ?: 'WhatsApp from ' . $name, 0, 150) . '.' . $ext, 'path' => $path, 'size' => strlen($bytes), 'mime' => mb_substr($mime, 0, 120),
                'created_at' => now(), 'updated_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function url(?string $type, int $id): string
    {
        return $type === 'account' ? route('crm.accounts.show', $id) : route('crm.leads.show', $id);
    }
}
