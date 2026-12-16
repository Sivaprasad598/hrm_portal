<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\RecruitPlus\Services\GraphMailbox;
use Illuminate\Support\Facades\Crypt;

/**
 * The enquiry mailbox on Microsoft 365, which takes no passwords: read through the app the company's admin registered
 * (GraphMailbox, as the careers mailbox). Its details are CRM settings, the secret encrypted.
 */
class InboxMicrosoft
{
    public static function on(?int $cid = null): bool
    {
        return CrmSettings::get('ai.mail.provider', 'imap', $cid) === 'microsoft';
    }

    /** @return array{tenant: string, client: string, has_secret: bool} */
    public static function settings(?int $cid = null): array
    {
        return ['tenant' => (string) CrmSettings::get('ai.mail.ms_tenant', '', $cid), 'client' => (string) CrmSettings::get('ai.mail.ms_client', '', $cid),
            'has_secret' => (string) CrmSettings::get('ai.mail.ms_secret', '', $cid) !== ''];
    }

    public static function ready(?int $cid = null): bool
    {
        $s = self::settings($cid);

        return $s['tenant'] !== '' && $s['client'] !== '' && $s['has_secret'];
    }

    /** What was entered, checked: the values to save, or the errors by field. @return array{0: array, 1: array} */
    public static function input(\Illuminate\Http\Request $request, bool $needed): array
    {
        $old = self::settings();
        $tenant = trim((string) $request->mail_ms_tenant);
        $client = trim((string) $request->mail_ms_client);
        $secret = trim((string) $request->mail_ms_secret);
        $errors = [];

        if ($tenant !== '' && !preg_match('/^[A-Za-z0-9.-]{1,100}$/', $tenant)) {
            $errors['mail_ms_tenant'] = __('Check the tenant ID: copy it as Microsoft shows it.');
        }
        if ($client !== '' && !\Illuminate\Support\Str::isUuid($client)) {
            $errors['mail_ms_client'] = __('Check the client ID: copy it as Microsoft shows it.');
        }
        if ($secret !== '' && \Illuminate\Support\Str::isUuid($secret)) {
            $errors['mail_ms_secret'] = __('That is the Secret ID. Copy the secret\'s Value instead.');
        }

        // A saved secret belongs to the app it was made for
        $same = strcasecmp($tenant, $old['tenant']) === 0 && strcasecmp($client, $old['client']) === 0;
        $hasSecret = $secret !== '' || ($same && $old['has_secret']);

        if (!$errors && $needed && ($tenant === '' || $client === '' || !$hasSecret)) {
            $errors['mail_ms_secret'] = __('Enter the tenant ID, the client ID and the client secret before switching the mailbox on.');
        }

        $values = ['ai.mail.ms_tenant' => $tenant, 'ai.mail.ms_client' => $client];
        if ($secret !== '') {
            $values['ai.mail.ms_secret'] = Crypt::encryptString($secret);
        } elseif (!$same) {
            $values['ai.mail.ms_secret'] = '';
        }

        return [$values, $errors];
    }

    /** @return array{0: GraphMailbox, 1: array{id: string, name: string}} */
    private static function open(array $mail): array
    {
        $s = self::settings();
        try {
            $secret = Crypt::decryptString((string) CrmSettings::get('ai.mail.ms_secret', ''));
        } catch (\Throwable) {
            throw new \RuntimeException(__('Save the client secret again.'));
        }
        try {
            $box = new GraphMailbox($s['tenant'], $s['client'], $secret, $mail['username']);
            $folder = $box->folder($mail['folder']);
        } catch (\RuntimeException $e) {
            throw new \RuntimeException(__($e->getMessage()));
        }
        if (!$folder) {
            throw new \RuntimeException(__('Connected, but that folder was not found.'));
        }

        return [$box, $folder];
    }

    public static function count(array $mail, \DateTimeInterface $since): int
    {
        [$box, $folder] = self::open($mail);

        return $box->count($folder['id'], $since);
    }

    /** The emails since then that $known does not know, oldest first, as Inbox::take() wants them. */
    public static function mails(array $mail, \DateTimeInterface $since, callable $known): \Generator
    {
        [$box, $folder] = self::open($mail);

        foreach ($box->messages($folder['id'], $since) as $m) {
            if ($known($m['external_id'])) {
                continue;
            }
            $text = $box->read($m['id'], false);
            if ($text !== null) {
                yield ['message_id' => $m['external_id'], 'from_email' => $m['from_email'], 'from_name' => $m['from_name'] ?: null,
                    'subject' => $m['subject'], 'body' => $text['body'], 'received_at' => $m['received_at']];
            }
        }
    }
}
