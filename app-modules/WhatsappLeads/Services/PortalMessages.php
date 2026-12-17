<?php

namespace AppModules\WhatsappLeads\Services;

use App\Models\JobOffer;
use App\Services\Recruit\OfferReply;
use App\Services\Recruit\Pipeline;
use AppModules\Crm\Services\ContactMatch;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Finance\Services\Receivables;
use AppModules\RecruitPlus\Models\FormLink;
use AppModules\RecruitPlus\Services\FormLinks;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The portal's own news on WhatsApp, each message with its own switch (all off at first):
 *   meetings    minutes before a CRM meeting; scheduled / changed / cancelled. The client can answer 1, 2 or 3 (meetingReply)
 *   employees   payslip ready, leave decided, attendance correction decided, new task
 *   candidates  form link, interview scheduled / changed / cancelled, offer
 *   clients     invoice, payment reminder, payment received
 *
 * The tables are only read, on a schedule (whatsapp:portal-messages), so nothing in HR, Recruitment or Finance knows
 * about it. Only news from after the switch went on and not older than three days; each once (whatsapp_chats.auto_key,
 * "p:..."). In own words while the 24 hours after the person's last message run, else with the chosen approved template;
 * with neither, it waits and is counted on the settings panel. Never a salary. Added 2026-12-16.
 */
class PortalMessages
{
    /** group => kind => label */
    public const GROUPS = [
        'Meetings' => ['meetsoon' => 'Before the meeting', 'meetset' => 'Meeting scheduled, changed or cancelled'],
        'Employees' => ['payslip' => 'Payslip ready', 'leave' => 'Leave approved or rejected', 'correction' => 'Attendance correction decided', 'task' => 'New task'],
        'Candidates' => ['formlink' => 'Form link', 'interview' => 'Interview scheduled, changed or cancelled', 'offer' => 'Offer to accept or decline'],
        'Clients' => ['invoice' => 'New invoice', 'reminder' => 'Payment reminder', 'payment' => 'Payment received'],
    ];

    /** The main switch of each type at first: staff news costs money per message, and candidates get theirs by email. */
    private const GROUP_ON = ['Meetings' => '1', 'Employees' => '0', 'Candidates' => '0', 'Clients' => '1'];

    /** The messages themselves stay English, as all mail to clients and candidates does. */
    public const TEXTS = [
        'meetsoon' => 'Hello {first_name}, your meeting with {my_company} starts at {meeting_time}. {meeting_place} {reply_help}',
        'meetset' => 'Hello {first_name}, your meeting with {my_company} is {meeting_status}: {meeting_date}, {meeting_time}. {meeting_place} {reply_help}',
        'payslip' => 'Hi {first_name}, your payslip for {month} is ready. You can see it in the portal: {link}',
        'leave' => 'Hi {first_name}, your leave for {leave_dates} is {decision}. Details: {link}',
        'correction' => 'Hi {first_name}, your attendance correction for {correction_date} is {decision}. Details: {link}',
        'task' => 'Hi {first_name}, you have a new task: {task}. Due date: {task_due}. Open: {link}',
        'formlink' => 'Hello {first_name}, please fill in your details and attach your resume for {position} at {my_company}: {link} (works until {last_date}).',
        'interview' => 'Hello {first_name}, your interview for {position} at {my_company} is {interview_status}: {interview_time}. {interview_place}',
        'offer' => 'Hello {first_name}, your offer for {position} at {my_company} is ready. Please read it and answer here: {link} (works until {last_date}).',
        'invoice' => 'Hello {first_name}, invoice {invoice_number} for {amount} from {my_company} has been issued. Due date: {invoice_due}.',
        'reminder' => 'Hello {first_name}, {amount} is still open on invoice {invoice_number} from {my_company}, due on {invoice_due}. If you have already paid, please ignore this message.',
        'payment' => 'Hello {first_name}, we have received {amount} for invoice {invoice_number}. Thank you. {my_company}',
    ];

