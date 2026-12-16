<?php

namespace AppModules\RecruitPlus\Services;

use App\Services\Recruit\CandidateIntake;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Reads one Microsoft 365 mailbox through Microsoft Graph. Microsoft 365 takes no passwords for reading mail, so the
 * portal signs in as an app the company's admin registered (tenant ID, client ID, client secret; permission Mail.Read).
 * Reading only looks (GET): nothing is marked read, moved or deleted. send() emails from the mailbox (permission
 * Mail.Send; the form links). Errors come in plain words and never hold the secret.
 */
class GraphMailbox
{
    private const LOGIN = 'https://login.microsoftonline.com/';

    private const GRAPH = 'https://graph.microsoft.com/v1.0/';

    private const PAGE = 50;

    private ?string $token = null;

    public function __construct(private string $tenant, private string $client, private string $secret, private string $mailbox)
    {
    }

    /** The folder by name or path ("INBOX", "Applications", "Inbox/Applications"). @return array{id: string, name: string}|null */
    public function folder(?string $path): ?array
    {
        $parts = array_values(array_filter(array_map('trim', explode('/', (string) $path)), fn ($p) => $p !== ''));

        if (!$parts || strcasecmp($parts[0], 'inbox') === 0) {
            array_shift($parts);
            $inbox = $this->get($this->box('mailFolders/inbox'), ['$select' => 'id,displayName']);
            $folder = ['id' => $inbox['id'], 'name' => $inbox['displayName'] ?? 'Inbox'];
        } elseif (strcasecmp($parts[0], 'sent items') === 0) {
            array_shift($parts);   // called differently in other languages
            $sent = $this->get($this->box('mailFolders/sentitems'), ['$select' => 'id,displayName']);
            $folder = ['id' => $sent['id'], 'name' => $sent['displayName'] ?? 'Sent Items'];
        } else {
            $name = array_shift($parts);
            // Beside the inbox, or inside it (where people usually make their folders)
            $folder = $this->child('mailFolders', $name) ?? $this->child('mailFolders/inbox/childFolders', $name);
        }

        while ($folder && $parts) {
            $folder = $this->child('mailFolders/' . rawurlencode($folder['id']) . '/childFolders', array_shift($parts));
        }

        return $folder;
    }

    public function count(string $folderId, \DateTimeInterface $since): int
    {
        $page = $this->get($this->box('mailFolders/' . rawurlencode($folderId) . '/messages'),
            ['$filter' => $this->since($since), '$count' => 'true', '$top' => 1, '$select' => 'id']);

        return (int) ($page['@odata.count'] ?? count($page['value'] ?? []));
    }

    /**
     * The emails since then, oldest first, page by page as they are asked for; text and files come with read().
     *
     * @return \Generator<array{id: string, external_id: string, from_email: string, from_name: string, to: string[], subject: string, received_at: Carbon}>
     */
    public function messages(string $folderId, \DateTimeInterface $since): \Generator
    {
        $url = $this->box('mailFolders/' . rawurlencode($folderId) . '/messages');
        $query = ['$filter' => $this->since($since), '$orderby' => 'receivedDateTime asc', '$top' => self::PAGE,
            '$select' => 'id,internetMessageId,subject,from,toRecipients,ccRecipients,receivedDateTime'];

        while ($url) {
            $page = $this->get($url, $query);

            foreach ($page['value'] ?? [] as $m) {
                yield [
                    'id' => $m['id'],
                    'external_id' => mb_substr(trim((string) ($m['internetMessageId'] ?? ''), " <>\t\n") ?: 'graph-' . sha1($m['id']), 0, 191),
                    'from_email' => strtolower(trim((string) ($m['from']['emailAddress']['address'] ?? ''))),
                    'from_name' => trim((string) ($m['from']['emailAddress']['name'] ?? '')),
                    'to' => array_map(fn ($r) => strtolower(trim((string) ($r['emailAddress']['address'] ?? ''))), array_merge($m['toRecipients'] ?? [], $m['ccRecipients'] ?? [])),
                    'subject' => trim((string) ($m['subject'] ?? '')),
                    'received_at' => Carbon::parse($m['receivedDateTime'] ?? 'now')->setTimezone(config('app.timezone')),
                ];
            }

            // The next page's address has the whole query in it; the token goes to Microsoft only
            $url = $page['@odata.nextLink'] ?? null;

            if ($url && !str_starts_with($url, self::GRAPH)) {
                throw new \RuntimeException('Microsoft 365 answered with an error (next page).');
            }

            $query = [];
        }
    }

