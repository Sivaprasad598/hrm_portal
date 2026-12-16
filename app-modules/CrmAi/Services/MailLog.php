<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\ContactMatch;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\RecruitPlus\Services\GraphMailbox;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webklex\PHPIMAP\Message;

/**
 * Saves e-mails with clients on their lead or account (CRM Settings -> AI helpers -> Client e-mails; off until switched
 * on): received ones from the mailbox's folder, sent ones from its Sent folder. With Microsoft 365 also from the
 * salespeople's own mailboxes the admin allowed. An e-mail is looked at by its addresses first; only one from or to a
 * known lead or client is opened and kept, everything else is left alone. Uses no AI; the mailboxes are only read.
 * Runs with the enquiry mailbox, every 15 minutes. Added 2026-12-16.
 */
class MailLog
{
    /** Most e-mails kept from one folder in one run. */
    public const BATCH = 100;

    /** Same address asked many times in a run. */
    private array $known = [];

    private array $out = ['in' => 0, 'out' => 0];

    /** @return array{on: bool, sent: string, more: string[], at: array, last_result: string} */
    public static function settings(?int $cid = null): array
    {
        $g = fn ($k, $d = '') => (string) CrmSettings::get('mail_log.' . $k, $d, $cid);

        return ['on' => $g('on', '0') === '1', 'sent' => $g('sent'), 'more' => array_values(array_filter(array_map('trim', explode(',', $g('more'))))),
            'at' => (array) json_decode($g('at', '{}'), true), 'last_result' => $g('last_result')];
    }

    /** Switched on, and the mailbox connection is complete (reading enquiries from it may be off). */
    public static function ready(?int $cid = null): bool
    {
        $s = Inbox::settings($cid);

        return self::settings($cid)['on'] && $s['username'] !== '' && (InboxMicrosoft::on($cid) ? InboxMicrosoft::ready($cid) : $s['host'] !== '' && $s['has_password']);
    }

    /** What was entered, checked. @return array{0: array, 1: array} values to save, errors by field */
    public static function input(\Illuminate\Http\Request $request, bool $microsoft): array
    {
        $more = array_values(array_unique(array_filter(array_map(fn ($x) => mb_strtolower(trim($x)), preg_split('/[,;\s]+/', (string) $request->mail_log_more)))));
        $errors = [];

        foreach ($more as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $errors['mail_log_more'] = __('This is not an e-mail address:') . ' ' . $address;
            }
        }

        if (count($more) > 30) {
            $errors['mail_log_more'] = __('At most 30 mailboxes.');
        }
        if ($request->boolean('mail_log_on') && trim((string) $request->mail_username) === '') {
            $errors['mail_username'] = __('Enter the mailbox address.');
        }

