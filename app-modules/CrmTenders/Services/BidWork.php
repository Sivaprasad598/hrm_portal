<?php

namespace AppModules\CrmTenders\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The working records of a bid: EMD / guarantees, corrigenda, pre-bid queries, team tasks, the result (bidders, L1),
 * and the pre-bid meeting placed in the calendar. Each save returns [errors]; an empty array means it was saved.
 */
class BidWork
{
    public const SECURITY_KINDS = ['emd' => 'EMD', 'bid_security' => 'Bid security', 'pbg' => 'Performance guarantee'];

    public const SECURITY_MODES = ['online' => 'Online', 'dd' => 'Demand draft', 'bg' => 'Bank guarantee', 'fdr' => 'FDR', 'exempt' => 'Exempt'];

    public const SECURITY_STATUS = ['held' => 'Held by the client', 'refund_requested' => 'Refund requested', 'refunded' => 'Refunded',
        'forfeited' => 'Forfeited', 'adjusted' => 'Adjusted (PBG / bill)'];

    protected static function date(array $in, string $k, array &$e, bool $required = false): ?string
    {
        $raw = trim((string) ($in[$k] ?? ''));

        if ($raw === '') {
            if ($required) {
                $e[$k] = 'Give the date.';
            }

            return null;
        }

        try {
            return Carbon::parse($raw)->toDateString();
        } catch (\Throwable $x) {
            $e[$k] = 'Not a valid date.';

            return null;
        }
    }

    protected static function amount(array $in, string $k, array &$e): ?float
    {
        $raw = trim(str_replace([',', '₹'], '', (string) ($in[$k] ?? '')));

        if ($raw === '') {
            return null;
        }

        if (!is_numeric($raw) || (float) $raw < 0) {
            $e[$k] = 'A number, 0 or more.';

            return null;
        }

        return round((float) $raw, 2);
    }

    // ----- EMD / bid security / performance guarantee