    /** What the messages can fill besides first_name, name and my_company. */
    public const FIELDS = ['meeting_place' => 'Meeting place or link', 'meeting_status' => 'Scheduled, changed or cancelled', 'organiser' => 'Organiser', 'reply_help' => 'How to answer (1, 2, 3)', 'month' => 'Payslip month', 'leave_dates' => 'Leave dates', 'decision' => 'Approved or rejected', 'correction_date' => 'Attendance date', 'task' => 'Task',
        'task_due' => 'Task due date', 'position' => 'Position', 'interview_status' => 'Scheduled, changed or cancelled', 'interview_time' => 'Interview time',
        'interview_place' => 'Interview place or link', 'last_date' => 'Last date', 'invoice_number' => 'Invoice number', 'invoice_due' => 'Invoice due date', 'amount' => 'Amount', 'link' => 'Link'];

    /** Fields a message can have though its first text does not use them. */
    private const MORE_FIELDS = ['meetsoon' => ['meeting_title', 'meeting_date', 'organiser'], 'meetset' => ['meeting_title', 'organiser']];

    public const REPLY_HELP = 'Please answer 1 if you are coming, 2 for another time, 3 if we should call you.';

    /** Why a message cannot go now. */
    public const REASONS = ['number' => 'No mobile number', 'stopped' => 'Answered STOP', 'window' => 'Not written to us in the last 24 hours, and no approved template chosen'];

    /** Subjects of whatsapp_chats rows that are not the sales team's to read. */
    public const PRIVATE = ['employee', 'candidate', 'formlink'];

    private const CATCH_UP_DAYS = 3;

    // ------------------------------------------------------------------ settings

    /** @return string[] */
    public static function kinds(): array
    {
        return array_keys(self::TEXTS);
    }

    public static function groupOf(string $kind): string
    {
        foreach (self::GROUPS as $group => $kinds) {
            if (isset($kinds[$kind])) {
                return $group;
            }
        }

        return '';
    }

    /** Messages sent this month, by type: what they cost is counted by Meta or Twilio per message. @return array<string, int> */
    public static function sentThisMonth(int $cid): array
    {
        $count = array_fill_keys(array_keys(self::GROUPS), 0);
        $keys = DB::table('whatsapp_chats')->where('company_id', $cid)->where('auto_key', 'like', 'p:%')->where('status', '!=', 'failed')
            ->where('created_at', '>=', now(company()->timezone ?: config('app.timezone'))->startOfMonth()->utc())
            ->selectRaw("SUBSTRING_INDEX(SUBSTRING_INDEX(auto_key, ':', 2), ':', -1) as kind, COUNT(*) as n")->groupBy('kind')->pluck('n', 'kind');

        foreach ($keys as $kind => $n) {
            if ($group = self::groupOf($kind)) {
                $count[$group] += (int) $n;
            }
        }

        return $count;
    }

    /** The fields one kind of message can fill. @return string[] */
    public static function fieldsOf(string $kind): array
    {
        return array_values(array_unique(array_merge(['first_name', 'name', 'my_company'], Chat::fields(self::TEXTS[$kind]), self::MORE_FIELDS[$kind] ?? [])));
    }

    public static function settings(?int $cid = null): array
    {
        $g = fn ($k, $d = '') => CrmSettings::get('wa.p.' . $k, $d, $cid);
        $s = ['daily_max' => (int) $g('daily_max', 300), 'reminder_days' => (int) $g('reminder.days', 3), 'meet_minutes' => (int) $g('meetsoon.minutes', 30), 'meet_thanks' => (string) $g('meet.thanks', '1') === '1', 'last_error' => (string) $g('last_error')];

        foreach (self::GROUP_ON as $group => $first) {
            $s['groups'][$group] = (string) $g('group.' . strtolower($group), $first) === '1';
        }

        foreach (self::kinds() as $k) {
            $on = (string) $g($k . '.on', '0') === '1';
            // ticked = its own switch; on = that and the main switch of its type
            $s[$k] = ['ticked' => $on, 'on' => $on && $s['groups'][self::groupOf($k)], 'text' => (string) $g($k . '.text', self::TEXTS[$k]),
                'template' => (int) $g($k . '.template', 0), 'since' => (string) $g($k . '.since')];
        }

        return $s;
    }

    // ------------------------------------------------------------------ the run

    /** One company's messages that are due now. Needs the company in the session. @return array{sent: int, failed: int} */
    public static function run(int $cid): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        $s = self::settings($cid);
        $hours = AutoMessages::settings($cid);
        $tz = company()->timezone ?: config('app.timezone');
        $hour = now($tz)->hour;

