<?php

namespace AppModules\Crm\Services;

use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Calendar sync with Microsoft 365 (2026-12-17; SRS 4.5 "calendar sync should log meetings automatically").
 * Out (cal.push): each planned CRM meeting is put on the Outlook calendar of its organiser and of the staff invited, moved when
 *   it moves and removed when it is cancelled. No attendees are added on the Outlook side, so clients get no invitation.
 * In (cal.pull): Outlook meetings of the sales staff that ended in the last day, with someone from a client or a lead in them,
 *   are logged as a meeting activity on that account or lead (once).
 * Microsoft 365: the app of CRM Settings -> AI helpers (it also needs the Calendars.ReadWrite application permission).
 * Google Workspace (cal.provider = google, added 2026-12-17): a service account key with domain-wide delegation for the
 *   scope https://www.googleapis.com/auth/calendar; it acts as each person (their e-mail) on their primary calendar.
 */
class CalendarSync
{
    private ?string $token = null;

    /** @var array<string, string> Google: a token per person */
    private array $gTokens = [];

    private string $provider;

    public function __construct(private int $companyId)
    {
        $this->provider = CrmSettings::get('cal.provider', 'microsoft', $companyId) === 'google' ? 'google' : 'microsoft';
    }

    public static function on(int $companyId, string $what): bool
    {
        if (CrmSettings::get('cal.' . $what, '0', $companyId) !== '1') {
            return false;
        }
        if (CrmSettings::get('cal.provider', 'microsoft', $companyId) === 'google') {
            return (string) CrmSettings::get('cal.google_key', '', $companyId) !== '';
        }

        return (string) CrmSettings::get('ai.mail.ms_tenant', '', $companyId) !== ''
            && (string) CrmSettings::get('ai.mail.ms_client', '', $companyId) !== '' && (string) CrmSettings::get('ai.mail.ms_secret', '', $companyId) !== '';
    }

    /** Read one person's calendar of the last day; nothing is written. Returns how many events. */
    public function check(string $email): int
    {
        return count($this->events($email));
    }

    /** @return array{pushed: int, removed: int, logged: int, errors: string[]} */
    public function run(): array
    {
        $n = ['pushed' => 0, 'removed' => 0, 'logged' => 0, 'errors' => []];
        if (self::on($this->companyId, 'push')) {
            $this->push($n);
        }
        if (self::on($this->companyId, 'pull')) {
            $this->pull($n);
        }

        return $n;
    }

    private function push(array &$n): void
    {
        $tz = DB::table('companies')->where('id', $this->companyId)->value('timezone') ?: config('app.timezone');
        $rows = DB::table('crm_meetings')->where('company_id', $this->companyId)->where('starts_at', '>=', now()->subDay())
            ->where(fn ($q) => $q->whereNull('cal_synced_at')->orWhereColumn('updated_at', '>', 'cal_synced_at'))
            ->where(fn ($q) => $q->where('status', 'planned')->orWhereNotNull('cal_events'))->orderBy('id')->limit(100)->get();
        foreach ($rows as $m) {
            try {
                $events = json_decode((string) $m->cal_events, true) ?: [];
                $people = $m->status === 'planned' ? Meetings::people($m) : [];
                $emails = DB::table('users')->whereIn('id', array_merge($people, array_keys($events)))->where('status', 'active')->pluck('email', 'id');
                foreach ($events as $uid => $eventId) {   // no longer on it, or the meeting is off
                    if (!in_array((int) $uid, $people, true) && isset($emails[$uid])) {
                        $this->remove($emails[$uid], $eventId);
                        unset($events[$uid]);
                        $n['removed']++;
                    }
                }
                $when = [Carbon::parse($m->starts_at)->timezone($tz), Carbon::parse($m->ends_at ?: Carbon::parse($m->starts_at)->addHour())->timezone($tz)];
                $body = ['subject' => $m->title, 'body' => ['contentType' => 'text', 'content' => trim(($m->purpose ? $m->purpose . "\n\n" : '') . 'From the CRM (meeting #' . $m->id . ').')],
                    'start' => ['dateTime' => Carbon::parse($m->starts_at)->timezone($tz)->format('Y-m-d\TH:i:s'), 'timeZone' => self::windowsZone($tz)],
                    'end' => ['dateTime' => Carbon::parse($m->ends_at ?: Carbon::parse($m->starts_at)->addHour())->timezone($tz)->format('Y-m-d\TH:i:s'), 'timeZone' => self::windowsZone($tz)],
                    'location' => ['displayName' => (string) ($m->location ?: $m->meeting_link ?: '')], 'reminderMinutesBeforeStart' => 30, 'isReminderOn' => true];
                foreach ($people as $uid) {
                    if (!isset($emails[$uid])) {
                        continue;
                    }
                    $events[$uid] = $this->save($emails[$uid], $events[$uid] ?? null, $body, $when, $tz);
                    $n['pushed']++;
                }
                DB::table('crm_meetings')->where('id', $m->id)->update(['cal_events' => $events ? json_encode($events) : null, 'cal_synced_at' => now(), 'updated_at' => DB::raw('updated_at')]);
            } catch (RuntimeException $e) {
                $n['errors'][] = 'Meeting ' . $m->id . ': ' . $e->getMessage();
            }
        }
    }