    /** The text and the files of one email; null when it is gone (moved or deleted meanwhile). @return array{body: string, attachments: array}|null */
    public function read(string $id, bool $withFiles = true): ?array
    {
        $at = $this->box('messages/' . rawurlencode($id));
        $message = $this->get($at, ['$select' => 'body'], true);

        if ($message === null) {
            return null;
        }

        $files = [];

        foreach ($withFiles ? $this->get($at . '/attachments', ['$select' => 'id,name,size,isInline'])['value'] ?? [] : [] as $file) {
            $name = (string) ($file['name'] ?? '') ?: 'attachment';
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $size = (int) ($file['size'] ?? 0);

            if (!empty($file['isInline']) && !in_array($ext, CandidateIntake::RESUME_EXTENSIONS, true)) {
                continue;   // signature logos
            }

            // Only what can be kept is downloaded (Microsoft's size includes a little more than the file itself)
            $take = in_array($ext, CandidateIntake::FILE_EXTENSIONS, true) && $size <= CandidateIntake::MAX_FILE_BYTES + 65536
                && str_contains((string) ($file['@odata.type'] ?? 'fileAttachment'), 'fileAttachment');
            $files[] = ['name' => $name, 'size' => $size,
                'content' => $take ? $this->call($at . '/attachments/' . rawurlencode($file['id']) . '/$value')->body() : ''];
        }

        return ['body' => $this->text((string) ($message['body']['content'] ?? ''), (string) ($message['body']['contentType'] ?? 'text')), 'attachments' => $files];
    }

    /**
     * Sends one email from this mailbox; it stays in its Sent Items, and answers come to it.
     *
     * @param array<int, array{id: string, name: string, type: string, content: string}> $inside pictures shown in the text (cid:id)
     */
    public function send(string $to, ?string $name, string $subject, string $html, array $inside = []): void
    {
        $token = $this->token ??= $this->signIn();
        $body = ['message' => ['subject' => $subject, 'body' => ['contentType' => 'HTML', 'content' => $html],
            'toRecipients' => [['emailAddress' => array_filter(['address' => $to, 'name' => $name])]]], 'saveToSentItems' => true];

        foreach ($inside as $picture) {
            $body['message']['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $picture['name'], 'contentType' => $picture['type'],
                'contentBytes' => base64_encode($picture['content']), 'contentId' => $picture['id'], 'isInline' => true];
        }

        for ($try = 1; ; $try++) {
            try {
                $response = Http::withToken($token)->connectTimeout(15)->timeout(30)->post($this->box('sendMail'), $body);
            } catch (ConnectionException) {
                // It may have gone out all the same: never sent twice on its own
                throw new \RuntimeException('Microsoft 365 did not answer. Check the Sent Items of the mailbox before sending again.');
            }

            if ($try < 3 && $response->status() === 429) {
                sleep(min(10, max(1, (int) $response->header('Retry-After'))));
                continue;
            }

            if ($response->successful()) {
                return;
            }

            throw new \RuntimeException($response->status() === 403
                ? 'Microsoft 365 does not allow the portal to send from this mailbox. Ask the admin to allow Mail.Send for it; a new permission can take up to 2 hours to work.'
                : $this->graphError($response));
        }
    }