        $open_hours = $hour >= $hours['from'] && $hour < $hours['to'];

        if (!Chat::ready($cid)) {
            return $out;
        }

        $config = WaConfig::forCompany($cid);
        $left = $s['daily_max'] - DB::table('whatsapp_chats')->where('company_id', $cid)->where('auto_key', 'like', 'p:%')
            ->where('created_at', '>=', now($tz)->startOfDay()->utc())->count();
        $error = '';

        try {
            foreach (self::kinds() as $kind) {
                // a meeting before the hours is reminded of all the same
                if (!$s[$kind]['on'] || (!$open_hours && $kind !== 'meetsoon')) {
                    continue;
                }

                $template = self::template($cid, $s[$kind]['template'], $config);

                foreach (self::due($kind, $cid, $s, $tz) as $m) {
                    if ($left <= 0) {
                        break 2;
                    }

                    if (self::blocked($cid, $m, $template)) {
                        continue;
                    }

                    $open = Chat::windowOpen($cid, $m->number);

                    try {
                        $out['sent'] += Chat::send($config, $m->who, $m->number, $m->name, $open ? self::fill($s[$kind]['text'], $m->context) : null,
                            $open ? null : $template, $m->context, null, $m->key) ? 1 : 0;
                    } catch (WaRefused $e) {
                        throw $e;
                    } catch (Throwable $e) {
                        $out['failed']++;   // kept on the message, shown on the settings panel
                    }

                    $left--;
                }
            }
        } catch (WaRefused $e) {   // the same would happen to every message: stop, the next run tries again
            $error = $e->getMessage();
            $out['failed']++;
        }

        if ($error !== $s['last_error']) {
            CrmSettings::put(['wa.p.last_error' => $error], $cid);
        }