        return [['mail_log.on' => $request->boolean('mail_log_on') ? '1' : '0', 'mail_log.sent' => mb_substr(trim((string) $request->mail_log_sent), 0, 120),
            // the field is on the page only for Microsoft 365
            ] + ($microsoft ? ['mail_log.more' => implode(',', $more)] : []), $errors];
    }

    /** Read every folder once. Needs the company in the session. @return array{in: int, out: int} */
    public static function run(): array
    {
        return (new self())->go();
    }

    private function go(): array
    {
        $s = Inbox::settings();
        $log = self::settings();
        $problems = [];
        $at = $log['at'];

        $folders = InboxMicrosoft::on() ? $this->microsoft($s, $log) : $this->imap($s, $log);

        foreach ($folders as $key => [$box, $read]) {
            $started = now()->toDateTimeString();
            // a day again each time: an e-mail can arrive late; what is already kept is skipped
            $since = isset($at[$key]) ? now()->parse($at[$key])->subDay() : now()->subDays($s['lookback'])->startOfDay();

            try {
                if ($read($since)) {
                    $at[$key] = $started;
                }
            } catch (\Throwable $e) {   // one mailbox that fails does not stop the others
                $problems[] = $box . ': ' . __($e->getMessage());
            }
        }

        CrmSettings::put(['mail_log.at' => json_encode(array_intersect_key($at, $folders)),
            'mail_log.last_result' => mb_substr(__(':in received and :out sent e-mails saved.', $this->out) . ($problems ? ' ' . implode(' ', $problems) : ''), 0, 1000)]);

        return $this->out;
    }

    // ------------------------------------------------------------------ the mailboxes

    /** @return array<string, array{0: string, 1: callable}> */
    private function microsoft(array $s, array $log): array
    {
        $ms = InboxMicrosoft::settings();

        try {
            $secret = Crypt::decryptString((string) CrmSettings::get('ai.mail.ms_secret', ''));
        } catch (\Throwable) {
            throw new \RuntimeException(__('Save the client secret again.'));
        }

        $folders = [];

        foreach (array_unique([mb_strtolower($s['username']), ...$log['more']]) as $i => $address) {
            $box = new GraphMailbox($ms['tenant'], $ms['client'], $secret, $address);

            // the set folder is the main mailbox's; a person's mailbox has an Inbox and a Sent Items
            foreach (['in' => $i === 0 ? $s['folder'] : 'INBOX', 'out' => $i === 0 && $log['sent'] !== '' ? $log['sent'] : 'Sent Items'] as $way => $name) {
                $folders[md5($address . '|' . $way . '|' . $name)] = [$address, function ($since) use ($box, $name, $way, $address) {
                    $folder = $box->folder($name) ?? throw new \RuntimeException('Connected, but that folder was not found.');
                    $n = 0;

                    foreach ($box->messages($folder['id'], $since) as $m) {
                        $hits = $this->hits($way === 'in' ? [$m['from_email']] : $m['to'], $address);

                        if (!$hits || $this->kept($m['external_id'])) {
                            continue;
                        }
                        if ($text = $box->read($m['id'], false)) {
                            $this->keep($hits, $way, $address, $m['external_id'], $m['subject'], $text['body'], $m['received_at']);
                        }
                        if (++$n >= self::BATCH) {
                            return false;
                        }
                    }

                    return true;
                }];
            }
        }

        return $folders;
    }

    /** @return array<string, array{0: string, 1: callable}> */
    private function imap(array $s, array $log): array
    {
        $folders = [];

        foreach (array_filter(['in' => $s['folder'], 'out' => $log['sent']]) as $way => $name) {
            $folders[md5($s['username'] . '|' . $way . '|' . $name)] = [$s['username'] . ' ' . $name, function ($since) use ($s, $name, $way) {
                $client = Inbox::client();
                $client->connect();

                try {
                    $folder = $client->getFolderByPath($name) ?? throw new \RuntimeException('Connected, but that folder was not found.');
                    $n = 0;

                    // the headers first; the text only of those to keep
                    foreach ($folder->query()->since($since->copy()->startOfDay())->leaveUnread()->setFetchBody(false)->softFail()->get() as $head) {
                        $people = $way === 'in' ? [$head->getFrom()] : [$head->getTo(), $head->getCc()];
                        $hits = $this->hits(collect($people)->flatMap(fn ($a) => collect($a?->toArray() ?? [])->map(fn ($p) => (string) ($p->mail ?? '')))->all(), $s['username']);
                        $id = $hits ? Inbox::mail($head)['message_id'] : '';

                        if (!$hits || $this->kept($id)) {
                            continue;
                        }

                        $mail = Inbox::mail($folder->query()->leaveUnread()->setFetchBody(true)->getMessageByUid($head->getUid()));
                        $this->keep($hits, $way, $s['username'], $id, $mail['subject'], $mail['body'], $mail['received_at']);

                        if (++$n >= self::BATCH) {
                            return false;
                        }
                    }

                    return true;
                } finally {
                    $client->disconnect();
                }
            }];
        }

        return $folders;
    }

    // ------------------------------------------------------------------ one e-mail

    /** The leads / accounts these addresses belong to (at most 5). */
    private function hits(array $addresses, string $own): array
    {
        $hits = [];

        foreach (array_unique(array_map(fn ($a) => mb_strtolower(trim((string) $a)), $addresses)) as $a) {
            if ($a === '' || $a === mb_strtolower($own) || collect(Inbox::SKIP)->contains(fn ($w) => str_contains(strstr($a, '@', true) ?: $a, $w))) {
                continue;
            }

            $who = $this->known[$a] ??= ContactMatch::byEmail($a, (int) company()->id) ?? false;

            if ($who) {
                $hits[$who->type . $who->id] ??= $who;
            }
        }

        return array_slice($hits, 0, 5);
    }

    private function kept(string $id): bool
    {
        return DB::table('crm_saved_mails')->where('company_id', company()->id)->where('message_id', mb_substr($id, 0, 191))->exists();
    }

    private function keep(array $hits, string $way, string $mailbox, string $id, string $subject, string $body, $at): void
    {
        $cid = (int) company()->id;
        $fresh = DB::table('crm_saved_mails')->insertOrIgnore(['company_id' => $cid, 'message_id' => mb_substr($id, 0, 191), 'mailbox' => mb_substr($mailbox, 0, 191), 'direction' => $way, 'created_at' => now()]);

        if (!$fresh) {
            return;   // the same e-mail in a colleague's mailbox
        }

        $at = \Illuminate\Support\Carbon::parse($at)->setTimezone(config('app.timezone'));
        $subject = trim($subject) ?: '(no subject)';
        // sent from a person's own mailbox: their activity
        $by = $way === 'out' ? DB::table('users')->where('company_id', $cid)->where('email', mb_strtolower($mailbox))->where('status', 'active')->value('id') : null;

        foreach ($hits as $who) {
            DB::table('crm_activities')->insert(['company_id' => $cid, 'subject_type' => $who->type, 'subject_id' => $who->id, 'client_id' => $who->client_id, 'type' => 'email',
                'summary' => ($way === 'in' ? 'E-mail from ' : 'E-mail to ') . $who->name . ': ' . $subject . "\n\n" . self::tidy($body), 'happened_at' => $at, 'created_by' => $by,
                'created_at' => now(), 'updated_at' => now()]);

            // no flood of notices for the older mail of the first run
            if ($way === 'in' && $who->owner_id && $at->gt(now()->subDay())) {
                Notices::send($who->owner_id, 'client_mail', 'E-mail from ' . $who->name, $who->label . ': ' . $subject,
                    $who->type === 'lead' ? route('crm.leads.show', $who->id) : route('crm.accounts.show', $who->id));
            }
        }

        $this->out[$way]++;
    }

    /** What was written this time: without the earlier e-mails quoted under it, and not endless. */
    public static function tidy(string $body): string
    {
        $body = str_replace("\r", '', $body);
        $own = preg_split('/^(?:-{2,}\s*Original Message\s*-{2,}|_{20,}|On .{5,200}wrote:|From:\s.+\n(?:Sent|Date|To):\s.+|>.*)$/miu', $body, 2)[0];
        $own = trim($own) !== '' ? $own : $body;   // a forwarded e-mail has nothing above it

        return \Illuminate\Support\Str::limit(trim(preg_replace("/\n{3,}/", "\n\n", $own)), 3000);
    }
}
