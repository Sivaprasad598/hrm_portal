<?php

namespace AppModules\EmailLog\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Sheet;
use AppModules\EmailLog\Notifications\ComposedEmail;
use AppModules\EmailLog\Notifications\PortalAlert;
use App\Models\User;
use AppModules\EmailLog\Services\EmailLogger;
use AppModules\Shifts\Http\Controllers\ShiftsBaseController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Admin -> Email Log: every email the portal sent (to, subject, type, who caused it, time, Sent / Failed / Blocked),
 * one email's details and text in a side panel, "Send email" (people, divisions, other addresses; one email each, so
 * nobody sees the others) and how long lines are kept. Super Admin, Admin and HR.
 */
class EmailLogController extends ShiftsBaseController
{
    public const ROLES = ['admin', 'manager_admin', 'hr'];

    public const STATUSES = ['sent' => ['Sent', '#039855'], 'failed' => ['Failed', '#d92d20'], 'blocked' => ['Blocked', '#dc6803']];

    private const MAX_RECIPIENTS = 200;

    private const FILE_TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'zip'];

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Email Log';

        $this->middleware(function ($request, $next) {
            abort_403(!self::allowed((int) user()->id));

            return $next($request);
        });
    }

    public static function allowed(int $userId): bool
    {
        return DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $userId)->whereIn('roles.name', self::ROLES)->exists();
    }

    public function index(Request $request)
    {
        $tz = company()->timezone ?: 'Asia/Kolkata';
        $from = $this->day($request->from);
        $to = $this->day($request->to);

        if ($from && $to && $to < $from) {
            [$from, $to] = [$to, $from];
        }

        $this->from = $from;
        $this->to = $to;
        $this->status = array_key_exists((string) $request->status, self::STATUSES) ? $request->status : null;
        $this->kind = in_array($request->kind, ['manual', 'auto'], true) ? $request->kind : null;
        $this->channel = in_array($request->channel, ['email', 'alert'], true) ? $request->channel : null;
        $this->types = DB::table('email_logs')->where('company_id', company()->id)->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');
        $this->type = $this->types->contains($request->type) ? $request->type : null;
        $this->settings = EmailLogger::settings((int) company()->id);
        $this->metrics = $this->metrics($tz);

        $search = trim((string) $request->search);
        $rows = DB::table('email_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.company_id', company()->id)
            ->when($from, fn ($q) => $q->where('l.created_at', '>=', Carbon::parse($from, $tz)->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('l.created_at', '<=', Carbon::parse($to, $tz)->endOfDay()->utc()))
            ->when($this->status, fn ($q, $v) => $q->where('l.status', $v))
            ->when($this->kind, fn ($q, $v) => $q->where('l.manual', $v === 'manual'))
            ->when($this->channel, fn ($q, $v) => $q->where('l.channel', $v))
            ->when($this->type, fn ($q, $v) => $q->where('l.type', $v))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('l.to_emails', 'like', '%' . $search . '%')->orWhere('l.subject', 'like', '%' . $search . '%')
                ->orWhere('u.name', 'like', '%' . $search . '%')))
            ->orderByDesc('l.created_at')->orderByDesc('l.id')
            ->select('l.id', 'l.created_at', 'l.to_emails', 'l.cc_emails', 'l.subject', 'l.type', 'l.manual', 'l.channel', 'l.status', 'l.error', 'l.attachments', 'u.name as by_name');

        if (Sheet::asked($request)) {
            return Sheet::download('email-log', ['Date', 'Time', 'To', 'Subject', 'Type', 'Sent by', 'Status', 'Reason'],
                $rows->limit(50000)->get()->map(function ($r) use ($tz) {
                    $at = Carbon::parse($r->created_at, 'UTC')->timezone($tz);

                    return [$at->format('Y-m-d'), $at->format('h:i A'), $r->to_emails, $r->subject, self::typeLabel($r->type, (bool) $r->manual, $r->channel),
                        $r->by_name ?: 'System', self::STATUSES[$r->status][0] ?? $r->status, $r->status === 'sent' ? '' : (string) $r->error];
                })->all(), $request->format);
        }

        $this->rows = $rows->paginate($this->perPage())->withQueryString();
        $this->filtering = $request->anyFilled(['from', 'to', 'status', 'kind', 'channel', 'type', 'search']);

        return view('emaillog::index', $this->data);
    }

    public function show(int $id)
    {
        $this->email = DB::table('email_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.company_id', company()->id)->where('l.id', $id)->select('l.*', 'u.name as by_name')->first();
        abort_if(!$this->email, 404);

        return $this->panel('emaillog::show', 'Email');
    }

    /** "Send email / alert": opened from the page, or from Employees / Clients with the ticked ones (?people=1,2 / ?clients=3,4). */
    public function compose(Request $request)
    {
        $this->people = $this->employees()->orderBy('u.name')->get(['u.id', 'u.name', 'u.email', 'ed.employee_id as code']);
        $this->clients = $this->clientUsers()->orderBy('u.name')->get(['u.id', 'u.name', 'u.email', 'cd.company_name']);
        $teams = DB::table('teams')->where('company_id', company()->id)->orderBy('team_name')->get(['id', 'team_name', 'parent_id']);
        // divisions, each followed by its sub divisions (any depth); depth drives the indent
        $ids = $teams->pluck('id')->all();
        $list = collect();
        $walk = function ($parent, int $depth) use (&$walk, $teams, $list) {
            foreach ($teams->filter(fn ($t) => $t->parent_id == $parent) as $t) {
                if ($list->contains('id', $t->id) || $depth > 10) { continue; }
                $list->push((object) ['id' => $t->id, 'name' => $t->team_name, 'depth' => $depth]);
                $walk($t->id, $depth + 1);
            }
        };
        foreach ($teams->filter(fn ($t) => !$t->parent_id || !in_array($t->parent_id, $ids)) as $top) {
            $list->push((object) ['id' => $top->id, 'name' => $top->team_name, 'depth' => 0]);
            $walk($top->id, 1);
        }
        $this->divisions = $list;
        $this->picked = array_values(array_intersect($this->ids($request->people), $this->people->pluck('id')->all()));
        $this->pickedClients = array_values(array_intersect($this->ids($request->clients), $this->clients->pluck('id')->all()));
        $this->channel = in_array($request->channel, ['email', 'alert', 'both'], true) ? $request->channel : 'email';
        $this->sendingOn = (bool) config('mail.sending_enabled');

        return $this->panel('emaillog::compose', 'Send email / alert');
    }

    public function send(Request $request)
    {
        $request->validate([
            'channel' => ['nullable', 'in:email,alert,both'],
            'people' => ['nullable', 'array'], 'people.*' => ['integer'],
            'clients' => ['nullable', 'array'], 'clients.*' => ['integer'],
            'divisions' => ['nullable', 'array'], 'divisions.*' => ['integer'],
            'emails' => ['nullable', 'string', 'max:10000'],
            'subject' => ['required', 'string', 'max:191'],
            'message' => ['required', 'string', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:' . implode(',', self::FILE_TYPES)],
        ], [], ['subject' => __('Subject'), 'message' => __('Message'), 'attachments' => __('Attachments'), 'attachments.*' => __('Attachment')]);

        $how = $request->channel ?: 'email';
        $wantEmail = $how !== 'alert';
        $wantAlert = $how !== 'email';

        if ($wantEmail && !config('mail.sending_enabled')) {
            return Reply::error(__('Email sending is switched off on this server (MAIL_SENDING_ENABLED). Nothing was sent.'));
        }

        try {
            [$users, $typed] = $this->recipients($request, $wantAlert);
        } catch (RuntimeException $e) {
            return Reply::error($e->getMessage());
        }

        $files = [];
        $total = 0;

        foreach ($wantEmail ? (array) $request->file('attachments') : [] as $file) {
            $total += $file->getSize();
            $files[] = ['path' => $file->getRealPath(), 'name' => Str::limit($file->getClientOriginalName(), 150, '')];
        }

        if ($total > 20 * 1024 * 1024) {
            return Reply::error(__('The files together are over 20 MB. Send fewer or smaller files.'));
        }

        @set_time_limit(0);
        $me = user();
        $done = [];

        if ($wantEmail) {
            // address => name: the people with an email, then the typed addresses
            $to = [];

            foreach ($users as $u) {
                if (filter_var(trim((string) $u->email), FILTER_VALIDATE_EMAIL)) {
                    $to[strtolower(trim($u->email))] = $u->name;
                }
            }

            foreach ($typed as $address) {
                $to[$address] ??= null;
            }

            [$sent, $failed] = [0, 0];

            foreach ($to as $email => $name) {
                try {
                    Notification::route('mail', $name ? [$email => $name] : $email)
                        ->notifyNow(new ComposedEmail($request->subject, $request->message, $name, $me->email, $me->name, $files));
                    $sent++;
                } catch (\Throwable $e) {
                    $failed++;
                }
            }

            $noEmail = $users->count() - $users->filter(fn ($u) => filter_var(trim((string) $u->email), FILTER_VALIDATE_EMAIL))->count();
            $done[] = $failed
                ? __('Email sent to :v1 of :v2. :v3 failed: open their lines in the Email Log for the reason.', ['v1' => $sent, 'v2' => count($to), 'v3' => $failed])
                : __('Email sent to :v1.', ['v1' => $sent === 1 && count($to) === 1 ? array_key_first($to) : __(':v1 people', ['v1' => $sent])]);

            if ($noEmail && !$wantAlert) {
                $done[] = __(':v1 picked have no email address.', ['v1' => $noEmail]);
            }
        }

        if ($wantAlert) {
            $alert = new PortalAlert($request->subject, $request->message, (int) $me->id, (string) $me->name);

            foreach (User::withoutGlobalScopes()->whereIn('id', $users->pluck('id'))->get() as $person) {
                $person->notifyNow($alert);
                EmailLogger::alert($person, $request->subject, $request->message);
            }

            $done[] = __('Alert sent to :v1.', ['v1' => $users->count() === 1 ? $users->first()->name : __(':v1 people', ['v1' => $users->count()])]);
        }

        return Reply::success(implode(' ', $done));
    }

    public function settings()
    {
        $this->settings = EmailLogger::settings((int) company()->id);

        return $this->panel('emaillog::settings', 'Email log settings');
    }

    public function saveSettings(Request $request)
    {
        $days = (int) $request->keep_days;

        return $this->attempt(function () use ($days) {
            if ($days < 7 || $days > 1095) {
                throw new RuntimeException('Keep the emails for 7 to 1095 days.');
            }

            DB::table('email_log_settings')->updateOrInsert(['company_id' => company()->id], ['keep_days' => $days, 'updated_at' => now()]);

            return 'Saved.';
        });
    }

    /** "Leave application" from LeaveApplication; written on the page = "Written here". */
    public static function typeLabel(?string $type, bool $manual, ?string $channel = 'email'): string
    {
        if ($channel === 'alert') {
            return 'Alert';
        }

        if ($manual) {
            return 'Written here';
        }

        return $type ? Str::ucfirst(Str::lower(trim(preg_replace('/(?<!^)([A-Z])/', ' $1', $type)))) : 'Other';
    }

    /**
     * The people picked (employees, clients, everyone in the divisions and their sub divisions), each once, and the
     * typed addresses (lower case, each once). Alerts need people: typed addresses only get emails.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: string[]}
     */
    private function recipients(Request $request, bool $alerts): array
    {
        $divisions = $this->ids($request->divisions);

        // the sub divisions of the divisions picked, to any depth
        if ($divisions) {
            $teams = DB::table('teams')->where('company_id', company()->id)->get(['id', 'parent_id']);

            do {
                $more = $teams->whereIn('parent_id', $divisions)->pluck('id')->diff($divisions)->all();
                $divisions = array_merge($divisions, $more);
            } while ($more);
        }

        $employees = $this->employees()->where(fn ($q) => $q->whereIn('u.id', $this->ids($request->people) ?: [0])->orWhereIn('ed.department_id', $divisions ?: [0]))
            ->get(['u.id', 'u.name', 'u.email']);
        $clients = $this->clientUsers()->whereIn('u.id', $this->ids($request->clients) ?: [0])->get(['u.id', 'u.name', 'u.email']);
        $users = $employees->merge($clients)->unique('id')->values();

        $typed = [];

        foreach (array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $request->emails))) as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException(__('This is not an email address: :v1', ['v1' => Str::limit($address, 60)]));
            }

            $typed[] = strtolower($address);
        }

        $typed = array_values(array_unique($typed));

        if ($users->isEmpty() && !$typed) {
            throw new RuntimeException(__('Pick employees, clients or a division, or type an email address.'));
        }

        if ($alerts && $users->isEmpty()) {
            throw new RuntimeException(__('Alerts go to employees and clients in the portal: pick people, clients or a division.'));
        }

        $count = $users->count() + count(array_diff($typed, $users->pluck('email')->map(fn ($e) => strtolower(trim((string) $e)))->all()));

        if ($count > self::MAX_RECIPIENTS) {
            throw new RuntimeException(__('That is :v1 people; send to at most :v2 at a time.', ['v1' => $count, 'v2' => self::MAX_RECIPIENTS]));
        }

        return [$users, $typed];
    }

    /** Active employees (with or without an email: alerts need none). */
    private function employees()
    {
        return DB::table('users as u')->join('employee_details as ed', 'ed.user_id', '=', 'u.id')
            ->where('u.company_id', company()->id)->where('u.status', 'active')
            ->whereNotIn('u.id', \App\Services\Access\SystemAccounts::hidden());
    }

    /** Active clients (their portal sign-in). */
    private function clientUsers()
    {
        return DB::table('users as u')->join('client_details as cd', 'cd.user_id', '=', 'u.id')
            ->where('u.company_id', company()->id)->where('u.status', 'active');
    }

    /** "1,2,3" or [1, 2, 3] -> [1, 2, 3] */
    private function ids($value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(array_map('intval', $list))));
    }

    /** The tiles: sent today, sent this month, failed this month, blocked this month. */
    private function metrics(string $tz): array
    {
        $today = Carbon::now($tz)->startOfDay()->utc();
        $month = Carbon::now($tz)->startOfMonth()->utc();
        $alerts = DB::table('email_logs')->where('company_id', company()->id)->where('created_at', '>=', $month)->where('channel', 'alert')->count();
        $n = DB::table('email_logs')->where('company_id', company()->id)->where('created_at', '>=', $month)->where('channel', 'email')
            ->selectRaw("sum(`status` = 'sent') as sent_n, sum(`status` = 'failed') as failed_n, sum(`status` = 'blocked') as blocked_n, sum(`status` = 'sent' and `created_at` >= ?) as today_n, sum(`manual`) as manual_n", [$today])
            ->first();

        return ['today' => (int) $n->today_n, 'sent' => (int) $n->sent_n, 'failed' => (int) $n->failed_n, 'blocked' => (int) $n->blocked_n, 'manual' => (int) $n->manual_n, 'alerts' => $alerts,
            'month_label' => Carbon::now($tz)->translatedFormat('F Y')];
    }
}