    private function pull(array &$n): void
    {
        $people = DB::table('users as u')->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('u.company_id', $this->companyId)->where('u.status', 'active')->whereIn('r.name', ['bd_sales', 'bd_sdr', 'bd_master', 'admin'])
            ->distinct()->pluck('u.email', 'u.id');
        $ours = collect(DB::table('crm_meetings')->where('company_id', $this->companyId)->whereNotNull('cal_events')->pluck('cal_events'))
            ->flatMap(fn ($j) => array_values(json_decode((string) $j, true) ?: []))->flip();
        $domain = strtolower((string) substr(strrchr((string) DB::table('companies')->where('id', $this->companyId)->value('company_email'), '@') ?: '@', 1));
        foreach ($people as $uid => $email) {
            if (!$email) {
                continue;
            }
            try {
                $list = $this->events($email);
            } catch (RuntimeException $e) {
                $n['errors'][] = $email . ': ' . $e->getMessage();
                continue;
            }
            foreach ($list as $ev) {
                if (!empty($ev['isCancelled']) || isset($ours[$ev['id'] ?? '']) || DB::table('crm_calendar_seen')->where('user_id', $uid)->where('event_id', $ev['id'])->exists()) {
                    continue;
                }
                $guests = collect($ev['attendees'] ?? [])->map(fn ($a) => strtolower((string) $a))->filter(fn ($a) => $a !== '' && !str_ends_with($a, '@' . $domain))->values()->all();
                [$type, $subjectId, $clientId, $contactId] = $this->match($guests);
                if (!$type) {
                    continue;
                }
                $start = $ev['start'];
                $activity = DB::table('crm_activities')->insertGetId(['company_id' => $this->companyId, 'subject_type' => $type, 'subject_id' => $subjectId, 'client_id' => $clientId,
                    'type' => 'meeting', 'happened_at' => $start, 'summary' => mb_substr('Calendar: ' . ($ev['subject'] ?? 'Meeting') . ' (' . implode(', ', $guests) . ')', 0, 2000),
                    'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()] + ($contactId && \Illuminate\Support\Facades\Schema::hasColumn('crm_activities', 'contact_id') ? ['contact_id' => $contactId] : []));
                DB::table('crm_calendar_seen')->insertOrIgnore(['company_id' => $this->companyId, 'user_id' => $uid, 'event_id' => $ev['id'], 'activity_id' => $activity, 'created_at' => now()]);
                $n['logged']++;
            }
        }
    }

    /** [subject type, id, client, contact] of the first guest the CRM knows. */
    private function match(array $guests): array
    {
        foreach ($guests as $g) {
            $c = DB::table('client_contacts as cc')->join('client_details as cd', 'cd.user_id', '=', 'cc.user_id')->where('cd.company_id', $this->companyId)
                ->whereRaw('LOWER(cc.email) = ?', [$g])->first(['cc.id', 'cc.user_id']);
            if ($c) {
                return ['account', (int) $c->user_id, (int) $c->user_id, (int) $c->id];
            }
            $l = DB::table('crm_leads')->where('company_id', $this->companyId)->whereNull('deleted_at')->whereNotIn('status', ['converted'])->whereRaw('LOWER(email) = ?', [$g])->first(['id', 'client_id']);
            if ($l) {
                return ['lead', (int) $l->id, $l->client_id ? (int) $l->client_id : null, null];
            }
        }

        return [null, null, null, null];
    }

    // ------------------------------------------------------------------ the two providers

    /** Create or change one person's event; returns its id. */
    private function save(string $email, ?string $id, array $body, array $when, string $tz): string
    {
        if ($this->provider === 'google') {
            $g = ['summary' => $body['subject'], 'description' => $body['body']['content'], 'location' => $body['location']['displayName'],
                'start' => ['dateTime' => $when[0]->format('Y-m-d\TH:i:s'), 'timeZone' => $tz], 'end' => ['dateTime' => $when[1]->format('Y-m-d\TH:i:s'), 'timeZone' => $tz],
                'reminders' => ['useDefault' => false, 'overrides' => [['method' => 'popup', 'minutes' => 30]]]];
            $path = 'calendars/primary/events' . ($id ? '/' . rawurlencode($id) : '');

            return (string) ($this->google($email, $id ? 'patch' : 'post', $path, $g, ['sendUpdates' => 'none'])['id'] ?? $id);
        }
        $box = 'users/' . rawurlencode($email) . '/events';

        return $id ? ($this->graph('patch', $box . '/' . rawurlencode($id), $body) ? $id : $id) : (string) ($this->graph('post', $box, $body)['id'] ?? '');
    }

    private function remove(string $email, string $id): void
    {
        $this->provider === 'google' ? $this->google($email, 'delete', 'calendars/primary/events/' . rawurlencode($id), null, ['sendUpdates' => 'none'])
            : $this->graph('delete', 'users/' . rawurlencode($email) . '/events/' . rawurlencode($id));
    }

    /** The person's events of the last day: [id, subject, start (UTC), attendees (e-mails), cancelled]. */
    private function events(string $email): array
    {
        if ($this->provider === 'google') {
            $items = $this->google($email, 'get', 'calendars/primary/events', null, ['timeMin' => now()->subDay()->toIso8601String(), 'timeMax' => now()->toIso8601String(),
                'singleEvents' => 'true', 'maxResults' => 100])['items'] ?? [];

            return array_map(fn ($e) => ['id' => (string) ($e['id'] ?? ''), 'subject' => $e['summary'] ?? 'Meeting', 'isCancelled' => ($e['status'] ?? '') === 'cancelled',
                'start' => Carbon::parse($e['start']['dateTime'] ?? ($e['start']['date'] ?? 'now'))->utc(),
                'attendees' => array_map(fn ($a) => (string) ($a['email'] ?? ''), $e['attendees'] ?? [])], $items);
        }
        $items = $this->graph('get', 'users/' . rawurlencode($email) . '/calendarView', null, ['startDateTime' => now()->subDay()->toIso8601String(),
            'endDateTime' => now()->toIso8601String(), '$select' => 'id,subject,start,end,attendees,isCancelled', '$top' => 50])['value'] ?? [];

        return array_map(fn ($e) => ['id' => (string) ($e['id'] ?? ''), 'subject' => $e['subject'] ?? 'Meeting', 'isCancelled' => !empty($e['isCancelled']),
            'start' => Carbon::parse($e['start']['dateTime'] ?? 'now', $e['start']['timeZone'] ?? 'UTC')->utc(),
            'attendees' => array_map(fn ($a) => (string) ($a['emailAddress']['address'] ?? ''), $e['attendees'] ?? [])], $items);
    }

    private function google(string $email, string $method, string $path, ?array $body = null, array $query = []): array
    {
        $token = $this->gTokens[$email] ??= $this->googleToken($email);
        $url = 'https://www.googleapis.com/calendar/v3/' . $path . ($query && $method !== 'get' ? '?' . http_build_query($query) : '');
        $req = Http::withToken($token)->connectTimeout(15)->timeout(40);
        $res = match ($method) { 'get' => $req->get($url, $query), 'post' => $req->post($url, $body), 'patch' => $req->patch($url, $body), 'delete' => $req->delete($url) };
        if ($method === 'delete' && in_array($res->status(), [404, 410], true)) {
            return [];
        }
        if (!$res->successful()) {
            throw new RuntimeException($res->status() === 403 ? 'Google does not allow the service account to use this calendar (domain-wide delegation, calendar scope).' : 'Google answered ' . $res->status() . '.');
        }

        return (array) $res->json();
    }

    /** A token acting as this person: a JWT signed with the service account's key (RS256). */
    private function googleToken(string $email): string
    {
        $key = json_decode(Crypt::decryptString((string) CrmSettings::get('cal.google_key', '', $this->companyId)), true) ?: [];
        if (empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('The Google service account key is not complete (client_email, private_key).');
        }
        $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64(json_encode(['iss' => $key['client_email'], 'sub' => $email, 'scope' => 'https://www.googleapis.com/auth/calendar',
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => time(), 'exp' => time() + 3600]));
        if (!openssl_sign($head . '.' . $claims, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Google service account key could not sign.');
        }
        $res = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $head . '.' . $claims . '.' . $b64($sig)]);
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RuntimeException('Google refused the sign-in for ' . $email . ($res->json('error') ? ' (' . $res->json('error') . ')' : '') . '.');
        }

        return (string) $res->json('access_token');
    }