    private function text(string $body, string $type): string
    {
        if (strcasecmp($type, 'html') === 0) {
            $body = (string) preg_replace('/<(style|script)\b.*?<\/\1>/is', '', $body);
            $body = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/div|\/tr)[^>]*>/i', "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // Microsoft writes an address link as a@b.com<mailto:a@b.com>
        $body = (string) preg_replace('/([^\s<>]+@[^\s<>]+)<mailto:[^>]*>/i', '$1', $body);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $body)));
    }

    private function child(string $path, string $name): ?array
    {
        $found = $this->get($this->box($path), ['$filter' => "displayName eq '" . str_replace("'", "''", $name) . "'", '$select' => 'id,displayName'])['value'][0] ?? null;

        return $found ? ['id' => $found['id'], 'name' => $found['displayName'] ?? $name] : null;
    }

    private function box(string $path): string
    {
        return self::GRAPH . 'users/' . rawurlencode($this->mailbox) . '/' . $path;
    }

    private function since(\DateTimeInterface $since): string
    {
        return 'receivedDateTime ge ' . Carbon::instance($since)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function get(string $url, array $query = [], bool $mayBeGone = false): ?array
    {
        $response = $this->call($url, $query, $mayBeGone);

        return $response->status() === 404 ? null : (array) $response->json();
    }

    private function call(string $url, array $query = [], bool $mayBeGone = false): Response
    {
        $token = $this->token ??= $this->signIn();

        for ($try = 1; ; $try++) {
            try {
                $response = Http::withToken($token)->withHeaders(['Prefer' => 'outlook.body-content-type="text"'])
                    ->connectTimeout(15)->timeout(60)->get($url, $query ?: null);
            } catch (ConnectionException) {
                throw new \RuntimeException('Microsoft 365 could not be reached. Try again in a few minutes.');
            }

            // Busy: wait as long as Microsoft asks, briefly; otherwise the next run goes on from the same place
            if ($try < 3 && in_array($response->status(), [429, 503, 504], true)) {
                sleep(min(10, max(1, (int) $response->header('Retry-After'))));
                continue;
            }

            if ($response->successful() || ($mayBeGone && $response->status() === 404)) {
                return $response;
            }

            throw new \RuntimeException($this->graphError($response));
        }
    }

    private function signIn(): string
    {
        try {
            $response = Http::asForm()->connectTimeout(15)->timeout(30)->post(self::LOGIN . rawurlencode($this->tenant) . '/oauth2/v2.0/token', [
                'grant_type' => 'client_credentials', 'client_id' => $this->client, 'client_secret' => $this->secret,
                'scope' => 'https://graph.microsoft.com/.default',
            ]);
        } catch (ConnectionException) {
            throw new \RuntimeException('Microsoft 365 could not be reached. Try again in a few minutes.');
        }

        if ($response->successful() && $response->json('access_token')) {
            return (string) $response->json('access_token');
        }

        preg_match('/AADSTS(\d+)/', (string) $response->json('error_description'), $m);

        throw new \RuntimeException(match ($m[1] ?? '') {
            '7000222' => 'The client secret has expired. Make a new one in Microsoft Entra and enter it here.',
            '7000215' => 'Microsoft did not accept the client secret. Copy the secret\'s Value, not its Secret ID.',
            '700016' => 'Microsoft does not know this client ID in your company. Check the client ID and the tenant ID.',
            '90002', '900023' => 'Microsoft does not know this tenant ID.',
            default => 'Microsoft 365 refused the sign-in (code ' . ($m[1] ?? $response->status()) . ').',
        });
    }

    private function graphError(Response $response): string
    {
        return match (true) {
            $response->status() === 403 => 'Microsoft 365 does not allow the portal to read this mailbox. Ask the admin to allow Mail.Read for it; a new permission can take up to 2 hours to work.',
            $response->status() === 404 => 'Microsoft 365 has no mailbox with this address.',
            $response->status() === 401 => 'Microsoft 365 refused the access. Check the app in Microsoft Entra.',
            in_array($response->status(), [429, 503, 504], true) => 'Microsoft 365 is busy. The next run tries again.',
            default => 'Microsoft 365 answered with an error (' . ((string) $response->json('error.code') ?: $response->status()) . ').',
        };
    }
}
