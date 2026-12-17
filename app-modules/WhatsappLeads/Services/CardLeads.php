<?php

namespace AppModules\WhatsappLeads\Services;

use App\Models\User;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A business card sent to the company's WhatsApp number becomes a CRM lead.
 *
 *   receive()   stores each message of a webhook call (whatsapp_messages); the same message id is never stored twice
 *   process()   for one stored message:
 *     1. the sender's number is matched to an active employee (users.mobile, last 10 digits). No match = not taken.
 *     2. the card is read: a shared contact (vCard) directly; a photo or PDF through the AI (CardReader);
 *        a text gets the help reply (when replies are on)
 *     3. a lead is made with that employee as owner (and as who found it), source "WhatsApp business card",
 *        follow-up next working day, the card attached to the lead. A card whose email / number is already
 *        on a lead is not added again: the message is linked to that lead and noted on it.
 *     4. the employee gets a WhatsApp reply with the lead number (when replies are on)
 *
 * Runs with no one logged in: the company and the employee are set for the work, then let go.
 * Only reads HR data (users, employee_details).
 */
class CardLeads
{
    public const STATUSES = [
        'received' => ['Received', '#98a2b3'],
        'processing' => ['Reading', '#0ba5ec'],
        'lead_created' => ['Lead created', '#12b76a'],
        'duplicate' => ['Already a lead', '#0ba5ec'],
        'unknown_sender' => ['Not an employee', '#f79009'],
        'not_a_card' => ['No card', '#667085'],
        'missing_details' => ['Details missing', '#f79009'],
        'read_failed' => ['Could not read', '#f04438'],
    ];

    /** Message types that can carry a card. */
    private const CARD_TYPES = ['image', 'document', 'contacts'];

    // ------------------------------------------------------------------ webhook -> stored messages

    /** @return int[] ids of the messages stored now (repeats are skipped) */
    public static function receive(WaConfig $config, array $payload, bool $sample = false): array
    {
        $ids = [];

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }

                $value = (array) ($change['value'] ?? []);

                // another number of the same Meta app: not ours
                if (!$sample && (string) ($value['metadata']['phone_number_id'] ?? '') !== (string) $config->row->phone_number_id) {
                    continue;
                }

                $names = collect((array) ($value['contacts'] ?? []))->mapWithKeys(fn ($c) => [(string) ($c['wa_id'] ?? '') => (string) ($c['profile']['name'] ?? '')]);