        return $out;
    }

    /** What cannot go now: kind => reason => names, for the settings panel. */
    public static function waiting(int $cid): array
    {
        $s = self::settings($cid);
        $config = WaConfig::forCompany($cid);
        $tz = company()->timezone ?: config('app.timezone');
        $waiting = [];

        foreach (self::kinds() as $kind) {
            if (!$s[$kind]['on']) {
                continue;
            }

            $template = self::template($cid, $s[$kind]['template'], $config);

            foreach (self::due($kind, $cid, $s, $tz) as $m) {
                if ($why = self::blocked($cid, $m, $template)) {
                    $waiting[$kind][$why][] = $m->name;
                }
            }
        }

        return $waiting;
    }

    private static function blocked(int $cid, object $m, ?object $template): ?string
    {
        return match (true) {
            !$m->number => 'number',
            Chat::optedOut($cid, $m->number) => 'stopped',
            !$template && !Chat::windowOpen($cid, $m->number) => 'window',
            default => null,
        };
    }

    private static function template(int $cid, int $id, WaConfig $config): ?object
    {
        $t = $id ? DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->find($id) : null;

        return $t && Chat::approved($t, $config) ? $t : null;
    }

    private static function fill(string $text, array $context): string
    {
        return trim(preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => (string) ($context[$m[1]] ?? ''), $text));
    }

    // ------------------------------------------------------------------ what is due

    /** @return Collection of messages not sent yet: who, number, name, context, key */
    private static function due(string $kind, int $cid, array $s, string $tz): Collection
    {
        if (!$s[$kind]['since']) {
            return collect();
        }

        $from = max($s[$kind]['since'], now()->subDays(self::CATCH_UP_DAYS)->toDateTimeString());
        $list = collect(self::{$kind}($cid, $from, $tz, $s))->filter();
        $sent = [];

        foreach ($list->pluck('key')->chunk(500) as $keys) {
            $sent += DB::table('whatsapp_chats')->where('company_id', $cid)->whereIn('auto_key', $keys)->pluck('id', 'auto_key')->all();
        }

        return $list->reject(fn ($m) => isset($sent[$m->key]))->values();
    }

    /** @param ?string $secret a personal link: sent, but not kept in the message list */
    private static function message(string $type, int $id, ?string $number, ?string $name, array $context, string $key, ?int $clientId = null, ?string $secret = null): object
    {
        $name = trim((string) $name);

        return (object) ['who' => (object) ['type' => $type, 'id' => $id, 'client_id' => $clientId, 'secret' => $secret], 'number' => ContactMatch::digits($number),
            'name' => $name !== '' ? $name : '-', 'key' => 'p:' . $key,
            'context' => $context + ['name' => $name, 'first_name' => explode(' ', $name)[0] ?: 'there', 'my_company' => (string) company()->company_name]];
    }

    private static function day(?string $date): string
    {
        return $date ? Carbon::parse($date)->format('d M Y') : 'not set';
    }

    // -- meetings with a lead or client (not a tender's pre-bid meeting)

    private static function meetings(int $cid)
    {
        return DB::table('crm_meetings as m')->leftJoin('users as o', 'o.id', '=', 'm.organiser_id')->where('m.company_id', $cid)->whereIn('m.subject_type', ['lead', 'opportunity', 'account'])
            // placed by the CRM itself and not looked at yet: its time is not agreed
            ->where(fn ($q) => $q->whereNotNull('m.created_by')->orWhereColumn('m.updated_at', '>', 'm.created_at'))->orderBy('m.starts_at')->select('m.*', 'o.name as organiser');
    }

    private static function meetsoon(int $cid, string $from, string $tz, array $s): iterable
    {
        return self::meetings($cid)->where('m.status', 'planned')->where('m.starts_at', '>', now()->addMinutes(2))->where('m.starts_at', '<=', now()->addMinutes($s['meet_minutes']))->get()
            ->map(fn ($m) => self::meeting($cid, $m, $tz, 'scheduled', 'meetsoon:' . $m->id . ':' . Carbon::parse($m->starts_at)->format('YmdHi')));
    }

    private static function meetset(int $cid, string $from, string $tz, array $s): iterable
    {
        return self::meetings($cid)->whereIn('m.status', ['planned', 'cancelled'])->where('m.updated_at', '>=', $from)->where('m.starts_at', '>', now())->get()->map(function ($m) use ($cid, $tz, $s) {
            $told = DB::table('whatsapp_chats')->where('company_id', $cid)->where('status', '!=', 'failed')
                ->where(fn ($q) => $q->where('auto_key', 'like', 'p:meetset:' . $m->id . ':%')->orWhere('auto_key', 'like', 'p:meetsoon:' . $m->id . ':%'))->exists();

            if ($m->status === 'cancelled') {
                return $told ? self::meeting($cid, $m, $tz, 'cancelled', 'meetset:' . $m->id . ':cancelled') : null;   // never told of it here
            }

            // so near that the reminder goes now: one message, not two
            if ($s['meetsoon']['on'] && Carbon::parse($m->starts_at, 'UTC')->lte(now()->addMinutes($s['meet_minutes']))) {
                return null;
            }

            return self::meeting($cid, $m, $tz, $told ? 'changed' : 'scheduled', 'meetset:' . $m->id . ':' . Carbon::parse($m->starts_at)->format('YmdHi'));
        });
    }

    private static function meeting(int $cid, object $m, string $tz, string $status, string $key): ?object
    {
        $to = (new AutoMessages)->person($cid, $m->subject_type, (int) $m->subject_id)
            // a won deal: its contact is the account
            ?? ($m->subject_type === 'opportunity' && $m->client_id ? (new AutoMessages)->person($cid, 'account', (int) $m->client_id) : null);

        if (!$to) {
            return null;
        }

        [$who, $number, $name, $context] = $to;
        $at = Carbon::parse($m->starts_at, 'UTC')->setTimezone($tz);
        $place = $status === 'cancelled' ? 'We will contact you about a new time.' : ($m->mode === 'online' ? ($m->meeting_link ? 'Join here: ' . $m->meeting_link : 'It is online; we will send the link.')
            : ($m->location ? 'Place: ' . $m->location . '.' : ''));

        return self::message($who->type, $who->id, $number, $name, ['meeting_title' => $m->title, 'meeting_date' => $at->format('D, d M Y'), 'meeting_time' => $at->format('h:i A'), 'meeting_place' => $place,
            'meeting_status' => $status, 'organiser' => $m->organiser ?: (string) company()->company_name, 'reply_help' => $status === 'cancelled' ? '' : self::REPLY_HELP] + $context, $key, $who->client_id);
    }

    /** Payslips the employee can see in My Payslips. */
    private static function payslip(int $cid, string $from): iterable
    {
        return DB::table('payslips as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.company_id', $cid)->where('u.status', 'active')->where('p.status', 'active')
            ->whereIn('p.approval_status', ['approved', 'paid'])->whereNull('p.deleted_at')->where('p.approved_at', '>=', $from)->orderBy('p.id')
            ->get(['p.id', 'p.period', 'u.id as uid', 'u.name', 'u.mobile'])
            ->map(fn ($p) => self::message('employee', $p->uid, $p->mobile, $p->name, ['month' => (string) $p->period, 'link' => route('my-payslips.show', $p->id)], 'payslip:' . $p->id));
    }

    private static function leave(int $cid, string $from): iterable
    {
        return DB::table('leaves as l')->join('users as u', 'u.id', '=', 'l.user_id')->where('l.company_id', $cid)->where('u.status', 'active')->whereIn('l.status', ['approved', 'rejected'])
            ->where('l.approved_at', '>=', $from)->where('l.leave_date', '>=', now()->subDays(7)->toDateString())->orderBy('l.leave_date')
            ->get(['l.id', 'l.unique_id', 'l.status', 'l.leave_date', 'u.id as uid', 'u.name', 'u.mobile'])
            ->groupBy(fn ($l) => ($l->unique_id ?: 'id' . $l->id) . ':' . $l->status)
            ->map(function ($days, $key) {
                $l = $days->first();
                [$a, $b] = [self::day($l->leave_date), self::day($days->last()->leave_date)];

                return self::message('employee', $l->uid, $l->mobile, $l->name, ['leave_dates' => $a === $b ? $a : $a . ' to ' . $b, 'decision' => $l->status,
                    'link' => route('leaves.index')], 'leave:' . $key);
            });
    }

    private static function correction(int $cid, string $from): iterable
    {
        return DB::table('attendance_regularisations as r')->join('users as u', 'u.id', '=', 'r.user_id')->where('r.company_id', $cid)->where('u.status', 'active')
            ->whereIn('r.status', ['accept', 'reject'])->where('r.approval_step', 'done')->where('r.approval_step_at', '>=', $from)->orderBy('r.id')
            ->get(['r.id', 'r.date', 'r.status', 'u.id as uid', 'u.name', 'u.mobile'])
            ->map(fn ($r) => self::message('employee', $r->uid, $r->mobile, $r->name, ['correction_date' => self::day($r->date), 'decision' => $r->status === 'accept' ? 'approved' : 'rejected',
                'link' => route('attendances.index')], 'correction:' . $r->id . ':' . $r->status));
    }

    /** Several new tasks for one person go as one message. Not the tasks people give themselves. */
    private static function task(int $cid, string $from): iterable
    {
        $rows = DB::table('task_users as tu')->join('tasks as t', 't.id', '=', 'tu.task_id')->join('users as u', 'u.id', '=', 'tu.user_id')->where('t.company_id', $cid)->where('u.status', 'active')
            ->whereNull('t.deleted_at')->whereNull('t.completed_on')->where('tu.created_at', '>=', $from)->whereRaw('COALESCE(t.created_by, t.added_by, 0) <> tu.user_id')
            ->orderBy('tu.id')->get(['tu.id as tuid', 't.id', 't.heading', 't.due_date', 'u.id as uid', 'u.name', 'u.mobile']);

        if ($rows->isEmpty()) {
            return [];
        }

        $told = [];   // person => the last assignment they were told about

        foreach (DB::table('whatsapp_chats')->where('company_id', $cid)->where('subject_type', 'employee')->whereIn('subject_id', $rows->pluck('uid')->unique())
            ->where('auto_key', 'like', 'p:task:%')->pluck('auto_key') as $key) {
            [, , $uid, $last] = explode(':', $key);
            $told[$uid] = max($told[$uid] ?? 0, (int) $last);
        }

        return $rows->reject(fn ($t) => $t->tuid <= ($told[$t->uid] ?? 0))->groupBy('uid')->map(function ($tasks) {
            $t = $tasks->first();
            $more = $tasks->count() - 1;

            return self::message('employee', $t->uid, $t->mobile, $t->name, ['task' => mb_substr((string) $t->heading, 0, 150) . ($more ? ' (and ' . $more . ' more)' : ''),
                'task_due' => self::day($t->due_date), 'link' => $more ? route('tasks.index') : route('tasks.show', $t->id)], 'task:' . $t->uid . ':' . $tasks->max('tuid'));
        });
    }

    private static function formlink(int $cid, string $from, string $tz): iterable
    {
        return FormLink::withoutGlobalScopes()->with(['position' => fn ($q) => $q->withoutGlobalScopes()])->where('company_id', $cid)->whereNull('submitted_at')->whereNull('cancelled_at')
            ->where('expires_at', '>', now())->orderBy('id')->get()
            ->filter(fn ($l) => $l->expires_at->copy()->subDays((int) $l->valid_days)->toDateTimeString() >= $from)   // when this link was made
            ->map(function ($l) use ($cid, $tz) {
                $known = DB::table('candidates')->where('company_id', $cid)->where('email', $l->email)->orderByDesc('id')->first(['id', 'name', 'mobile']);
                $url = app(FormLinks::class)->url($l);

                return self::message($known ? 'candidate' : 'formlink', (int) ($known->id ?? $l->id), $l->mobile ?: ($known->mobile ?? null), $l->name ?: ($known->name ?? ''),
                    ['position' => $l->position->title ?? 'a position', 'link' => $url, 'last_date' => $l->expires_at->copy()->tz($tz)->format('d M Y')],
                    'formlink:' . $l->id . ':' . substr((string) $l->token_hash, 0, 8), null, $url);
            });
    }

    /** When HR told the candidate by email too (or there is no email); again when the time or place changes. */
    private static function interview(int $cid, string $from, string $tz): iterable
    {
        return DB::table('recruit_interviews as i')->join('job_applications as a', 'a.id', '=', 'i.job_application_id')->join('candidates as c', 'c.id', '=', 'a.candidate_id')
            ->leftJoin('job_positions as p', 'p.id', '=', 'a.job_position_id')->where('i.company_id', $cid)->whereIn('i.status', ['scheduled', 'cancelled'])
            ->where('i.starts_at', '>', now())->where('i.updated_at', '>=', $from)->where(fn ($q) => $q->where('i.candidate_notified', 1)->orWhereNull('c.email')->orWhere('c.email', ''))
            ->orderBy('i.starts_at')->get(['i.id', 'i.status', 'i.mode', 'i.starts_at', 'i.location', 'i.meeting_link', 'c.id as cid', 'c.name', 'c.mobile', 'p.title'])
            ->map(function ($i) use ($cid, $tz) {
                $told = (string) DB::table('whatsapp_chats')->where('company_id', $cid)->where('auto_key', 'like', 'p:interview:' . $i->id . ':%')->where('status', '!=', 'failed')
                    ->orderByDesc('id')->value('auto_key');
                $cancelled = $i->status === 'cancelled';

                if ($cancelled && $told === '') {
                    return null;   // never told of it here
                }

                $place = match (true) {
                    $cancelled => 'There is no need to attend.',
                    !in_array($i->mode, ['in_person', 'phone'], true) && $i->meeting_link => 'Join here: ' . $i->meeting_link,
                    $i->mode === 'phone' => 'We will call you on the phone.',
                    (bool) $i->location => 'Place: ' . $i->location,
                    default => '',
                };
                $at = Carbon::parse($i->starts_at, 'UTC');

                return self::message('candidate', $i->cid, $i->mobile, $i->name, ['position' => $i->title ?: 'the position',
                    'interview_status' => $cancelled ? 'cancelled' : ($told !== '' && !str_ends_with($told, ':cancelled') ? 'changed' : 'scheduled'),
                    'interview_time' => $at->copy()->setTimezone($tz)->format('D, d M Y, h:i A'), 'interview_place' => $place],
                    'interview:' . $i->id . ':' . ($cancelled ? 'cancelled' : $at->format('YmdHi') . ':' . substr(sha1($place), 0, 8)));
            });
    }

    /** Offers emailed with the link to answer online. */
    private static function offer(int $cid, string $from, string $tz): iterable
    {
        return JobOffer::withoutGlobalScopes()->where('company_id', $cid)->where('status', 'sent')->where('emailed_at', '>=', $from)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', now($tz)->toDateString()))->orderBy('id')->get()
            ->map(function ($o) use ($tz) {
                $c = DB::table('job_applications as a')->join('candidates as c', 'c.id', '=', 'a.candidate_id')->leftJoin('job_positions as p', 'p.id', '=', 'a.job_position_id')
                    ->where('a.id', $o->job_application_id)->first(['c.id', 'c.name', 'c.mobile', 'p.title']);

                if (!$c) {
                    return null;
                }

                $url = OfferReply::link($o);

                return self::message('candidate', $c->id, $c->mobile, $c->name, ['position' => $c->title ?: 'the position', 'link' => $url,
                    'last_date' => OfferReply::expires($o)->copy()->tz($tz)->format('d M Y')], 'offer:' . $o->id, null, $url);
            });
    }

    private static function invoice(int $cid, string $from): iterable
    {
        return self::invoices($cid)->where('issued_at', '>=', $from)->get()
            ->map(fn ($i) => self::client($cid, (int) $i->client_id, ['invoice_number' => (string) $i->invoice_number, 'amount' => Receivables::money($i->total, $i),
                'invoice_due' => self::day($i->due_date)], 'invoice:' . $i->id));
    }

    /** Once per invoice and due date, the chosen number of days after it. */
    private static function reminder(int $cid, string $from, string $tz, array $s): iterable
    {
        $day = now($tz)->startOfDay()->subDays($s['reminder_days']);

        return self::invoices($cid)->whereDate('due_date', '<=', $day->toDateString())->whereDate('due_date', '>=', $day->copy()->subDays(self::CATCH_UP_DAYS)->toDateString())->get()
            ->map(fn ($i) => self::client($cid, (int) $i->client_id, ['invoice_number' => (string) $i->invoice_number, 'amount' => Receivables::money($i->due_amount, $i),
                'invoice_due' => self::day($i->due_date)], 'reminder:' . $i->id . ':' . substr((string) $i->due_date, 0, 10)));
    }

    private static function payment(int $cid, string $from): iterable
    {
        return DB::table('payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')->where('p.company_id', $cid)->where('p.status', 'complete')->whereNull('p.canceled_at')
            ->where('p.amount', '>', 0)->where('p.created_at', '>=', $from)->orderBy('p.id')->get(['p.id', 'p.amount', 'i.invoice_number', 'i.client_id', 'i.currency_code'])
            ->map(fn ($p) => self::client($cid, (int) $p->client_id, ['invoice_number' => (string) $p->invoice_number, 'amount' => Receivables::money($p->amount, $p)], 'payment:' . $p->id));
    }

    private static function invoices(int $cid)
    {
        return DB::table('invoices')->where('company_id', $cid)->whereIn('status', ['unpaid', 'partial'])->where('due_amount', '>', 0)->whereNotNull('client_id')->orderBy('id');
    }

    /** To the account's own mobile number, else its first contact with one. */
    private static function client(int $cid, int $id, array $context, string $key): ?object
    {
        $a = DB::table('client_details as d')->join('users as u', 'u.id', '=', 'd.user_id')->where('d.company_id', $cid)->where('d.user_id', $id)
            ->first(['d.user_id', 'd.company_name', 'u.name', 'u.mobile']);

        if (!$a) {
            return null;
        }

        $people = Chat::people('account', $a);
        $number = array_key_first($people);

        return self::message('account', $id, $number === null ? null : (string) $number, $number === null ? ($a->name ?: $a->company_name) : $people[$number], $context, $key, $id);
    }

    // ------------------------------------------------------------------ what comes back

    /**
     * The client's answer to the last meeting message: 1 / yes, 2 / change, 3 / call. Kept on the meeting, the organiser
     * gets a bell notice. @return ?string the thanks to send back ('' = none); null when it is no such answer
     */
    public static function meetingReply(int $cid, object $who, string $number, string $name, string $word): ?string
    {
        $reply = match (true) {
            in_array($word, ['1', 'YES', 'Y', 'OK', 'OKAY', 'CONFIRM', 'CONFIRMED', 'COMING'], true) => 'confirmed',
            in_array($word, ['2', 'NO', 'CHANGE', 'CHANGE TIME', 'ANOTHER TIME', 'RESCHEDULE'], true) => 'change',
            in_array($word, ['3', 'CALL', 'CALL ME'], true) => 'call',
            default => null,
        };

        if (!$reply) {
            return null;
        }

        // only when the meeting was the last thing we wrote about: else "1" or "yes" answers something else
        $key = (string) DB::table('whatsapp_chats')->where('company_id', $cid)->where('number', $number)->where('direction', 'out')->where('status', '!=', 'failed')
            ->where(fn ($q) => $q->whereNull('auto_key')->orWhere('auto_key', 'not like', 'answer:%'))->orderByDesc('id')->value('auto_key');

        if (!preg_match('/^p:meet(?:soon|set):(\d+):(\d+)$/', $key, $x)) {
            return null;
        }

        $m = DB::table('crm_meetings as m')->leftJoin('users as o', 'o.id', '=', 'm.organiser_id')->where('m.company_id', $cid)->where('m.id', (int) $x[1])->where('m.status', 'planned')
            ->where('m.ends_at', '>', now())->first(['m.*', 'o.name as organiser']);

        if (!$m || Carbon::parse($m->starts_at)->format('YmdHi') !== $x[2]) {   // moved meanwhile: the answer is about the old time
            return null;
        }

        DB::table('crm_meetings')->where('id', $m->id)->update(['client_reply' => $reply, 'client_replied_at' => now()]);
        $company = DB::table('companies')->where('id', $cid)->first(['company_name', 'timezone']);
        $at = Carbon::parse($m->starts_at, 'UTC')->setTimezone($company->timezone ?: config('app.timezone'));
        $said = ['confirmed' => 'is coming', 'change' => 'asks for another time', 'call' => 'asks for a call'][$reply];
        DB::table('crm_audits')->insert(['company_id' => $cid, 'subject_type' => $m->subject_type, 'subject_id' => $m->subject_id, 'field' => 'meeting_reply',
            'note' => mb_substr($name . ' ' . $said . ': ' . $m->title . ' (' . $at->format('d-m-Y H:i') . ')', 0, 250), 'user_id' => null, 'created_at' => now()]);
        \AppModules\Crm\Services\Notices::send([$m->organiser_id, $who->owner_id ?? null], 'meeting_reply', $name . ' ' . $said, $m->title . ' · ' . $at->format('d M, H:i'), self::url($who->type, (int) $who->id));

        if ((string) CrmSettings::get('wa.p.meet.thanks', '1', $cid) !== '1') {
            return '';
        }

        $by = $m->organiser ?: $company->company_name;

        return ['confirmed' => 'Thank you. See you on ' . $at->format('D, d M') . ' at ' . $at->format('h:i A') . '.', 'change' => 'Thank you. ' . $by . ' will contact you to agree on another time.',
            'call' => 'Thank you. ' . $by . ' will call you.'][$reply];
    }

    /** Whom an earlier message went to, in the shape of ContactMatch::record(); owner = who in HR made that interview, offer or link. */
    public static function person(object $last, int $cid): ?object
    {
        $id = (int) $last->subject_id;
        $candidate = $last->subject_type === 'candidate' ? DB::table('candidates')->where('company_id', $cid)->where('id', $id)->first(['name', 'created_by']) : null;

        if (!$candidate && $last->subject_type !== 'formlink') {
            return null;
        }

        [, $kind, $ref] = array_pad(explode(':', (string) $last->auto_key), 3, '');
        $table = ['interview' => 'recruit_interviews', 'offer' => 'job_offers', 'formlink' => 'recruit_form_links'][$kind] ?? null;
        $owner = ($table ? DB::table($table)->where('company_id', $cid)->where('id', (int) $ref)->value('created_by') : null) ?? $candidate?->created_by;

        return (object) ['type' => $last->subject_type, 'id' => $id, 'client_id' => null, 'name' => $candidate->name ?? $last->name, 'owner_id' => $owner ? (int) $owner : null];
    }

    /** A candidate's timeline has the message too. */
    public static function timeline(int $cid, object $who, string $text): void
    {
        if ($who->type === 'candidate') {
            app(Pipeline::class)->log((int) $who->id, null, 'whatsapp', $text, null, null, $cid);
        }
    }

    public static function url(string $type, int $id): string
    {
        return match ($type) {
            'candidate' => route('candidates.show', $id),
            'formlink' => route('recruitment.form-links'),
            'employee' => route('employees.show', $id),
            default => Chat::url($type, $id),
        };
    }
}
