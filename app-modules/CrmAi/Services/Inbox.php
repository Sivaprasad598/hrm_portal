<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\CrmSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Enquiry mailbox (phase 3): reads the sales mailbox (CRM Settings -> AI helpers) and keeps each new enquiry on the
 * AI desk with the lead details found in it (AI, or the plain reader). A person opens it as a new lead (the lead form
 * comes filled, to check) or ignores it - nothing becomes a lead on its own. Mail from a known lead's address is
 * marked "already a lead". The mailbox is only read: nothing is marked read, moved or deleted. Added 2026-12-13.
 */
class Inbox
{
    public const BATCH = 50;

    /** Senders never treated as enquiries. */
    public const SKIP = ['noreply', 'no-reply', 'donotreply', 'do-not-reply', 'mailer-daemon', 'postmaster', 'notifications', 'newsletter', 'bounce'];

    public static function settings(?int $cid = null): array
    {
        $g = fn ($k, $d = '') => CrmSettings::get('ai.mail.' . $k, $d, $cid);

        return ['on' => (string) $g('on', '0') === '1', 'host' => (string) $g('host'), 'port' => (int) ($g('port', 993) ?: 993), 'encryption' => (string) ($g('encryption', 'ssl') ?: 'ssl'),
            'username' => (string) $g('username'), 'has_password' => (string) $g('password') !== '', 'folder' => (string) ($g('folder', 'INBOX') ?: 'INBOX'),
            'lookback' => max(1, (int) $g('lookback', 3)), 'ignore' => (string) $g('ignore'), 'last_fetched' => (string) $g('last_fetched'), 'last_result' => (string) $g('last_result')];
    }

    public static function ready(?int $cid = null): bool
    {
        $s = self::settings($cid);

        if (InboxMicrosoft::on($cid)) {
            return $s['on'] && $s['username'] !== '' && InboxMicrosoft::ready($cid);
        }

        return $s['on'] && $s['host'] !== '' && $s['username'] !== '' && $s['has_password'];
    }

    public static function client(): Client
    {
        $s = self::settings();
        $ssl = [];
        if (!ini_get('openssl.cafile') && class_exists(\Composer\CaBundle\CaBundle::class)) {
            $ssl['cafile'] = \Composer\CaBundle\CaBundle::getSystemCaRootBundlePath();
        }
        try {
            $password = Crypt::decryptString((string) CrmSettings::get('ai.mail.password', ''));
        } catch (\Throwable) {
            throw new \RuntimeException(__('Save the mailbox password again.'));
        }

        return (new ClientManager())->make(['host' => $s['host'], 'port' => $s['port'], 'encryption' => $s['encryption'], 'validate_cert' => true,
            'username' => $s['username'], 'password' => $password, 'protocol' => 'imap', 'timeout' => 30, 'ssl_options' => $ssl]);
    }

    /** Connect and count, to prove the settings. */
    public static function test(): string
    {
        if (InboxMicrosoft::on()) {
            $s = self::settings();

            return __('Connected. :n e-mails in the last :days days.', ['n' => InboxMicrosoft::count($s, now()->subDays($s['lookback'])->startOfDay()), 'days' => $s['lookback']]);
        }
        $client = self::client();
        $client->connect();
        try {
            $folder = $client->getFolderByPath(self::settings()['folder']);
            if (!$folder) {
                throw new \RuntimeException(__('Connected, but that folder was not found.'));
            }
            $n = $folder->query()->since(now()->subDays(self::settings()['lookback'])->startOfDay())->leaveUnread()->setFetchBody(false)->softFail()->get()->count();

            return __('Connected. :n e-mails in the last :days days.', ['n' => $n, 'days' => self::settings()['lookback']]);
        } finally {
            $client->disconnect();
        }
    }

    /** Read new mail into the inbox. @return array{read: int, added: int, skipped: int, duplicate: int} */
    public static function fetch(): array
    {
        $s = self::settings();
        $since = $s['last_fetched'] ? now()->parse($s['last_fetched'])->subDay() : now()->subDays($s['lookback']);
        $out = ['read' => 0, 'added' => 0, 'skipped' => 0, 'duplicate' => 0];
        $full = false;
        if (InboxMicrosoft::on()) {
            $known = fn ($id) => DB::table('crm_ai_inbox')->where('company_id', company()->id)->where('message_id', $id)->exists();
            foreach (InboxMicrosoft::mails($s, $since->startOfDay(), $known) as $mail) {
                $out['read']++;
                $out[self::take($mail)]++;
                if ($out['read'] >= self::BATCH) {
                    $full = true;
                    break;
                }
            }

            return self::fetched($out, $full);
        }
        $client = self::client();
        $client->connect();
        try {
            $folder = $client->getFolderByPath($s['folder']);
            if (!$folder) {
                throw new \RuntimeException(__('Connected, but that folder was not found.'));
            }
            foreach ($folder->query()->since($since->startOfDay())->leaveUnread()->setFetchBody(true)->softFail()->get() as $m) {
                if ($out['read'] >= self::BATCH) {
                    $full = true;
                    break;
                }
                $mail = self::mail($m);
                if (DB::table('crm_ai_inbox')->where('company_id', company()->id)->where('message_id', $mail['message_id'])->exists()) {
                    continue;
                }
                $out['read']++;
                $out[self::take($mail)]++;
            }
        } finally {
            $client->disconnect();
        }

        return self::fetched($out, $full);
    }