                foreach ((array) ($value['messages'] ?? []) as $m) {
                    $waId = mb_substr((string) ($m['id'] ?? ''), 0, 191);
                    $type = mb_substr((string) ($m['type'] ?? 'unknown'), 0, 20);

                    if ($waId === '' || DB::table('whatsapp_messages')->where('company_id', $config->companyId())->where('wa_message_id', $waId)->exists()) {
                        continue;
                    }

                    $media = in_array($type, ['image', 'document'], true) ? (array) ($m[$type] ?? []) : [];
                    $body = $type === 'text' ? ($m['text']['body'] ?? null) : ($media['caption'] ?? null);

                    $ids[] = (int) DB::table('whatsapp_messages')->insertGetId([
                        'company_id' => $config->companyId(), 'wa_message_id' => $waId,
                        'from_number' => mb_substr(preg_replace('/[^\d+]/', '', (string) ($m['from'] ?? '')), 0, 30),
                        'sender_name' => mb_substr($names[(string) ($m['from'] ?? '')] ?? '', 0, 150) ?: null,
                        'type' => $type, 'media_id' => $media['id'] ?? null, 'mime' => isset($media['mime_type']) ? mb_substr($media['mime_type'], 0, 120) : null,
                        'body' => $body !== null ? mb_substr((string) $body, 0, 4000) : null,
                        'details' => $type === 'contacts' ? json_encode($m['contacts'] ?? [], JSON_UNESCAPED_UNICODE) : null,
                        'status' => 'received', 'is_sample' => $sample ? 1 : 0,
                        'received_at' => isset($m['timestamp']) && is_numeric($m['timestamp']) ? date('Y-m-d H:i:s', (int) $m['timestamp']) : now(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        if ($ids || !$sample) {
            DB::table('whatsapp_settings')->where('id', $config->row->id)->update(['last_webhook_at' => now()]);
        }

        return $ids;
    }

    /**
     * A Twilio webhook call (form fields; one message per call) stored the same way.
     * @return int[] the id of the message stored now (empty for a repeat, another account, or a delivery report)
     */
    public static function receiveTwilio(WaConfig $config, array $p, bool $sample = false): array
    {
        $sid = mb_substr((string) ($p['MessageSid'] ?? $p['SmsMessageSid'] ?? ''), 0, 191);

        // another Twilio account, or a delivery report (sent / delivered / read) instead of a message
        if (!$sample && (string) ($p['AccountSid'] ?? '') !== (string) $config->row->twilio_account_sid) {
            return [];
        }

        if ($sid === '' || (isset($p['MessageStatus']) && $p['MessageStatus'] !== 'received')
            || DB::table('whatsapp_messages')->where('company_id', $config->companyId())->where('wa_message_id', $sid)->exists()) {
            return [];
        }

        $mime = strtolower(trim(explode(';', (string) ($p['MediaContentType0'] ?? ''))[0]));
        $hasMedia = (int) ($p['NumMedia'] ?? 0) > 0 && !empty($p['MediaUrl0']);
        $type = !$hasMedia ? 'text'
            : (in_array($mime, ['text/vcard', 'text/x-vcard', 'text/directory'], true) ? 'contacts'
            : (str_starts_with($mime, 'image/') ? 'image' : ($mime === 'application/pdf' ? 'document' : (explode('/', $mime)[0] ?: 'unknown'))));
        $body = trim((string) ($p['Body'] ?? ''));

        $id = (int) DB::table('whatsapp_messages')->insertGetId([
            'company_id' => $config->companyId(), 'provider' => 'twilio', 'wa_message_id' => $sid,
            'from_number' => mb_substr(preg_replace('/[^\d]/', '', (string) ($p['WaId'] ?? $p['From'] ?? '')), 0, 30),
            'sender_name' => mb_substr((string) ($p['ProfileName'] ?? ''), 0, 150) ?: null,
            'type' => mb_substr($type, 0, 20), 'media_id' => $hasMedia ? mb_substr((string) $p['MediaUrl0'], 0, 500) : null,
            'mime' => $hasMedia && $mime !== '' ? mb_substr($mime, 0, 120) : null,
            'body' => $body !== '' ? mb_substr($body, 0, 4000) : null,
            'status' => 'received', 'is_sample' => $sample ? 1 : 0,
            'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        if (!$sample) {
            DB::table('whatsapp_settings')->where('id', $config->row->id)->update(['last_webhook_at' => now()]);
        }

        return [$id];
    }

    // ------------------------------------------------------------------ one message -> lead

    /**
     * @param ?array $sampleCard a fixed reading (no AI call): "Try a sample" and the tests
     * @param ?array $upload     [bytes, mime] of a card given on the page ("Try a sample"), instead of downloading it from WhatsApp
     */
    public static function process(int $messageId, ?array $sampleCard = null, ?array $upload = null, bool $again = false): object
    {
        $msg = DB::table('whatsapp_messages')->find($messageId);

        // a message is handled once; "Read it again" ($again) is only for one that did not become a lead
        if (!$msg || ($msg->status !== 'received' && !($again && !in_array($msg->status, ['lead_created', 'duplicate'], true)))) {
            return $msg;
        }

        // claim it, so a second run at the same moment leaves it alone
        if (!$again && !DB::table('whatsapp_messages')->where('id', $msg->id)->where('status', 'received')->update(['status' => 'processing', 'updated_at' => now()])) {
            return DB::table('whatsapp_messages')->find($msg->id);
        }
        $config = WaConfig::forCompany((int) $msg->company_id);

        return self::asCompany((int) $msg->company_id, function () use ($msg, $config, $sampleCard, $upload) {
            $employee = self::employeeFor($msg->from_number, (int) $msg->company_id);

            if (!$employee) {
                return self::done($msg, 'unknown_sender', 'The number ' . $msg->from_number . ' is not the mobile number of an active employee.');
            }

            DB::table('whatsapp_messages')->where('id', $msg->id)->update(['user_id' => $employee->id]);

            return self::asUser($employee, function () use ($msg, $config, $employee, $sampleCard, $upload) {
                try {
                    return self::handle($msg, $config, $employee, $sampleCard, $upload);
                } catch (Throwable $e) {
                    report($e);
                    $out = self::done($msg, 'read_failed', mb_substr($e->getMessage(), 0, 480));
                    self::reply($config, $msg, 'Sorry, the card could not be read: ' . mb_substr($e->getMessage(), 0, 200) . ' Please add the lead in the portal.');

                    return $out;
                }
            });
        });
    }

    private static function handle(object $msg, WaConfig $config, User $employee, ?array $sampleCard, ?array $upload = null): object
    {
        if (!in_array($msg->type, self::CARD_TYPES, true)) {
            $out = self::done($msg, 'not_a_card', $msg->type === 'text' ? 'A text message, no card.' : 'A ' . $msg->type . ' message, no card.');
            self::reply($config, $msg, 'Hello ' . $employee->name . '! Send a photo of a business card (or share a contact) to this number and it will be added to your CRM leads.');

            return $out;
        }

        $file = null;

        if ($msg->type === 'contacts' && ($msg->provider ?? 'meta') !== 'twilio') {
            // Meta: the contact's fields (on "Read it again" the card already read from them)
            $details = (array) json_decode((string) $msg->details, true);
            $card = array_is_list($details) ? self::fromContacts($details) : CardReader::clean($details);
        } elseif ($msg->type === 'contacts') {
            // Twilio: the contact comes as a vCard file
            [$vcard, $mime] = $upload ?: self::api($config, $msg)->media((string) $msg->media_id);
            if (!$msg->file_path) {
                self::keep($msg, $vcard, $mime ?: 'text/vcard');   // so "Read it again" needs no second download
            }
            $card = self::fromVcard($vcard);
        } elseif ($upload) {
            $file = self::keep($msg, $upload[0], $upload[1]);
            $card = $sampleCard !== null ? CardReader::clean($sampleCard) : CardReader::forCompany((int) $msg->company_id)->read($upload[0], $upload[1]);
        } elseif ($sampleCard !== null) {
            $card = CardReader::clean($sampleCard);
        } else {
            [$bytes, $mime] = self::api($config, $msg)->media((string) $msg->media_id);
            $file = self::keep($msg, $bytes, $mime);
            $card = CardReader::forCompany((int) $msg->company_id)->read($bytes, $mime);
        }

        DB::table('whatsapp_messages')->where('id', $msg->id)->update(['details' => json_encode($card, JSON_UNESCAPED_UNICODE)]);

        $person = trim(($card['first_name'] ?? '') . ' ' . ($card['last_name'] ?? ''));

        if (!$card['company_name'] && $person === '') {
            $out = self::done($msg, 'missing_details', 'No name or company could be read from the card.');
            self::reply($config, $msg, 'No name or company could be read from that card. Please send a clearer photo, or add the lead in the portal.');

            return $out;
        }

        if (!$card['email'] && !$card['phone'] && !$card['mobile']) {
            $out = self::done($msg, 'missing_details', 'No email or phone number could be read from the card.');
            self::reply($config, $msg, 'No email or phone number could be read from that card. Please send a clearer photo, or add the lead in the portal.');

            return $out;
        }

        $in = self::leadValues($card, $config, $employee, $msg);
        [$v, $errors] = Leads::validate($in);
        $v['sdr_id'] = $employee->id;   // who found it: the employee who sent the card

        if ($errors) {
            $out = self::done($msg, 'missing_details', implode(' ', array_unique(array_values($errors))));
            self::reply($config, $msg, 'The card was read but the lead could not be added: ' . implode(' ', array_unique(array_values($errors))));

            return $out;
        }

        $dup = Duplicates::check($v);

        if ($dup['block']) {
            $existing = self::existingLead($v);

            if ($existing) {
                Activities::add('lead', (int) $existing->id, $existing->client_id ? (int) $existing->client_id : null, [
                    'type' => Options::valid('activity_type', 'whatsapp') ? 'whatsapp' : 'note',
                    'summary' => 'Business card sent again on WhatsApp by ' . $employee->name . ($msg->body ? ': ' . $msg->body : '.'),
                    'outcome' => null, 'outcome_note' => null, 'next_action' => null, 'next_action_date' => null, 'happened_at' => now(), 'contact_ids' => [],
                ]);
            }

            $out = self::done($msg, 'duplicate', $dup['block'], $existing?->id);
            self::reply($config, $msg, 'Already in the CRM: ' . $dup['block']);

            return $out;
        }

        $id = Leads::save(null, $v, [], $dup['account']->user_id ?? null,
            $dup['warnings'] ? 'From a WhatsApp business card: ' . implode(' ', $dup['warnings']) : null);

        if ($file) {
            self::attach($id, $file, $employee);
        }

        Activities::add('lead', $id, $dup['account']->user_id ?? null, [
            'type' => Options::valid('activity_type', 'whatsapp') ? 'whatsapp' : 'note',
            'summary' => 'Business card received on WhatsApp from ' . $employee->name . ' (' . $msg->from_number . ')' . ($msg->body ? ': ' . $msg->body : '.'),
            'outcome' => null, 'outcome_note' => null, 'next_action' => null, 'next_action_date' => null, 'happened_at' => now(), 'contact_ids' => [],
        ]);

        $lead = DB::table('crm_leads')->find($id);
        $out = self::done($msg, 'lead_created', null, $id);
        self::reply($config, $msg, 'Lead ' . $lead->number . ' added for you: ' . trim(Leads::name($lead) . ', ' . $lead->company_name, ', ')
            . '. Follow up by ' . \Carbon\Carbon::parse($lead->next_action_date)->format('d M') . '. ' . route('crm.leads.show', $id));

        return $out;
    }

    /** The lead form's values from a card. */
    private static function leadValues(array $card, WaConfig $config, User $employee, object $msg): array
    {
        $first = $card['first_name'];
        $last = $card['last_name'] ?: $first;

        if (!$card['last_name']) {
            $first = null;
        }

        // the line the AI read from the card (2026-12-17), else the one set for WhatsApp leads, else the first
        $byCard = !empty($card['service_line']) && Options::valid('service_line', $card['service_line']);
        $line = $byCard ? $card['service_line'] : ($config->row->service_line && Options::valid('service_line', $config->row->service_line)
            ? $config->row->service_line : (array_key_first(Options::pairs('service_line')) ?? ''));

        $country = $card['country'] ? DB::table('countries')->where('nicename', $card['country'])->orWhere('name', strtoupper($card['country']))->orWhere('iso', strtoupper($card['country']))->value('id') : null;

        return [
            'first_name' => $first, 'last_name' => $last ?: 'Not on card', 'title' => $card['title'],
            'email' => $card['email'], 'phone' => $card['phone'] ? mb_substr($card['phone'], 0, 30) : null, 'mobile' => $card['mobile'] ? mb_substr($card['mobile'], 0, 30) : null,
            'company_name' => $card['company_name'] ?: 'Not on card', 'website' => $card['website'],
            'street' => $card['street'], 'city' => $card['city'], 'state' => $card['state'], 'postcode' => $card['postcode'],
            'service_line' => $line,
        ] + ($country ? ['country_id' => $country] : []) + [   // no country on the card: the lead is still made (the form asks for it)
            'source' => Options::valid('lead_source', 'whatsapp_card') ? 'whatsapp_card' : (Options::valid('lead_source', 'other') ? 'other' : (Options::of('lead_source')->first()->value ?? null)),
            'owner_id' => $employee->id,
            'next_action' => 'Call the contact from the business card',
            'next_action_date' => class_exists(\AppModules\CrmEngage\Services\MyDay::class) ? \AppModules\CrmEngage\Services\MyDay::nextWorkingDay()
                : now(company()->timezone)->addWeekday()->toDateString(),
            'description' => 'Business card sent on WhatsApp by ' . $employee->name . ' (' . $msg->from_number . ').' . ($byCard ? ' Service line chosen by AI from the card: check it.' : '') . ($msg->body ? "\n" . $msg->body : ''),
        ];
    }

    /** A shared contact (WhatsApp "contacts" message, the vCard fields). */
    public static function fromContacts(array $contacts): array
    {
        $c = (array) ($contacts[0] ?? []);
        $phones = collect((array) ($c['phones'] ?? []));
        $mobile = $phones->first(fn ($p) => in_array(strtoupper((string) ($p['type'] ?? '')), ['CELL', 'MOBILE', 'IPHONE'], true));
        $other = $phones->first(fn ($p) => $p !== $mobile);
        $addr = (array) (($c['addresses'] ?? [])[0] ?? []);

        return CardReader::clean([
            'first_name' => $c['name']['first_name'] ?? null,
            'last_name' => $c['name']['last_name'] ?? (isset($c['name']['first_name']) ? null : ($c['name']['formatted_name'] ?? null)),
            'title' => $c['org']['title'] ?? null, 'company_name' => $c['org']['company'] ?? null,
            'email' => $c['emails'][0]['email'] ?? null,
            'mobile' => $mobile['phone'] ?? ($other ? null : ($phones->first()['phone'] ?? null)),
            'phone' => $mobile ? ($other['phone'] ?? null) : null,
            'website' => isset($c['urls'][0]['url']) ? preg_replace('#^https?://#', '', $c['urls'][0]['url']) : null,
            'street' => $addr['street'] ?? null, 'city' => $addr['city'] ?? null, 'state' => $addr['state'] ?? null,
            'postcode' => $addr['zip'] ?? null, 'country' => $addr['country'] ?? null,
        ]);
    }

    /** A vCard (Twilio sends a shared contact as a .vcf file): the same fields as a card. */
    public static function fromVcard(string $vcard): array
    {
        $vcard = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $vcard));   // unfold long lines
        $out = ['first_name' => null, 'last_name' => null, 'title' => null, 'company_name' => null, 'email' => null, 'phone' => null, 'mobile' => null,
            'website' => null, 'street' => null, 'city' => null, 'state' => null, 'postcode' => null, 'country' => null];
        $fn = null;
        $unescape = fn ($v) => trim(str_replace(['\\,', '\\;', '\\n', '\\N', '\\\\'], [',', ';', ' ', ' ', '\\'], $v));

        foreach (explode("\n", $vcard) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$head, $value] = explode(':', $line, 2);
            $parts = explode(';', $head);
            $name = strtoupper(preg_replace('/^item\d+\./i', '', array_shift($parts)));
            $params = strtoupper(implode(';', $parts));

            if (str_contains($params, 'QUOTED-PRINTABLE')) {
                $value = quoted_printable_decode($value);
            }

            switch ($name) {
                case 'N':
                    $n = array_map($unescape, explode(';', $value) + [null, null]);
                    $out['last_name'] = $out['last_name'] ?: ($n[0] ?: null);
                    $out['first_name'] = $out['first_name'] ?: ($n[1] ?: null);
                    break;
                case 'FN':
                    $fn = $unescape($value);
                    break;
                case 'ORG':
                    $out['company_name'] = $out['company_name'] ?: ($unescape(explode(';', $value)[0]) ?: null);
                    break;
                case 'TITLE':
                    $out['title'] = $out['title'] ?: ($unescape($value) ?: null);
                    break;
                case 'EMAIL':
                    $out['email'] = $out['email'] ?: ($unescape($value) ?: null);
                    break;
                case 'URL':
                    $out['website'] = $out['website'] ?: (preg_replace('#^https?://#i', '', $unescape($value)) ?: null);
                    break;
                case 'TEL':
                    $tel = $unescape(preg_replace('/^tel:/i', '', $value));
                    if (preg_match('/CELL|MOBILE|IPHONE/', $params) && !$out['mobile']) {
                        $out['mobile'] = $tel;
                    } elseif (!$out['phone']) {
                        $out['phone'] = $tel;
                    }
                    break;
                case 'ADR':
                    if (!$out['city'] && !$out['street']) {
                        $a = array_map($unescape, explode(';', $value) + array_fill(0, 7, ''));
                        [$out['street'], $out['city'], $out['state'], $out['postcode'], $out['country']] = [$a[2] ?: null, $a[3] ?: null, $a[4] ?: null, $a[5] ?: null, $a[6] ?: null];
                    }
                    break;
            }
        }

        // one number only: it is the mobile
        if (!$out['mobile'] && $out['phone']) {
            [$out['mobile'], $out['phone']] = [$out['phone'], null];
        }

        if (!$out['first_name'] && !$out['last_name'] && $fn) {
            $out['last_name'] = $fn;
        }

        return CardReader::clean($out);
    }

    // ------------------------------------------------------------------ helpers

    /** The API the message came in through (a Twilio card is fetched from Twilio even after a switch to Meta). */
    private static function api(WaConfig $config, object $msg): WaApi|TwilioApi
    {
        return ($msg->provider ?? 'meta') === 'twilio' ? new TwilioApi($config) : new WaApi($config);
    }

    /** The active employee whose mobile number ends with the same 10 digits; none when two people share it. */
    public static function employeeFor(string $number, int $companyId): ?User
    {
        $last = substr(preg_replace('/\D/', '', $number), -10);

        if (strlen($last) < 10) {
            return null;
        }

        $ids = DB::table('users as u')->join('employee_details as e', 'e.user_id', '=', 'u.id')
            ->where('u.company_id', $companyId)->where('u.status', 'active')->where('u.mobile', 'like', '%' . substr($last, -4))
            ->get(['u.id', 'u.mobile'])
            ->filter(fn ($u) => substr(preg_replace('/\D/', '', (string) $u->mobile), -10) === $last)
            ->pluck('id')->unique();

        return $ids->count() === 1 ? User::find($ids->first()) : null;
    }

    private static function existingLead(array $v): ?object
    {
        $q = DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at');

        if ($v['email']) {
            if ($l = (clone $q)->whereRaw('LOWER(email) = ?', [$v['email']])->orderByDesc('id')->first()) {
                return $l;
            }
        }

        foreach (array_filter([$v['mobile'], $v['phone']]) as $p) {
            $last = substr(preg_replace('/\D/', '', $p), -10);

            if (strlen($last) >= 8) {
                $hit = (clone $q)->where(fn ($w) => $w->where('mobile', 'like', '%' . substr($last, -4))->orWhere('phone', 'like', '%' . substr($last, -4)))
                    ->get()->first(fn ($l) => in_array($last, [substr(preg_replace('/\D/', '', (string) $l->mobile), -10), substr(preg_replace('/\D/', '', (string) $l->phone), -10)], true));

                if ($hit) {
                    return $hit;
                }
            }
        }

        return null;
    }

    /** The card file, kept privately: storage/app/whatsapp/<company>/<year-month>/. */
    private static function keep(object $msg, string $bytes, string $mime): array
    {
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf', 'text/vcard' => 'vcf', 'text/x-vcard' => 'vcf'][strtolower(explode(';', $mime)[0])] ?? 'bin';
        $path = 'whatsapp/' . $msg->company_id . '/' . now()->format('Y-m') . '/' . Str::random(24) . '.' . $ext;
        \AppModules\Crm\Services\Files::disk()->put($path, $bytes);
        DB::table('whatsapp_messages')->where('id', $msg->id)->update(['file_path' => $path, 'mime' => mb_substr($mime, 0, 120)]);

        return ['path' => $path, 'mime' => $mime, 'size' => strlen($bytes), 'ext' => $ext];
    }

    /** The card on the lead's Files tab (a copy under the lead's folder). */
    private static function attach(int $leadId, array $file, User $employee): void
    {
        $disk = \AppModules\Crm\Services\Files::disk();
        $to = 'crm/lead/' . $leadId . '/' . Str::random(24) . '.' . $file['ext'];
        $disk->copy($file['path'], $to);
        $category = Options::valid('file_category', 'business_card') ? 'business_card' : (Options::valid('file_category', 'other') ? 'other' : (Options::of('file_category')->first()->value ?? 'other'));

        DB::table('crm_files')->insert([
            'company_id' => company()->id, 'subject_type' => 'lead', 'subject_id' => $leadId, 'category' => $category,
            'name' => 'Business card (WhatsApp).' . $file['ext'], 'path' => $to, 'size' => $file['size'], 'mime' => mb_substr($file['mime'], 0, 120),
            'uploaded_by' => $employee->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::event('lead', $leadId, 'file_added', 'Business card (WhatsApp)');
    }

    private static function done(object $msg, string $status, ?string $note, ?int $leadId = null): object
    {
        DB::table('whatsapp_messages')->where('id', $msg->id)->update([
            'status' => $status, 'note' => $note !== null ? mb_substr($note, 0, 500) : null, 'lead_id' => $leadId, 'processed_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('whatsapp_messages')->find($msg->id);
    }

    /** A WhatsApp answer to the employee, when replies are on; a failure is noted, never thrown. Samples never send. */
    private static function reply(WaConfig $config, object $msg, string $text): void
    {
        if (!$config->row->reply_enabled || $msg->is_sample || ($msg->provider ?? 'meta') !== $config->provider() || !$config->canSend()) {
            return;
        }

        try {
            self::api($config, $msg)->sendText($msg->from_number, $text);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Run as the company (no one is logged in on the webhook), then let it go. */
    public static function asCompany(int $companyId, callable $fn)
    {
        $had = session()->has('company');
        $before = session('company');
        session(['company' => \App\Models\Company::find($companyId)]);

        try {
            return $fn();
        } finally {
            $had ? session(['company' => $before]) : session()->forget('company');
        }
    }

    /** Run as the employee, so the lead and its history say who added it. */
    private static function asUser(User $user, callable $fn)
    {
        $guard = Auth::guard();
        $before = $guard->user();
        $hadUser = session()->has('user');
        $beforeSession = session('user');
        $guard->setUser($user);
        session(['user' => $user]);

        try {
            return $fn();
        } finally {
            $hadUser ? session(['user' => $beforeSession]) : session()->forget('user');

            if ($before) {
                $guard->setUser($before);
            } else {
                $guard->forgetUser();
            }
        }
    }
}