    private function graph(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $this->token ??= $this->signIn();
        $req = Http::withToken($this->token)->connectTimeout(15)->timeout(40);
        $url = 'https://graph.microsoft.com/v1.0/' . $path;
        $res = match ($method) {
            'get' => $req->get($url, $query),
            'post' => $req->post($url, $body),
            'patch' => $req->patch($url, $body),
            'delete' => $req->delete($url),
        };
        if ($method === 'delete' && $res->status() === 404) {
            return [];
        }
        if (!$res->successful()) {
            $code = (string) $res->json('error.code');
            throw new RuntimeException($code === 'ErrorAccessDenied' || $res->status() === 403 ? 'Microsoft 365 does not allow the app to use this calendar (Calendars.ReadWrite).' : 'Microsoft 365 answered ' . $res->status() . ($code ? ' (' . $code . ')' : '') . '.');
        }

        return (array) $res->json();
    }

    private function signIn(): string
    {
        $cid = $this->companyId;
        $res = Http::asForm()->connectTimeout(15)->timeout(30)->post('https://login.microsoftonline.com/' . rawurlencode((string) CrmSettings::get('ai.mail.ms_tenant', '', $cid)) . '/oauth2/v2.0/token', [
            'grant_type' => 'client_credentials', 'client_id' => (string) CrmSettings::get('ai.mail.ms_client', '', $cid),
            'client_secret' => Crypt::decryptString((string) CrmSettings::get('ai.mail.ms_secret', '', $cid)), 'scope' => 'https://graph.microsoft.com/.default']);
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RuntimeException('Microsoft 365 refused the sign-in (' . $res->status() . ').');
        }

        return (string) $res->json('access_token');
    }

    private static function windowsZone(string $tz): string
    {
        return ['Asia/Kolkata' => 'India Standard Time', 'Asia/Calcutta' => 'India Standard Time', 'UTC' => 'UTC'][$tz] ?? 'UTC';
    }
}