    private static function fetched(array $out, bool $full): array
    {
        $put = ['ai.mail.last_result' => __(':read read, :added new enquiries, :duplicate from known leads, :skipped skipped.', $out)];
        if (!$full) {
            $put['ai.mail.last_fetched'] = now()->toDateTimeString();
        }
        CrmSettings::put($put);

        return $out;
    }

    /** @return array{message_id: string, from_email: string, from_name: ?string, subject: string, body: string, received_at: mixed} */
    public static function mail(Message $m): array
    {
        $from = $m->getFrom()->first();
        $id = trim((string) $m->getMessageId()->toString(), " <>\t\n") ?: 'nomid-' . sha1(($from->mail ?? '') . '|' . $m->getSubject()->toString() . '|' . $m->getDate()->toString());
        if ($m->hasTextBody()) {
            $body = $m->getTextBody();
        } else {
            $html = $m->hasHTMLBody() ? $m->getHTMLBody() : '';
            $body = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/tr)[^>]*>/i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        try {
            $at = $m->getDate()->toDate();
        } catch (\Throwable) {
            $at = now();
        }

        return ['message_id' => mb_substr($id, 0, 191), 'from_email' => mb_strtolower((string) ($from->mail ?? '')), 'from_name' => $from->personal ?? null,
            'subject' => (string) $m->getSubject()->toString(), 'body' => trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', (string) $body))), 'received_at' => $at];
    }

    /** Keep one e-mail: skipped / duplicate / added. */
    public static function take(array $mail): string
    {
        $s = self::settings();
        $from = mb_strtolower(trim((string) $mail['from_email']));
        $ignore = array_filter(array_map(fn ($x) => mb_strtolower(trim($x)), explode(',', $s['ignore'])));
        $skip = $from === '' || $from === mb_strtolower($s['username'])
            || collect(self::SKIP)->contains(fn ($w) => str_contains(strstr($from, '@', true) ?: $from, $w))
            || collect($ignore)->contains(fn ($w) => $w !== '' && str_contains($from, $w));
        $row = ['company_id' => company()->id, 'message_id' => $mail['message_id'], 'from_email' => mb_substr($from, 0, 191) ?: null,
            'from_name' => $mail['from_name'] ? mb_substr($mail['from_name'], 0, 191) : null, 'subject' => mb_substr((string) $mail['subject'], 0, 255),
            'body' => mb_substr((string) $mail['body'], 0, 60000), 'received_at' => $mail['received_at'] ?? now(), 'created_at' => now(), 'updated_at' => now()];
        if ($skip) {
            DB::table('crm_ai_inbox')->insert($row + ['status' => 'ignored', 'mode' => 'basic']);

            return 'skipped';
        }
        $lead = DB::table('crm_leads')->where('company_id', company()->id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('email', $from)->orWhere('email2', $from))->orderByDesc('id')->first(['id', 'status']);
        // saved on the open lead with a notice to its owner (MailLog): nothing to decide here, and no AI needed
        if ($lead && MailLog::ready() && in_array($lead->status, \AppModules\CrmLeads\Services\Leads::OPEN, true)) {
            DB::table('crm_ai_inbox')->insert($row + ['mode' => 'basic', 'status' => 'lead', 'lead_id' => $lead->id]);

            return 'duplicate';
        }
        $text = 'From: ' . trim(($mail['from_name'] ?? '') . ' <' . $from . '>') . "\nSubject: " . $mail['subject'] . "\n\n" . mb_substr((string) $mail['body'], 0, 20000);
        try {
            $r = Fill::lead($text, null, 'inbox');
        } catch (\Throwable $e) {
            $r = ['fields' => [], 'mode' => 'basic'];
        }
        $fields = $r['fields'];
        $fields['email'] ??= $from;
        $fields['source'] ??= 'email_enquiry';
        DB::table('crm_ai_inbox')->insert($row + ['fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'mode' => $r['mode'],
            'status' => $lead ? 'duplicate' : 'new', 'lead_id' => $lead->id ?? null]);

        return $lead ? 'duplicate' : 'added';
    }

    /** Enquiries for the desk; rows opened as a lead are linked to it once the lead exists (same e-mail). */
    public static function rows(string $status = 'new'): \Illuminate\Support\Collection
    {
        $cid = company()->id;
        foreach (DB::table('crm_ai_inbox')->where('company_id', $cid)->where('status', 'lead')->whereNull('lead_id')->whereNotNull('from_email')->get(['id', 'from_email', 'handled_at']) as $r) {
            if ($id = DB::table('crm_leads')->where('company_id', $cid)->where('email', $r->from_email)->where('created_at', '>=', $r->handled_at)->value('id')) {
                DB::table('crm_ai_inbox')->where('id', $r->id)->update(['lead_id' => $id]);
            }
        }

        return DB::table('crm_ai_inbox as i')->leftJoin('crm_leads as l', 'l.id', '=', 'i.lead_id')->leftJoin('users as u', 'u.id', '=', 'i.handled_by')
            ->where('i.company_id', $cid)->when($status === 'new', fn ($q) => $q->whereIn('i.status', ['new', 'duplicate']), fn ($q) => $q->whereIn('i.status', ['lead', 'ignored']))
            ->orderByDesc('i.received_at')->limit(200)->get(['i.*', 'l.number as lead_number', 'l.company_name as lead_company', 'u.name as handled_name']);
    }
}