    public static function saveSecurity(object $tender, array $in, ?int $id = null): array
    {
        $e = [];
        $v = [
            'kind' => array_key_exists($in['kind'] ?? '', self::SECURITY_KINDS) ? $in['kind'] : null,
            'mode' => array_key_exists($in['mode'] ?? '', self::SECURITY_MODES) ? $in['mode'] : null,
            'amount' => self::amount($in, 'amount', $e),
            'reference' => mb_substr(trim((string) ($in['reference'] ?? '')), 0, 120) ?: null,
            'bank' => mb_substr(trim((string) ($in['bank'] ?? '')), 0, 120) ?: null,
            'paid_on' => self::date($in, 'paid_on', $e), 'valid_until' => self::date($in, 'valid_until', $e),
            'refund_due' => self::date($in, 'refund_due', $e),
            'status' => array_key_exists($in['status'] ?? '', self::SECURITY_STATUS) ? $in['status'] : 'held',
            'refunded_on' => self::date($in, 'refunded_on', $e),
            'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null,
        ];

        if (!$v['kind']) { $e['kind'] = 'Choose what it is.'; }
        if (!$v['mode']) { $e['mode'] = 'Choose how it was given.'; }
        if ($v['mode'] !== 'exempt' && $v['amount'] === null) { $e['amount'] = $e['amount'] ?? 'Give the amount.'; }
        if ($v['mode'] === 'bg' && !$v['valid_until']) { $e['valid_until'] = 'A bank guarantee has a validity date.'; }
        if ($v['status'] === 'refunded' && !$v['refunded_on']) { $e['refunded_on'] = 'Give the date it came back.'; }

        if ($e) {
            return $e;
        }

        if ($id) {
            DB::table('crm_tender_securities')->where('id', $id)->where('tender_id', $tender->id)->update($v + ['updated_at' => now()]);
        } else {
            DB::table('crm_tender_securities')->insert($v + ['tender_id' => $tender->id, 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        Audit::event('tender', (int) $tender->id, 'security', self::SECURITY_KINDS[$v['kind']] . ' · ' . self::SECURITY_STATUS[$v['status']]
            . ($v['amount'] !== null ? ' · ' . \AppModules\Crm\Support\Money::num($v['amount'], 2) : ''));

        return [];
    }

    /** After the result, a held EMD comes back: its refund is due (30 days after the result unless set). */
    public static function setRefundDue(object $tender): void
    {
        DB::table('crm_tender_securities')->where('tender_id', $tender->id)->whereIn('kind', ['emd', 'bid_security'])->where('status', 'held')
            ->whereNull('refund_due')->update(['refund_due' => now()->addDays(30)->toDateString(), 'updated_at' => now()]);
    }

    // ----- corrigenda

    public static function addCorrigendum(object $tender, array $in): array
    {
        $e = [];
        $issued = self::date($in, 'issued_on', $e, true);
        $summary = trim((string) ($in['summary'] ?? ''));
        $newDeadline = null;

        if ($summary === '') {
            $e['summary'] = 'Say what the corrigendum changes.';
        }

        if (trim((string) ($in['new_deadline_at'] ?? '')) !== '') {
            try {
                $newDeadline = Carbon::parse($in['new_deadline_at'], company()->timezone)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            } catch (\Throwable $x) {
                $e['new_deadline_at'] = 'Not a valid date.';
            }
        }

        if ($e) {
            return $e;
        }

        DB::transaction(function () use ($tender, $in, $issued, $summary, $newDeadline) {
            DB::table('crm_tender_corrigenda')->insert(['tender_id' => $tender->id, 'number' => mb_substr(trim((string) ($in['number'] ?? '')), 0, 60) ?: null,
                'issued_on' => $issued, 'summary' => mb_substr($summary, 0, 4000), 'old_deadline_at' => $newDeadline ? $tender->deadline_at : null,
                'new_deadline_at' => $newDeadline, 'created_by' => user()->id, 'created_at' => now()]);

            if ($newDeadline) {
                DB::table('crm_tenders')->where('id', $tender->id)->update(['deadline_at' => $newDeadline, 'updated_at' => now()]);
                Audit::changes('tender', (int) $tender->id, $tender, ['deadline_at' => $newDeadline], ['deadline_at'], 'Corrigendum ' . ($in['number'] ?? ''));
            } else {
                Audit::event('tender', (int) $tender->id, 'corrigendum', mb_substr($summary, 0, 200));
            }
        });

        if ($newDeadline && $tender->bid_owner_id && (int) $tender->bid_owner_id !== (int) user()->id) {
            Notices::send([(int) $tender->bid_owner_id], 'tender_corrigendum', 'Deadline changed: ' . $tender->number,
                'New deadline ' . Carbon::parse($newDeadline)->timezone(company()->timezone)->format('d M Y, H:i') . ' - ' . mb_substr($summary, 0, 120), route('crm.tenders.show', $tender->id));
        }

        return [];
    }

    // ----- pre-bid queries

    public static function saveQuery(object $tender, array $in, ?int $id = null): array
    {
        $e = [];
        $question = trim((string) ($in['question'] ?? ''));
        $asked = self::date($in, 'asked_on', $e, true);
        $answer = trim((string) ($in['answer'] ?? ''));
        $answered = self::date($in, 'answered_on', $e);

        if ($question === '') {
            $e['question'] = 'Write the query.';
        }

        if ($answer !== '' && !$answered) {
            $answered = now()->toDateString();
        }

        if ($e) {
            return $e;
        }

        $v = ['question' => mb_substr($question, 0, 4000), 'asked_on' => $asked, 'answer' => $answer !== '' ? mb_substr($answer, 0, 4000) : null,
            'answered_on' => $answer !== '' ? $answered : null, 'updated_at' => now()];
        $id ? DB::table('crm_tender_queries')->where('id', $id)->where('tender_id', $tender->id)->update($v)
            : DB::table('crm_tender_queries')->insert($v + ['tender_id' => $tender->id, 'created_by' => user()->id, 'created_at' => now()]);

        return [];
    }

    // ----- bid team tasks

    public static function saveTask(object $tender, array $in): array
    {
        $e = [];
        $title = mb_substr(trim((string) ($in['title'] ?? '')), 0, 191);
        $document = ($in['document'] ?? '') !== '' && \AppModules\Crm\Support\Options::valid('tender_document', $in['document']) ? $in['document'] : null;
        $assignee = (int) ($in['assignee_id'] ?? 0) ?: null;
        $due = self::date($in, 'due_date', $e);

        if ($title === '' && $document) {
            $title = 'Prepare: ' . \AppModules\Crm\Support\Options::label('tender_document', $document);
        }

        if ($title === '') { $e['title'] = 'Say what is to be done.'; }
        if (!$assignee || !DB::table('users')->where('id', $assignee)->where('status', 'active')->exists()) { $e['assignee_id'] = 'Choose who does it.'; }
        if ($due && $due > Carbon::parse($tender->deadline_at)->timezone(company()->timezone)->toDateString()) {
            $e['due_date'] = 'Due after the submission deadline.';
        }

        if ($e) {
            return $e;
        }

        DB::table('crm_tender_tasks')->insert(['tender_id' => $tender->id, 'title' => $title, 'document' => $document, 'assignee_id' => $assignee,
            'due_date' => $due, 'status' => 'open', 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);

        if ($assignee !== (int) user()->id) {
            Notices::send([$assignee], 'tender_task', 'Bid task: ' . $tender->number, $title . ($due ? ' - by ' . Carbon::parse($due)->format('d M') : ''),
                route('crm.tenders.show', $tender->id) . '?tab=team');
        }

        return [];
    }

    /** Done (or re-opened); a done task with a document ticks it on the checklist. */
    public static function toggleTask(object $tender, int $taskId): string
    {
        $task = DB::table('crm_tender_tasks')->where('id', $taskId)->where('tender_id', $tender->id)->first();
        abort_if(!$task, 404);
        $done = $task->status !== 'done';
        DB::table('crm_tender_tasks')->where('id', $taskId)->update(['status' => $done ? 'done' : 'open', 'done_at' => $done ? now() : null,
            'done_by' => $done ? user()->id : null, 'updated_at' => now()]);

        if ($done && $task->document) {
            $ticked = array_filter(explode(',', (string) DB::table('crm_tenders')->where('id', $tender->id)->value('checklist')));

            if (!in_array($task->document, $ticked, true)) {
                $ticked[] = $task->document;
                DB::table('crm_tenders')->where('id', $tender->id)->update(['checklist' => implode(',', $ticked), 'updated_at' => now()]);
            }
        }

        return $done ? 'Done.' : 'Opened again.';
    }

    // ----- the result: bidders, L1

    public static function saveBidder(object $tender, array $in, ?int $id = null): array
    {
        $e = [];
        $v = [
            'bidder' => mb_substr(trim((string) ($in['bidder'] ?? '')), 0, 191),
            'is_us' => !empty($in['is_us']) ? 1 : 0,
            'quoted_amount' => self::amount($in, 'quoted_amount', $e),
            'technical' => in_array($in['technical'] ?? '', ['qualified', 'disqualified'], true) ? $in['technical'] : null,
            'remarks' => mb_substr(trim((string) ($in['remarks'] ?? '')), 0, 255) ?: null,
        ];

        if ($v['is_us'] && $v['bidder'] === '') {
            $v['bidder'] = (string) (company()->company_name ?? 'Us');
        }

        if ($v['bidder'] === '') { $e['bidder'] = 'Name the bidder.'; }

        if ($v['is_us'] && DB::table('crm_tender_bidders')->where('tender_id', $tender->id)->where('is_us', 1)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            $e['is_us'] = 'Our own bid is already on the list.';
        }

        if ($e) {
            return $e;
        }

        $id ? DB::table('crm_tender_bidders')->where('id', $id)->where('tender_id', $tender->id)->update($v + ['updated_at' => now()])
            : DB::table('crm_tender_bidders')->insert($v + ['tender_id' => $tender->id, 'created_at' => now(), 'updated_at' => now()]);
        self::rank((int) $tender->id);

        return [];
    }

    /** Ranks: technically qualified bids by price, lowest first (L1, L2 ...); disqualified ones have no rank. */
    public static function rank(int $tenderId): void
    {
        $rows = DB::table('crm_tender_bidders')->where('tender_id', $tenderId)->get();
        $ranked = $rows->filter(fn ($r) => $r->technical !== 'disqualified' && $r->quoted_amount !== null)->sortBy(fn ($r) => (float) $r->quoted_amount)->values();

        foreach ($rows as $r) {
            $pos = $ranked->search(fn ($x) => $x->id === $r->id);
            DB::table('crm_tender_bidders')->where('id', $r->id)->update(['rank' => $pos === false ? null : $pos + 1]);
        }
    }

    /** @return array{l1: ?object, us: ?object, gap_pct: ?float} */
    public static function l1(int $tenderId): array
    {
        $rows = DB::table('crm_tender_bidders')->where('tender_id', $tenderId)->get();
        $l1 = $rows->firstWhere('rank', 1);
        $us = $rows->firstWhere('is_us', 1);
        $gap = $l1 && $us && $us->quoted_amount !== null && (float) $l1->quoted_amount > 0 && $us->id !== $l1->id
            ? round(((float) $us->quoted_amount - (float) $l1->quoted_amount) / (float) $l1->quoted_amount * 100, 1) : ($l1 && $us && $us->id === $l1->id ? 0.0 : null);

        return ['l1' => $l1, 'us' => $us, 'gap_pct' => $gap];
    }

    // ----- the pre-bid meeting in the calendar

    /** One planned meeting per tender for its pre-bid (created, moved, or cancelled with the tender's pre-bid date). */
    public static function syncPrebid(int $tenderId): void
    {
        $t = DB::table('crm_tenders')->find($tenderId);
        $existing = DB::table('crm_meetings')->where('subject_type', 'tender')->where('subject_id', $tenderId)->where('purpose', 'prebid')->where('status', 'planned')->first();

        if (!$t || !$t->prebid_at || Carbon::parse($t->prebid_at)->isPast()) {
            if ($existing && $t && !$t->prebid_at) {
                DB::table('crm_meetings')->where('id', $existing->id)->update(['status' => 'cancelled', 'cancel_reason' => 'Pre-bid date removed', 'updated_at' => now()]);
            }

            return;
        }

        $v = ['title' => 'Pre-bid: ' . mb_substr($t->title, 0, 170), 'starts_at' => $t->prebid_at, 'ends_at' => Carbon::parse($t->prebid_at)->addHour(),
            'mode' => $t->prebid_link ? 'online' : 'offline', 'meeting_link' => $t->prebid_link, 'location' => $t->prebid_link ? null : ($t->authority ?: 'At the authority'),
            'organiser_id' => $t->bid_owner_id, 'client_id' => $t->client_id, 'updated_at' => now()];

        if ($existing) {
            if ($existing->starts_at !== $t->prebid_at) {
                $v['reminder_sent_at'] = null;   // moved: remind again
            }

            DB::table('crm_meetings')->where('id', $existing->id)->update($v);
        } else {
            DB::table('crm_meetings')->insert($v + ['company_id' => $t->company_id, 'subject_type' => 'tender', 'subject_id' => $tenderId, 'purpose' => 'prebid',
                'agenda' => 'Pre-bid meeting of ' . $t->number . '. Note the clarifications under Corrigenda & queries.', 'status' => 'planned',
                'created_by' => user()?->id, 'created_at' => now()]);
        }
    }
}
