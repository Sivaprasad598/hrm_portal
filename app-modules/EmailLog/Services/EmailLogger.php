<?php

namespace AppModules\EmailLog\Services;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Writes one line per email the portal sends (email_logs). A line starts as "failed" when the email is handed to the
 * mail server (or "blocked" when sending is switched off) and turns "sent" when the server takes it; a refusal from
 * Microsoft 365 is written on it in plain words. The text is kept to look at, except for emails that hold a password,
 * a code or a private link; long tokens in links are masked in every email. Never stops an email: a problem here is
 * swallowed.
 */
class EmailLogger
{
    public const HEADER = 'X-Portal-Email-Log';

    /** Emails whose text is never kept (passwords, sign-in codes, reset links, private form links). */
    public const HIDDEN = ['ResetPassword', 'MobilePasswordResetCode', 'TwoFactorCode', 'NewUser', 'JoiningFormNotice'];

    /** Written on the Email Log page. */
    public const MANUAL = 'ComposedEmail';

    private const MAX_BODY = 300000;

    public static function sending(MessageSending $event): void
    {
        rescue(function () use ($event) {
            $message = $event->message;

            if (!$message instanceof Email || $message->getHeaders()->has(self::HEADER)) {
                return;
            }

            $class = (string) ($event->data['__laravel_notification'] ?? $event->data['__laravel_mailable'] ?? '');
            $type = $class !== '' ? class_basename($class) : null;
            $hidden = in_array($type, self::HIDDEN, true);
            $blocked = !config('mail.sending_enabled');

            $id = DB::table('email_logs')->insertGetId([
                'company_id' => self::company(),
                'user_id' => auth()->check() ? (int) auth()->id() : null,
                'manual' => $type === self::MANUAL,
                'type' => $type ? mb_substr($type, 0, 120) : null,
                'from_email' => mb_substr(self::addresses($message->getFrom()), 0, 191) ?: null,
                'to_emails' => self::addresses($message->getTo()) ?: null,
                'cc_emails' => self::addresses(array_merge($message->getCc(), $message->getBcc())) ?: null,
                'subject' => mb_substr((string) $message->getSubject(), 0, 255),
                'body' => $hidden ? null : self::body($message),
                'body_hidden' => $hidden,
                'attachments' => self::attachments($message),
                'status' => $blocked ? 'blocked' : 'failed',
                'error' => $blocked ? 'Email sending is switched off on this server (MAIL_SENDING_ENABLED).' : 'No answer from the mail server.',
                'mailer' => mb_substr((string) config('mail.default'), 0, 30),
                'created_at' => now(),
            ]);

            $message->getHeaders()->addTextHeader(self::HEADER, (string) $id);
            self::prune();
        }, null, false);
    }

    public static function sent(MessageSent $event): void
    {
        rescue(function () use ($event) {
            $id = self::idOf($event->sent->getOriginalMessage());

            if ($id) {
                DB::table('email_logs')->where('id', $id)->update(['status' => 'sent', 'error' => null, 'sent_at' => now(),
                    'message_id' => mb_substr((string) ($event->sent->getMessageId() ?: ''), 0, 191) ?: null]);
            }
        }, null, false);
    }

    /** The mail server refused it (fired by the Microsoft 365 transport). */
    public static function failed($message, string $error): void
    {
        rescue(function () use ($message, $error) {
            if ($id = self::idOf($message)) {
                DB::table('email_logs')->where('id', $id)->where('status', '!=', 'sent')->update(['status' => 'failed', 'error' => mb_substr($error, 0, 500)]);
            }
        }, null, false);
    }

    /** An alert sent from the Send panel (bell + app): one line per person, channel "alert". */
    public static function alert($person, string $title, string $text): void
    {
        rescue(fn () => DB::table('email_logs')->insert([
            'company_id' => self::company(),
            'user_id' => auth()->check() ? (int) auth()->id() : null,
            'manual' => true,
            'channel' => 'alert',
            'type' => 'PortalAlert',
            'to_emails' => trim($person->name . ($person->email ? ' <' . $person->email . '>' : '')),
            'subject' => mb_substr($title, 0, 255),
            'body' => '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.6;padding:16px">' . nl2br(e($text)) . '</div>',
            'status' => 'sent',
            'mailer' => 'alert',
            'created_at' => now(),
            'sent_at' => now(),
        ]), null, false);
    }

    public static function settings(int $companyId): object
    {
        $row = DB::table('email_log_settings')->where('company_id', $companyId)->first();

        return (object) ['keep_days' => (int) ($row->keep_days ?? 90) ?: 90];
    }

    /** Old lines go once a day, after the company's "keep days". */
    public static function prune(): void
    {
        if (!Cache::add('email-log-pruned-' . now()->toDateString(), 1, now()->addDay())) {
            return;
        }

        foreach (DB::table('email_logs')->whereNotNull('company_id')->distinct()->pluck('company_id') as $companyId) {
            $before = now()->subDays(self::settings((int) $companyId)->keep_days);

            do {
                $gone = DB::table('email_logs')->where('company_id', $companyId)->where('created_at', '<', $before)->limit(2000)->delete();
            } while ($gone === 2000);
        }

        DB::table('email_logs')->whereNull('company_id')->where('created_at', '<', now()->subDays(90))->limit(2000)->delete();
    }

    /** Long tokens in links (signed links, hashes) are masked, so the log cannot be used to open them. */
    public static function mask(string $html): string
    {
        $html = preg_replace('/([?&](?:signature|token|code|key|hash)=)[^&"\'\s<>]+/i', '$1•••', $html);

        // a path part that looks like a token: long, letters mixed with digits (page names like /employee-shift-schedules stay)
        return preg_replace_callback('#(https?://[^\s"\'<>]+)#i', fn ($m) => preg_replace_callback('#/([A-Za-z0-9_\-]{20,})(?=[/?\#]|$)#',
            fn ($p) => preg_match('/\d/', $p[1]) && preg_match('/[A-Za-z]/', $p[1]) ? '/•••' : $p[0], $m[1]), $html);
    }

    private static function body(Email $message): ?string
    {
        $html = (string) ($message->getHtmlBody() ?? '');

        if ($html === '') {
            $text = (string) ($message->getTextBody() ?? '');
            $html = $text === '' ? '' : '<pre style="white-space:pre-wrap;font-family:inherit">' . e($text) . '</pre>';
        }

        if ($html === '') {
            return null;
        }

        $html = self::mask($html);

        return strlen($html) > self::MAX_BODY ? mb_strcut($html, 0, self::MAX_BODY) . '<p>…</p>' : $html;
    }

    private static function attachments(Email $message): ?string
    {
        $files = [];

        foreach ($message->getAttachments() as $part) {
            if ($part instanceof DataPart && $part->getDisposition() !== 'inline') {
                $files[] = ['name' => mb_substr((string) ($part->getFilename() ?: 'attachment'), 0, 150), 'size' => strlen((string) $part->getBody())];
            }
        }

        return $files ? json_encode($files, JSON_UNESCAPED_UNICODE) : null;
    }

    private static function addresses(array $list): string
    {
        return implode(', ', array_map(fn ($a) => $a->getAddress(), $list));
    }

    private static function idOf($message): ?int
    {
        if ($message instanceof Email && ($h = $message->getHeaders()->get(self::HEADER))) {
            return (int) $h->getBodyAsString() ?: null;
        }

        return null;
    }

    private static function company(): ?int
    {
        $id = rescue(fn () => company()?->id, null, false);

        if ($id) {
            return (int) $id;
        }

        $first = (int) DB::table('companies')->value('id');

        return $first ?: null;
    }
}
